<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__, 2) . '/config.php';

$csvPath = dirname(__DIR__, 2) . '/database/csv-Kenya-Counties-Constituencies-Wards.csv';
$handle = fopen($csvPath, 'rb');
if ($handle === false) {
    fwrite(STDERR, "Could not open location CSV: $csvPath\n");
    exit(1);
}

$headers = fgetcsv($handle, null, ',', '"', '');
if ($headers === false) {
    fclose($handle);
    fwrite(STDERR, "Location CSV is empty: $csvPath\n");
    exit(1);
}
$headers[0] = preg_replace('/^\xEF\xBB\xBF/', '', $headers[0]) ?? $headers[0];
$expectedHeaders = [
    'COUNTY ID', 'COUNTY NAME', 'CONSTITUENCY ID',
    'CONSTITUENCY NAME', 'WARD ID', 'WARD NAME',
];
if ($headers !== $expectedHeaders) {
    fclose($handle);
    fwrite(STDERR, "Location CSV has an unexpected header row.\n");
    exit(1);
}

$pdo = db();
$pdo->exec(
    'CREATE TABLE IF NOT EXISTS location_counties (
        id SMALLINT UNSIGNED NOT NULL PRIMARY KEY,
        county_code INT NOT NULL UNIQUE,
        name VARCHAR(100) NOT NULL UNIQUE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
);
$pdo->exec(
    'CREATE TABLE IF NOT EXISTS location_constituencies (
        id SMALLINT UNSIGNED NOT NULL PRIMARY KEY,
        county_id SMALLINT UNSIGNED NOT NULL,
        name VARCHAR(100) NOT NULL,
        constituency_code INT NOT NULL UNIQUE,
        UNIQUE KEY uq_location_constituency (county_id, name),
        CONSTRAINT fk_location_constituency_county
            FOREIGN KEY (county_id) REFERENCES location_counties (id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
);
$pdo->exec(
    'CREATE TABLE IF NOT EXISTS location_wards (
        id SMALLINT UNSIGNED NOT NULL PRIMARY KEY,
        ward_code INT NOT NULL UNIQUE,
        constituency_id SMALLINT UNSIGNED NOT NULL,
        name VARCHAR(100) NOT NULL,
        UNIQUE KEY uq_location_ward (constituency_id, name),
        CONSTRAINT fk_location_ward_constituency
            FOREIGN KEY (constituency_id) REFERENCES location_constituencies (id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
);

$countyStmt = $pdo->prepare(
    'INSERT INTO location_counties (id, county_code, name) VALUES (?, ?, ?)
     ON DUPLICATE KEY UPDATE county_code = VALUES(county_code), name = VALUES(name)'
);
$constituencyStmt = $pdo->prepare(
    'INSERT INTO location_constituencies (id, county_id, constituency_code, name)
     VALUES (?, ?, ?, ?)
     ON DUPLICATE KEY UPDATE county_id = VALUES(county_id),
         constituency_code = VALUES(constituency_code), name = VALUES(name)'
);
$wardStmt = $pdo->prepare(
    'INSERT INTO location_wards (id, constituency_id, ward_code, name)
     VALUES (?, ?, ?, ?)
     ON DUPLICATE KEY UPDATE constituency_id = VALUES(constituency_id),
         ward_code = VALUES(ward_code), name = VALUES(name)'
);

$counties = [];
$constituencies = [];
$wards = [];
$pdo->beginTransaction();
try {
    while (($row = fgetcsv($handle, null, ',', '"', '')) !== false) {
        if (count($row) !== count($expectedHeaders)) {
            throw new RuntimeException('Location CSV contains a malformed row.');
        }

        [$countyCode, $countyName, $constituencyCode, $constituencyName, $wardCode, $wardName] = $row;
        if (
            !ctype_digit($countyCode) || !ctype_digit($constituencyCode) || !ctype_digit($wardCode) ||
            $countyName === '' || $constituencyName === '' || $wardName === ''
        ) {
            throw new RuntimeException('Location CSV contains an invalid location row.');
        }

        $countyCode = (int) $countyCode;
        $constituencyCode = (int) $constituencyCode;
        $wardCode = (int) $wardCode;
        $countyStmt->execute([$countyCode, $countyCode, $countyName]);
        $constituencyStmt->execute([
            $constituencyCode,
            $countyCode,
            $constituencyCode,
            $constituencyName,
        ]);
        $wardStmt->execute([$wardCode, $constituencyCode, $wardCode, $wardName]);
        $counties[$countyCode] = true;
        $constituencies[$constituencyCode] = true;
        $wards[$wardCode] = true;
    }
    $countyStmt->execute([0, 0, 'Diaspora']);
    $counties[0] = true;
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fclose($handle);
    fwrite(STDERR, 'Location seed failed: ' . $e->getMessage() . "\n");
    exit(1);
}

fclose($handle);
printf(
    "Seeded %d counties, %d constituencies, and %d wards.\n",
    count($counties),
    count($constituencies),
    count($wards)
);
