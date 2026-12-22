<?php
declare(strict_types=1);

ini_set('display_errors', '1');
error_reporting(E_ALL);

/**
 * DMC Party — membership registration + verification endpoint
 *
 * Actions (via `action` in JSON body or query string; default `register`):
 *   action=register     POST  { surname, otherNames, ..., acceptTerms, ... }
 *   action=send-code    POST  { membership_number, id_number, channel: "email"|"sms" }
 *   action=verify-code  POST  { membership_number, id_number, channel, code }
 *
 * Aliases: `send` === `send-code`, `verify` === `verify-code`.
 *
 * Logs every request, validation failure, DB error, and success to
 * logs/register.log (rotates at 2 MB).
 */

require __DIR__ . '/config.php';
require __DIR__ . '/lib/verify_helpers.php';
require __DIR__ . '/lib/registration_mail.php';
require __DIR__ . '/logger.php';

// ============================================================
// Error handlers — catch everything (warnings, notices, fatals)
// ============================================================

set_error_handler(function (int $errno, string $errstr, string $errfile, int $errline) {
    if (!(error_reporting() & $errno)) {
        return false;
    }
    dmc_log('php', "[$errno] $errstr", ['file' => $errfile, 'line' => $errline]);
    return false; // also let PHP's native handler log
});

set_exception_handler(function (Throwable $e) {
    dmc_log_exception($e, 'uncaught');
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: application/json; charset=utf-8');
    }
    echo json_encode(['ok' => false, 'error' => 'Internal error. Please try again later.']);
    exit;
});

register_shutdown_function(function () {
    $err = error_get_last();
    if ($err && in_array($err['type'], [E_ERROR, E_PARSE, E_COMPILE_ERROR, E_CORE_ERROR], true)) {
        dmc_log('fatal', $err['message'], [
            'file' => $err['file'],
            'line' => $err['line'],
            'type' => $err['type'],
        ]);
    }
});

// ============================================================
// Request start marker — logs even failed requests
// ============================================================

dmc_log('info', 'REQUEST START', [
    'method' => $_SERVER['REQUEST_METHOD'] ?? '?',
    'uri'    => $_SERVER['REQUEST_URI'] ?? '?',
    'ip'     => $_SERVER['REMOTE_ADDR'] ?? '?',
    'ua'     => substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 120),
    'bytes'  => (int) ($_SERVER['CONTENT_LENGTH'] ?? 0),
]);

// ============================================================
// Guards
// ============================================================

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    dmc_log('warn', 'Rejected: wrong method ' . ($_SERVER['REQUEST_METHOD'] ?? '?'));
    header('Allow: POST');
    json_out(405, ['ok' => false, 'error' => 'Method not allowed']);
}

$contentLength = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
if ($contentLength > 16384) {
    dmc_log('warn', 'Rejected: payload too large', ['bytes' => $contentLength]);
    json_out(413, ['ok' => false, 'error' => 'Payload too large']);
}

// ============================================================
// Parse body
// ============================================================

$raw = file_get_contents('php://input') ?: '';
$in  = null;

if ($raw !== '') {
    $ct = strtolower($_SERVER['CONTENT_TYPE'] ?? '');
    if (str_contains($ct, 'application/json') || $raw[0] === '{') {
        $in = json_decode($raw, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            dmc_log('warn', 'Invalid JSON', ['json_error' => json_last_error_msg(), 'preview' => substr($raw, 0, 200)]);
            json_out(400, ['ok' => false, 'error' => 'Invalid JSON body']);
        }
    }
}
if (!is_array($in)) {
    $in = $_POST;
}
if (!$in) {
    dmc_log('warn', 'Empty body');
    json_out(400, ['ok' => false, 'error' => 'Empty request body']);
}

// ============================================================
// Dispatch
// ============================================================

$action = (string) ($_GET['action'] ?? $in['action'] ?? 'register');
dmc_log('info', 'ACTION=' . $action, ['keys' => array_keys($in)]);

