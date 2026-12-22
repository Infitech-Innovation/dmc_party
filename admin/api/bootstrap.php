<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
    ]);
    session_start();
}

require_once __DIR__ . '/../../config.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

function is_admin_logged_in(): bool
{
    return !empty($_SESSION['dmc_admin']) && !empty($_SESSION['dmc_admin_id']);
}

function require_admin(): void
{
    if (!is_admin_logged_in()) {
        http_response_code(401);
        echo json_encode(['ok' => false, 'error' => 'Unauthorized']);
        exit;
    }
}

function read_json_body(): array
{
    $raw  = file_get_contents('php://input') ?: '';
    $data = json_decode($raw, true);
    return is_array($data) ? $data : $_POST;
}

function dmc_format_member(array $m): array
{
    $surname  = (string) $m['surname'];
    $other    = (string) $m['other_names'];
    $initials = strtoupper(mb_substr($surname, 0, 1) . mb_substr($other, 0, 1));

    return [
        'record_id'         => (int) $m['id'],
        'membership_number' => $m['membership_number'],
        'surname'           => $surname,
        'other_names'       => $other,
        'full_name'         => trim($surname . ' ' . $other),
        'initials'          => $initials !== '' ? $initials : 'DM',
        'email'             => $m['email'],
        'phone'             => $m['phone'],
        'id_number'         => $m['id_number'],
        'birth_date'        => $m['birth_date'],
        'sex'               => $m['sex'],
        'religion'          => $m['religion'],
        'registered_voter'  => (int) $m['registered_voter'],
        'postal_address'    => $m['postal_address'],
        'county'            => $m['county'],
        'constituency'      => $m['constituency'],
        'ward'              => $m['ward'],
        'polling_station'   => $m['polling_station'] ?? null,
        'disability'        => $m['disability'] === null ? null : (int) $m['disability'],
        'ncpwd_number'      => $m['ncpwd_number'] ?? null,
        'interest_group'    => $m['interest_group'],
        'ethnicity'         => $m['ethnicity'],
        'status'            => $m['status'] === 'approved' ? 'active' : $m['status'],
        'created_at'        => $m['created_at'],
        'email_verified_at' => $m['email_verified_at'] ?? null,
        'phone_verified_at' => $m['phone_verified_at'] ?? null,
        'email_verified'    => !empty($m['email_verified_at']),
        'phone_verified'    => !empty($m['phone_verified_at']),
    ];
}
