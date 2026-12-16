<?php
declare(strict_types=1);

require __DIR__ . '/config.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    header('Allow: GET');
    json_out(405, ['ok' => false, 'error' => 'Method not allowed']);
}

$type = isset($_GET['type']) && is_string($_GET['type']) ? $_GET['type'] : '';
$code = isset($_GET['code']) && is_string($_GET['code']) ? $_GET['code'] : '';

try {
    $pdo = db();
    if ($type === 'counties') {
        $rows = $pdo->query(
            'SELECT county_code AS code, name FROM location_counties ORDER BY name'
        )->fetchAll();
    } elseif ($type === 'constituencies' && ctype_digit($code)) {
        $stmt = $pdo->prepare(
            'SELECT constituency_code AS code, name FROM location_constituencies
             WHERE county_id = (SELECT id FROM location_counties WHERE county_code = ?)
             ORDER BY name'
        );
        $stmt->execute([(int) $code]);
        $rows = $stmt->fetchAll();
    } elseif ($type === 'wards' && ctype_digit($code)) {
        $stmt = $pdo->prepare(
            'SELECT ward_code AS code, name FROM location_wards
             WHERE constituency_id = (
                 SELECT id FROM location_constituencies WHERE constituency_code = ?
             )
             ORDER BY name'
        );
        $stmt->execute([(int) $code]);
        $rows = $stmt->fetchAll();
    } else {
        json_out(400, ['ok' => false, 'error' => 'Invalid location request']);
    }

    json_out(200, ['ok' => true, 'locations' => $rows]);
} catch (PDOException $e) {
    error_log('DMC locations.php query failed: ' . $e->getMessage());
    json_out(500, ['ok' => false, 'error' => 'Could not load locations. Please try again later.']);
}