switch ($action) {
    case 'register':    handle_register($in);    break;
    case 'send-code':
    case 'send':        handle_send_code($in);   break;
    case 'verify-code':
    case 'verify':      handle_verify_code($in); break;
    default:
        dmc_log('warn', 'Unknown action: ' . $action);
        json_out(400, ['ok' => false, 'error' => 'Unknown action: ' . $action]);
}

// ============================================================
// Shared helpers
// ============================================================

function str_field(array $a, string $key): string
{
    return isset($a[$key]) && is_scalar($a[$key]) ? trim((string) $a[$key]) : '';
}

function nullable_field(array $a, string $key): ?string
{
    $v = str_field($a, $key);
    return $v === '' ? null : $v;
}

function find_member(PDO $pdo, string $membership, string $idNumber): ?array
{
    $stmt = $pdo->prepare(
        'SELECT * FROM members WHERE membership_number = ? AND id_number = ? LIMIT 1'
    );
    $stmt->execute([$membership, $idNumber]);
    $row = $stmt->fetch();
    return $row ?: null;
}

// ============================================================
// action=register
// ============================================================

function handle_register(array $in): void
{
    $surname        = str_field($in, 'surname');
    $otherNames     = str_field($in, 'otherNames');
    $email          = nullable_field($in, 'email');
    $phoneRaw       = str_field($in, 'phone');
    $idNumber       = isset($in['idNumber']) && is_string($in['idNumber']) ? $in['idNumber'] : '';
    $birthDate      = str_field($in, 'birthDate');
    $sex            = str_field($in, 'sex');
    $religion       = str_field($in, 'religion');
    $voter          = str_field($in, 'registeredVoter');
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

    $ackTerms    = ($in['acceptTerms'] ?? null) === true;
    $ackPrivacy  = ($in['acceptPrivacy'] ?? null) === true;
    $ackDataProt = ($in['acceptDataProtection'] ?? null) === true;

    // Normalise phone to E.164
    $phone  = '';
    $digits = preg_replace('/\D+/', '', $phoneRaw) ?? '';
    if (preg_match('/^0(7|1)\d{8}$/', $digits)) {
        $phone = '+254' . substr($digits, 1);
    } elseif (preg_match('/^254(7|1)\d{8}$/', $digits)) {
        $phone = '+' . $digits;
    } elseif (preg_match('/^\+254(7|1)\d{8}$/', $phoneRaw)) {
        $phone = $phoneRaw;
    }

    // Validate
    $errors = [];

    if (!$ackTerms)    $errors['acceptTerms']          = 'This acknowledgement is required.';
    if (!$ackPrivacy)  $errors['acceptPrivacy']        = 'This acknowledgement is required.';
    if (!$ackDataProt) $errors['acceptDataProtection'] = 'This acknowledgement is required.';

    if ($surname === '' || mb_strlen($surname) > 100 || !is_string($in['surname'] ?? null) || !preg_match('/^[\p{L} ]+$/u', $in['surname'])) {
        $errors['surname'] = 'Enter letters and spaces only (max 100 characters).';
    }
    if ($otherNames === '' || mb_strlen($otherNames) > 150 || !is_string($in['otherNames'] ?? null) || !preg_match('/^[\p{L} ]+$/u', $in['otherNames'])) {
        $errors['otherNames'] = 'Enter letters and spaces only (max 150 characters).';
    }
    if ($email === null || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Enter a valid email address.';
    }
    if ($phone === '') {
        $errors['phone'] = 'Use 07…, 01…, or +254… format.';
    }
    if (!preg_match('/^[A-Za-z0-9]{6,12}$/D', $idNumber)) {
        $errors['idNumber'] = 'Enter 6 to 12 letters or numbers, without spaces or symbols.';
    }
    $timezone = new DateTimeZone('Africa/Nairobi');
    $bd = DateTimeImmutable::createFromFormat('!Y-m-d', $birthDate, $timezone);
    $today = new DateTimeImmutable('today', $timezone);
    $age = null;
    if (!$bd || $bd->format('Y-m-d') !== $birthDate || $bd > $today) {
        $errors['birthDate'] = 'Enter a valid date of birth.';
    } else {
        $age = $bd->diff($today)->y;
        if ($age < 18) $errors['birthDate'] = 'You must be at least 18 years old.';
    }
    if (!in_array($sex, ['Female', 'Male', 'Prefer not to say'], true)) {
        $errors['sex'] = 'Select a sex.';
    }
    $groups = $interest === null ? [] : array_map('trim', explode(',', $interest));
    if (array_diff($groups, ['Youth', 'Women', 'Minority Groups/Communities', 'Persons with Disabilities', 'Persons with disabilities', 'Ethnic and other minorities', 'Marginalized communities'])) {
        $errors['interestGroup'] = 'Select valid interest groups.';
    } elseif (in_array('Youth', $groups, true) && ($age === null || $age < 18 || $age > 34)) {
        $errors['interestGroup'] = 'Youth SIG is available to applicants aged 18 to 34.';
    } elseif (in_array('Women', $groups, true) && $sex === 'Male') {
        $errors['interestGroup'] = 'Women SIG is not available when Male is selected.';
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
    $ward         = $isDiaspora ? null : $ward;

    // Location cross-check
    if ($isDiaspora && !isset($errors['county'])) {
        try {
            $stmt = db()->prepare(
                'SELECT 1 FROM location_counties WHERE county_code = 0 AND name = ? LIMIT 1'
            );
            $stmt->execute([$county]);
            if (!$stmt->fetchColumn()) {
                $errors['county'] = 'Select a valid county.';
            }
        } catch (PDOException $e) {
            dmc_log_exception($e, 'Diaspora check');
            json_out(500, ['ok' => false, 'error' => 'Could not validate your location. Please try again later.']);
        }
    }

    if (
        !$isDiaspora
        && !isset($errors['county'])
        && !isset($errors['constituency'])
        && !isset($errors['ward'])
    ) {
        try {
            $stmt = db()->prepare(
                'SELECT 1 FROM location_wards w
                 JOIN location_constituencies c ON c.id = w.constituency_id
                 JOIN location_counties co ON co.id = c.county_id
                 WHERE co.name = ? AND c.name = ? AND w.name = ? LIMIT 1'
            );
            $stmt->execute([$county, $constituency, $ward]);
            if (!$stmt->fetchColumn()) {
                $errors['ward'] = 'Select a valid county, constituency, and ward combination.';
            }
        } catch (PDOException $e) {
            dmc_log_exception($e, 'Location check');
            json_out(500, ['ok' => false, 'error' => 'Could not validate your location. Please try again later.']);
        }
    }

    if ($errors) {
        dmc_log('warn', 'Validation failed', ['fields' => array_keys($errors), 'count' => count($errors)]);
        json_out(422, ['ok' => false, 'errors' => $errors]);
    }

    // Per-IP rate limit
    try {
        $ipHash = hash('sha256', $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
        $rl = dmc_rate_limit_check(db(), 'register', $ipHash, 5, 3600);
        if (!$rl['ok']) {
            dmc_log('warn', 'Rate limit hit', ['ip' => $_SERVER['REMOTE_ADDR'] ?? '?', 'retry_after' => $rl['retry_after']]);
            json_out(429, [
                'ok'    => false,
                'error' => 'Too many applications from this connection. Please try again in '
                           . ceil($rl['retry_after'] / 60) . ' minute(s).',
            ]);
        }
    } catch (PDOException $e) {
        dmc_log_exception($e, 'Rate limit');
    }

    // Insert
    $membershipNumber = 'DMC-' . date('Y') . '-' . strtoupper(bin2hex(random_bytes(4)));

    $sql = 'INSERT INTO members
        (membership_number, surname, other_names, email, phone, id_number,
         birth_date, sex, religion, registered_voter, postal_address,
         county, constituency, ward, polling_station, disability, ncpwd_number,
         interest_group, ethnicity,
         terms_accepted_at, privacy_accepted_at, data_protection_accepted_at)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?, NOW(), NOW(), NOW())';

    try {
        db()->prepare($sql)->execute([
            $membershipNumber, $surname, $otherNames, $email, $phone, $idNumber,
            $birthDate, $sex, $religion, $voter === 'Yes' ? 1 : 0, $postal,
            $county, $constituency, $ward, $pollingStation,
            $disability === null ? null : ($disability === 'Yes' ? 1 : 0),
            $ncpwdNumber, $interest, $ethnicity,
        ]);
    } catch (PDOException $e) {
        $sqlState = (string) $e->getCode();

        if ($sqlState === '23000') {
            dmc_log('warn', 'Duplicate registration attempt', [
                'sqlstate' => $sqlState,
                'id_tail'  => substr($idNumber, -4),
                'phone_tail' => substr($phone, -4),
            ]);
            json_out(409, [
                'ok'    => false,
                'error' => 'A member with this ID number or phone number is already registered.',
            ]);
        }

        dmc_log_exception($e, 'INSERT members');
        json_out(500, [
            'ok'    => false,
            'error' => 'Could not save your application. Please try again later.',
        ]);
    }

    $emailSent = dmc_send_registration_email($email, trim($surname . ' ' . $otherNames), $membershipNumber, $idNumber);

    // Success
    $channels = [];
    if ($email !== null) $channels[] = 'email';
    if ($phone !== '')   $channels[] = 'sms';

    dmc_log('info', 'Registration OK', [
        'membership' => $membershipNumber,
        'channels'   => $channels,
    ]);

    json_out(200, [
        'ok'               => true,
        'membershipNumber' => $membershipNumber,
        'status'           => 'pending',
        'confirmationEmailSent' => $emailSent,
        'message'          => 'Application received. DMC will contact you after review.',
        'verification'     => [
            'channels'   => $channels,
            'expires_in' => 600,
        ],
    ]);
}

// ============================================================
// action=send-code / send
// ============================================================

function handle_send_code(array $in): void
{
    $membership = str_field($in, 'membership_number') ?: str_field($in, 'membershipNumber');
    $idNumber   = preg_replace('/\s+/', '', str_field($in, 'id_number') ?: str_field($in, 'idNumber')) ?? '';
    $channel    = strtolower(str_field($in, 'channel') ?: str_field($in, 'method'));

    if ($membership === '' || $idNumber === '' || !in_array($channel, ['email', 'sms'], true)) {
        dmc_log('warn', 'send-code: invalid params', [
            'has_membership' => $membership !== '',
            'has_id'         => $idNumber !== '',
            'channel'        => $channel,
        ]);
        json_out(422, ['ok' => false, 'error' => 'Missing or invalid parameters.']);
    }

    $pdo    = db();
    $member = find_member($pdo, $membership, $idNumber);
    if (!$member) {
        dmc_log('warn', 'send-code: member not found', ['membership' => $membership]);
        usleep(200000);
        json_out(404, [
            'ok'    => false,
            'error' => 'Application not found. Check your membership number and ID number.',
        ]);
    }

    $memberId  = (int) $member['id'];
    $available = dmc_available_channels($member);
    if (!in_array($channel, $available, true)) {
        dmc_log('warn', 'send-code: channel not on file', [
            'member_id' => $memberId,
            'channel'   => $channel,
            'available' => $available,
        ]);
        json_out(422, ['ok' => false, 'error' => "This application has no {$channel} on file."]);
    }

    // Coarse per-IP limit
    try {
        $ipHash = hash('sha256', $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
        $rl = dmc_rate_limit_check($pdo, 'send_code_ip', $ipHash, 20, 3600);
        if (!$rl['ok']) {
            dmc_log('warn', 'send-code: IP rate limit', ['ip' => $_SERVER['REMOTE_ADDR'] ?? '?']);
            json_out(429, ['ok' => false, 'error' => 'Too many verification requests. Please try again later.']);
        }
    } catch (PDOException $e) {
        dmc_log_exception($e, 'send-code rate limit');
    }

    $destination = $channel === 'email' ? (string) $member['email'] : (string) $member['phone'];
    $res         = dmc_issue_verification_code($pdo, $memberId, $channel, $destination);

    if (!$res['ok']) {
        dmc_log('warn', 'send-code: issue failed', [
            'member_id' => $memberId,
            'channel'   => $channel,
            'error'     => $res['error'] ?? '?',
        ]);
        json_out(429, ['ok' => false, 'error' => $res['error'] ?? 'Could not issue code.']);
    }

    $debug = dmc_env_bool('VERIFICATION_DEBUG', false);

    if (!$res['sent'] && (!$debug || empty($res['debug_code']))) {
        dmc_log('error', 'send-code: send failed', [
            'member_id' => $memberId,
            'channel'   => $channel,
            'error'     => $res['error'] ?? '?',
        ]);
        json_out(502, [
            'ok'    => false,
            'error' => $res['error'] ?? 'Could not send verification code. Please try again later.',
        ]);
    }

    dmc_log('info', 'send-code OK', [
        'member_id' => $memberId,
        'channel'   => $channel,
        'sent'      => $res['sent'],
    ]);

    $payload = [
        'ok'         => true,
        'channel'    => $channel,
        'message'    => $res['sent']
            ? 'Verification code sent by ' . ($channel === 'email' ? 'email' : 'SMS') . '.'
            : 'Code generated (test mode only — sending did not run).',
        'sent'       => $res['sent'],
        'expires_in' => $res['expires_in'],
    ];
    if ($debug && !empty($res['debug_code'])) {
        $payload['debug_code'] = $res['debug_code'];
    }
    json_out(200, $payload);
}

// ============================================================
// action=verify-code / verify
// ============================================================

function handle_verify_code(array $in): void
{
    $membership = str_field($in, 'membership_number') ?: str_field($in, 'membershipNumber');
    $idNumber   = preg_replace('/\s+/', '', str_field($in, 'id_number') ?: str_field($in, 'idNumber')) ?? '';
    $channel    = strtolower(str_field($in, 'channel') ?: str_field($in, 'method'));
    $code       = str_field($in, 'code');

    if ($membership === '' || $idNumber === '' || !in_array($channel, ['email', 'sms'], true)) {
        dmc_log('warn', 'verify-code: invalid params', ['channel' => $channel]);
        json_out(422, ['ok' => false, 'error' => 'Missing or invalid parameters.']);
    }

    $pdo    = db();
    $member = find_member($pdo, $membership, $idNumber);
    if (!$member) {
        dmc_log('warn', 'verify-code: member not found', ['membership' => $membership]);
        usleep(200000);
        json_out(404, ['ok' => false, 'error' => 'Application not found.']);
    }

    $res = dmc_verify_verification_code($pdo, (int) $member['id'], $channel, $code);
    if (!$res['ok']) {
        dmc_log('warn', 'verify-code failed', [
            'member_id' => (int) $member['id'],
            'channel'   => $channel,
            'error'     => $res['error'],
        ]);
        json_out(422, ['ok' => false, 'error' => $res['error']]);
    }

    dmc_log('info', 'verify-code OK', [
        'member_id' => (int) $member['id'],
        'channel'   => $channel,
    ]);

    json_out(200, [
        'ok'      => true,
        'channel' => $channel,
        'message' => $res['message'],
    ]);
}
