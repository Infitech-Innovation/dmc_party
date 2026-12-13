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
$postal       = nullable_field($in, 'postalAddress');
$county       = str_field($in, 'county');
$constituency = str_field($in, 'constituency');
$ward         = str_field($in, 'ward');
$disability   = nullable_field($in, 'disability');
$interest     = nullable_field($in, 'interestGroup');
$ethnicity    = nullable_field($in, 'ethnicity');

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

$counties = [
    'Mombasa','Kwale','Kilifi','Tana River','Lamu','Taita Taveta','Garissa',
    'Wajir','Mandera','Marsabit','Isiolo','Meru','Tharaka-Nithi','Embu','Kitui',
    'Machakos','Makueni','Nyandarua','Nyeri','Kirinyaga',"Murang'a",'Kiambu',
    'Turkana','West Pokot','Samburu','Trans Nzoia','Uasin Gishu','Elgeyo-Marakwet',
    'Nandi','Baringo','Laikipia','Nakuru','Narok','Kajiado','Kericho','Bomet',
    'Kakamega','Vihiga','Bungoma','Busia','Siaya','Kisumu','Homa Bay','Migori',
    'Kisii','Nyamira','Nairobi City','Diaspora',
];
if (!in_array($county, $counties, true)) {
    $errors['county'] = 'Select a valid county.';
}
if ($constituency === '' || mb_strlen($constituency) > 100) {
    $errors['constituency'] = 'Constituency is required (max 100 characters).';
}
if ($ward === '' || mb_strlen($ward) > 100) {
    $errors['ward'] = 'Ward is required (max 100 characters).';
}

if ($errors) {
    json_out(422, ['ok' => false, 'errors' => $errors]);
}

// -------- Insert --------
$membershipNumber = 'DMC-' . date('Y') . '-' . strtoupper(bin2hex(random_bytes(4)));

$sql = 'INSERT INTO members
    (membership_number, surname, other_names, email, phone, id_number,
     birth_date, sex, religion, registered_voter, postal_address,
     county, constituency, ward, disability, interest_group, ethnicity)
    VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)';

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
        $disability === null ? null : ($disability === 'Yes' ? 1 : 0),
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