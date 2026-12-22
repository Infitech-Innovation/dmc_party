<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
require_admin();

$pdo = db();

// Stats
$total     = (int) $pdo->query('SELECT COUNT(*) FROM members')->fetchColumn();
$approved  = (int) $pdo->query("SELECT COUNT(*) FROM members WHERE status IN ('active','approved')")->fetchColumn();
$pending   = (int) $pdo->query("SELECT COUNT(*) FROM members WHERE status IN ('pending','in_review')")->fetchColumn();
$monthStmt = $pdo->prepare("SELECT COUNT(*) FROM members WHERE created_at >= ?");
$monthStmt->execute([date('Y-m-01 00:00:00')]);
$monthCount = (int) $monthStmt->fetchColumn();
$countiesCount = (int) $pdo->query('SELECT COUNT(DISTINCT county) FROM members')->fetchColumn();

// Last 7 months activity
$months = [];
$start  = new DateTime('first day of -6 months');
for ($i = 0; $i < 7; $i++) {
    $m = clone $start;
    $m->modify("+$i month");
    $months[$m->format('Y-m')] = [
        'label' => $m->format('M'),
        'count' => 0,
    ];
}

$actStmt = $pdo->prepare(
    "SELECT DATE_FORMAT(created_at, '%Y-%m') AS ym, COUNT(*) AS c
     FROM members
     WHERE created_at >= ?
     GROUP BY ym"
);
$actStmt->execute([$start->format('Y-m-01 00:00:00')]);
while ($row = $actStmt->fetch()) {
    if (isset($months[$row['ym']])) {
        $months[$row['ym']]['count'] = (int) $row['c'];
    }
}
$activity = array_values($months);

// Top counties
$countyRows = $pdo->query(
    'SELECT county, COUNT(*) AS c FROM members GROUP BY county ORDER BY c DESC LIMIT 5'
)->fetchAll();

$maxCounty = 0;
foreach ($countyRows as $r) {
    $maxCounty = max($maxCounty, (int) $r['c']);
}
$counties = [];
foreach ($countyRows as $r) {
    $c = (int) $r['c'];
    $counties[] = [
        'county'  => $r['county'],
        'count'   => $c,
        'percent' => $maxCounty > 0 ? (int) round(($c / $maxCounty) * 92) : 0,
    ];
}

// Recent 5 applications
$recentRows = $pdo->query(
    'SELECT * FROM members ORDER BY created_at DESC, id DESC LIMIT 5'
)->fetchAll();
$recent = array_map('dmc_format_member', $recentRows);

echo json_encode([
    'ok' => true,
    'stats' => [
        'total'    => $total,
        'pending'  => $pending,
        'approved' => $approved,
        'month'    => $monthCount,
        'counties' => $countiesCount,
    ],
    'activity' => $activity,
    'counties' => $counties,
    'recent'   => $recent,
]);
