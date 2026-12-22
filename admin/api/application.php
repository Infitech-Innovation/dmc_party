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
    $where[] = '(membership_number LIKE ? OR surname LIKE ? OR other_names LIKE ? OR id_number LIKE ? OR phone LIKE ? OR email LIKE ? OR county LIKE ? OR constituency LIKE ?)';
    for ($i = 0; $i < 8; $i++) {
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

// CSV export
if (($_GET['export'] ?? '') === 'csv') {
    $stmt = $pdo->prepare("SELECT * FROM members $whereSql ORDER BY created_at DESC, id DESC");
    $stmt->execute($params);

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="dmc-applications-' . date('Ymd') . '.csv"');

    $out = fopen('php://output', 'w');
    fputcsv($out, [
        'Membership No','Surname','Other Names','Email','Email Verified',
        'Phone','Phone Verified','ID/Passport','DOB','Sex','Religion',
        'Registered Voter','Postal Address','County','Constituency','Ward','Polling Station',
        'Disability','NCPWD Number','Interest Group','Ethnicity','Status','Submitted'
    ]);
    while ($r = $stmt->fetch()) {
        fputcsv($out, [
            $r['membership_number'], $r['surname'], $r['other_names'],
            $r['email'], $r['email_verified_at'] ? 'Yes' : 'No',
            $r['phone'], $r['phone_verified_at'] ? 'Yes' : 'No',
            $r['id_number'], $r['birth_date'], $r['sex'], $r['religion'],
            $r['registered_voter'] ? 'Yes' : 'No',
            $r['postal_address'], $r['county'], $r['constituency'], $r['ward'], $r['polling_station'] ?? '',
            $r['disability'] === null ? '' : ($r['disability'] ? 'Yes' : 'No'),
            $r['ncpwd_number'] ?? '', $r['interest_group'], $r['ethnicity'], $r['status'], $r['created_at']
        ]);
    }
    fclose($out);
    exit;
}

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM members $whereSql");
$countStmt->execute($params);
$total  = (int) $countStmt->fetchColumn();
$pages  = max(1, (int) ceil($total / $limit));
$page   = min($page, $pages);
$offset = ($page - 1) * $limit;

$stmt = $pdo->prepare(
    "SELECT * FROM members $whereSql ORDER BY created_at DESC, id DESC LIMIT $limit OFFSET $offset"
);
$stmt->execute($params);
$applications = array_map('dmc_format_member', $stmt->fetchAll());

$stats = [
    'total'     => (int) $pdo->query('SELECT COUNT(*) FROM members')->fetchColumn(),
    'pending'   => (int) $pdo->query("SELECT COUNT(*) FROM members WHERE status IN ('pending','in_review')")->fetchColumn(),
    'approved'  => (int) $pdo->query("SELECT COUNT(*) FROM members WHERE status IN ('active','approved')")->fetchColumn(),
    'thisMonth' => (int) $pdo->query("SELECT COUNT(*) FROM members WHERE created_at >= DATE_FORMAT(NOW(),'%Y-%m-01')")->fetchColumn(),
];

echo json_encode([
    'ok'           => true,
    'applications' => $applications,
    'pagination'   => [
        'page'  => $page,
        'limit' => $limit,
        'total' => $total,
        'pages' => $pages,
    ],
    'stats'        => $stats,
]);
