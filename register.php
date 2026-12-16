<?php
declare(strict_types=1);

/**
 * DMC Party — membership application endpoint
 *
 * Accepts:  POST application/json  (also falls back to application/x-www-form-urlencoded)
 * Returns:  200 { ok:true, membershipNumber, status, message }
 *           405 method not allowed
 *           413 payload too large
 *           415 wrong content type
 *           422 { ok:false, errors:{field:message} }
 *           409 { ok:false, error }   -- duplicate ID or phone
 *           500 { ok:false, error }   -- server-side failure
 *
 * This endpoint is public (no auth) — rate limiting must be applied at the
 * web server level (see .htaccess rules in the deployment notes).
 */

require __DIR__ . '/config.php';   // loads .env, defines db(), json_out()

// -------- Guard: method --------
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    json_out(405, ['ok' => false, 'error' => 'Method not allowed']);
}

// -------- Guard: payload size (≈ 16 KB is generous for this form) --------
$contentLength = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
if ($contentLength > 16384) {
    json_out(413, ['ok' => false, 'error' => 'Payload too large']);
}

// -------- Parse input --------
$raw = file_get_contents('php://input') ?: '';
$in  = null;

if ($raw !== '') {
    // Respect the declared Content-Type, but be lenient about charset params
    $ct = strtolower($_SERVER['CONTENT_TYPE'] ?? '');
    if (str_contains($ct, 'application/json') || $raw[0] === '{') {
        $in = json_decode($raw, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            json_out(400, ['ok' => false, 'error' => 'Invalid JSON body']);
        }
    }
}

if (!is_array($in)) {
    // Fallback for classic form posts (useful for cURL tests)
    $in = $_POST;
}

if (!$in) {
    json_out(400, ['ok' => false, 'error' => 'Empty request body']);
}

// -------- Helpers --------
function str_field(array $a, string $key): string
{
    return isset($a[$key]) && is_scalar($a[$key]) ? trim((string) $a[$key]) : '';
}

function nullable_field(array $a, string $key): ?string
{
    $v = str_field($a, $key);
    return $v === '' ? null : $v;
}

// -------- Collect --------
$surname      = str_field($in, 'surname');
$otherNames   = str_field($in, 'otherNames');
$email        = nullable_field($in, 'email');
$phoneRaw     = str_field($in, 'phone');
$idNumber     = preg_replace('/\s+/', '', str_field($in, 'idNumber')) ?? '';
$birthDate    = str_field($in, 'birthDate');
$sex          = str_field($in, 'sex');
$religion     = str_field($in, 'religion');
$voter        = str_field($in, 'registeredVoter');
$postal         = nullable_field($in, 'postalAddress');
$pollingStation = nullable_field($in, 'pollingStation');
$county         = str_field($in, 'county');
$constituency   = str_field($in, 'constituency');
$ward           = str_field($in, 'ward');
$isDiaspora     = strcasecmp($county, 'Diaspora') === 0;
$disability     = nullable_field($in, 'disability');
$ncpwdNumber    = nullable_field($in, 'ncpwdNumber');
$interest       = nullable_field($in, 'interestGroup');
$ethnicity      = nullable_field($in, 'ethnicity');

// -------- Normalise phone to E.164 (+254…) --------
$phone = '';
$digits = preg_replace('/\D+/', '', $phoneRaw) ?? '';
if (preg_match('/^0(7|1)\d{8}$/', $digits)) {
    $phone = '+254' . substr($digits, 1);
} elseif (preg_match('/^254(7|1)\d{8}$/', $digits)) {
    $phone = '+' . $digits;
} elseif (preg_match('/^\+254(7|1)\d{8}$/', $phoneRaw)) {
    $phone = $phoneRaw;
}

// -------- Validate --------
$errors = [];

foreach (['acceptTerms', 'acceptPrivacy', 'acceptDataProtection'] as $acknowledgement) {
    if (($in[$acknowledgement] ?? null) !== true) {
        $errors[$acknowledgement] = 'This acknowledgement is required.';
    }
}

if ($surname === '' || mb_strlen($surname) > 100) {
    $errors['surname'] = 'Surname is required (max 100 characters).';
}
if ($otherNames === '' || mb_strlen($otherNames) > 150) {
    $errors['otherNames'] = 'Other names are required (max 150 characters).';
}
if ($email !== null && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $errors['email'] = 'Enter a valid email address.';
}
if ($phone === '') {
    $errors['phone'] = 'Use 07…, 01…, or +254… format.';
}
if (!preg_match('/^[0-9]{8,9}$/', $idNumber) && !preg_match('/^[A-Za-z0-9]{6,12}$/', $idNumber)) {
    $errors['idNumber'] = 'Enter a valid ID (8–9 digits) or passport number.';
}
$bd = DateTime::createFromFormat('Y-m-d', $birthDate);
if (!$bd || $bd->format('Y-m-d') !== $birthDate || $bd > new DateTime('today')) {
    $errors['birthDate'] = 'Enter a valid date of birth.';
}
if (!in_array($sex, ['Female', 'Male', 'Prefer not to say'], true)) {
    $errors['sex'] = 'Select a sex.';
}
if (!in_array($religion, ['Christian', 'Muslim', 'Hindu', 'Traditional', 'Other'], true)) {
    $errors['religion'] = 'Select a religion.';
}
if (!in_array($voter, ['Yes', 'No'], true)) {
    $errors['registeredVoter'] = 'Indicate whether you are a registered voter.';
}
if ($disability !== null && !in_array($disability, ['Yes', 'No'], true)) {
    $errors['disability'] = 'Invalid disability value.';
}
if ($disability === 'Yes' && ($ncpwdNumber === null || mb_strlen($ncpwdNumber) > 50)) {
    $errors['ncpwdNumber'] = 'NCPWD number is required (max 50 characters).';
}
if ($disability !== 'Yes') {
    $ncpwdNumber = null;
}

