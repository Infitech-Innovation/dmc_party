<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
require_admin();

$pdo    = db();
$q      = trim((string) ($_GET['q'] ?? ''));
$status = trim((string) ($_GET['status'] ?? ''));
$page   = max(1, (int) ($_GET['page'] ?? 1));
$limit  = (int) ($_GET['limit'] ?? 8);
$limit  = max(1, min(100, $limit));

$validStatuses = ['pending', 'in_review', 'active', 'rejected', 'withdrawn'];
if ($status !== '' && !in_array($status, $validStatuses, true)) {
    $status = '';
}

$where  = [];
$params = [];

if ($q !== '') {
    $like = '%' . $q . '%';
    $where[] = '(membership_number LIKE ? OR surname LIKE ? OR other_names LIKE ? OR id_number LIKE ? OR phone LIKE ? OR email LIKE ? OR county LIKE ? OR constituency LIKE ? OR ward LIKE ?)';
    for ($i = 0; $i < 9; $i++) {
        $params[] = $like;
    }
}
if ($status !== '') {
    if ($status === 'active') {
        $where[] = "status IN ('active', 'approved')";
    } else {
        $where[] = 'status = ?';
        $params[] = $status;
    }
}

$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

// CSV export branch
if (($_GET['export'] ?? '') === 'csv') {
    $stmt = $pdo->prepare("SELECT * FROM members $whereSql ORDER BY created_at DESC");
    $stmt->execute($params);

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="dmc-members-' . date('Ymd') . '.csv"');

    $out = fopen('php://output', 'w');
    fputcsv($out, [
        'Membership No', 'Surname', 'Other Names', 'Email', 'Phone',
        'ID/Passport', 'DOB', 'Sex', 'Religion', 'Registered Voter',
        'Postal Address', 'County', 'Constituency', 'Ward', 'Polling Station',
        'Disability', 'NCPWD Number', 'Interest Group', 'Ethnicity', 'Status', 'Created At'
    ]);
    while ($r = $stmt->fetch()) {
        fputcsv($out, [
            $r['membership_number'], $r['surname'], $r['other_names'],
            $r['email'], $r['phone'], $r['id_number'], $r['birth_date'],
            $r['sex'], $r['religion'], $r['registered_voter'] ? 'Yes' : 'No',
            $r['postal_address'], $r['county'], $r['constituency'], $r['ward'], $r['polling_station'] ?? '',
            $r['disability'] === null ? '' : ($r['disability'] ? 'Yes' : 'No'),
            $r['ncpwd_number'] ?? '', $r['interest_group'], $r['ethnicity'], $r['status'], $r['created_at']
        ]);
    }
    fclose($out);
    exit;
}

// Count total matching
$countStmt = $pdo->prepare("SELECT COUNT(*) FROM members $whereSql");
$countStmt->execute($params);
$total = (int) $countStmt->fetchColumn();
$pages = max(1, (int) ceil($total / $limit));
$page  = min($page, $pages);
$offset = ($page - 1) * $limit;

$sql = "SELECT * FROM members $whereSql ORDER BY created_at DESC, id DESC LIMIT $limit OFFSET $offset";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$members = array_map('dmc_format_member', $stmt->fetchAll());

// Overall stats (unfiltered)
$stats = [
    'total'    => (int) $pdo->query('SELECT COUNT(*) FROM members')->fetchColumn(),
    'approved' => (int) $pdo->query("SELECT COUNT(*) FROM members WHERE status IN ('active','approved')")->fetchColumn(),
    'pending'  => (int) $pdo->query("SELECT COUNT(*) FROM members WHERE status IN ('pending','in_review')")->fetchColumn(),
    'counties' => (int) $pdo->query('SELECT COUNT(DISTINCT county) FROM members')->fetchColumn(),
];

echo json_encode([
    'ok' => true,
    'members' => $members,
    'pagination' => [
        'page'  => $page,
        'limit' => $limit,
        'total' => $total,
        'pages' => $pages,
    ],
    'stats' => $stats,
]);