if ($county === '' || mb_strlen($county) > 100) {
    $errors['county'] = 'Select a valid county.';
}
if (!$isDiaspora && ($constituency === '' || mb_strlen($constituency) > 100)) {
    $errors['constituency'] = 'Constituency is required (max 100 characters).';
}
if (!$isDiaspora && ($ward === '' || mb_strlen($ward) > 100)) {
    $errors['ward'] = 'Ward is required (max 100 characters).';
}
if ($pollingStation !== null && mb_strlen($pollingStation) > 150) {
    $errors['pollingStation'] = 'Polling station must be 150 characters or fewer.';
}
$constituency = $isDiaspora ? null : $constituency;
$ward = $isDiaspora ? null : $ward;
if (
    $isDiaspora &&
    !isset($errors['county'])
) {
    try {
        $diasporaStmt = db()->prepare(
            'SELECT 1 FROM location_counties WHERE county_code = 0 AND name = ? LIMIT 1'
        );
        $diasporaStmt->execute([$county]);
        if (!$diasporaStmt->fetchColumn()) {
            $errors['county'] = 'Select a valid county.';
        }
    } catch (PDOException $e) {
        error_log('DMC register.php Diaspora validation failed: ' . $e->getMessage());
        json_out(500, ['ok' => false, 'error' => 'Could not validate your location. Please try again later.']);
    }
}
if (
    !$isDiaspora &&
    !isset($errors['county']) &&
    !isset($errors['constituency']) &&
    !isset($errors['ward'])
) {
    try {
        $locationStmt = db()->prepare(
            'SELECT 1
             FROM location_wards w
             JOIN location_constituencies c ON c.id = w.constituency_id
             JOIN location_counties co ON co.id = c.county_id
             WHERE co.name = ? AND c.name = ? AND w.name = ?
             LIMIT 1'
        );
        $locationStmt->execute([$county, $constituency, $ward]);
        if (!$locationStmt->fetchColumn()) {
            $errors['ward'] = 'Select a valid county, constituency, and ward combination.';
        }
    } catch (PDOException $e) {
        error_log('DMC register.php location validation failed: ' . $e->getMessage());
        json_out(500, ['ok' => false, 'error' => 'Could not validate your location. Please try again later.']);
    }
}

if ($errors) {
    json_out(422, ['ok' => false, 'errors' => $errors]);
}

// -------- Insert --------
$membershipNumber = 'DMC-' . date('Y') . '-' . strtoupper(bin2hex(random_bytes(4)));

$sql = 'INSERT INTO members
    (membership_number, surname, other_names, email, phone, id_number,
     birth_date, sex, religion, registered_voter, postal_address,
     county, constituency, ward, polling_station, disability, ncpwd_number,
     interest_group, ethnicity)
    VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)';

try {
    db()->prepare($sql)->execute([
        $membershipNumber,
        $surname,
        $otherNames,
        $email,
        $phone,
        $idNumber,
        $birthDate,
        $sex,
        $religion,
        $voter === 'Yes' ? 1 : 0,
        $postal,
        $county,
        $constituency,
        $ward,
        $pollingStation,
        $disability === null ? null : ($disability === 'Yes' ? 1 : 0),
        $ncpwdNumber,
        $interest,
        $ethnicity,
    ]);
} catch (PDOException $e) {
    // SQLSTATE 23000 = integrity constraint (unique key) violation
    if ($e->getCode() === '23000') {
        // Tell the caller which one, without leaking whether the other exists
        $message = 'A member with this ID number or phone number is already registered.';
        json_out(409, ['ok' => false, 'error' => $message]);
    }
    // Anything else is a genuine server problem — log it, don't leak the detail
    error_log('DMC register.php insert failed: ' . $e->getMessage());
    json_out(500, ['ok' => false, 'error' => 'Could not save your application. Please try again later.']);
}

// -------- Success --------
json_out(200, [
    'ok'               => true,
    'membershipNumber' => $membershipNumber,
    'status'           => 'pending',
    'message'          => 'Application received. DMC will contact you after review.',
]);
