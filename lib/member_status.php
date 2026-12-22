<?php
declare(strict_types=1);

function dmc_change_member_status(PDO $pdo, int $memberId, string $requestedStatus, string $changedBy): ?array
{
    $column = $pdo->query("SHOW COLUMNS FROM members LIKE 'status'")->fetch();
    if (!$column) throw new RuntimeException('Membership status configuration is missing.');
    $type = strtolower($column['Type']);
    $storedStatus = $requestedStatus;
    if (str_starts_with($type, 'enum(')) {
        if ($requestedStatus === 'active' && !str_contains($type, "'active'") && str_contains($type, "'approved'")) {
            $storedStatus = 'approved';
        }
        if (!str_contains($type, "'" . $storedStatus . "'")) {
            throw new RuntimeException('This status is not supported by the database. Contact the administrator.');
        }
    }

    $pdo->beginTransaction();
    try {
        $statement = $pdo->prepare('SELECT status, email, surname, other_names, membership_number FROM members WHERE id = ? FOR UPDATE');
        $statement->execute([$memberId]);
        $member = $statement->fetch();
        if (!$member) {
            $pdo->rollBack();
            return null;
        }
        $changed = $member['status'] !== $storedStatus;
        if ($changed) {
            $pdo->prepare('UPDATE members SET status = ? WHERE id = ?')->execute([$storedStatus, $memberId]);
            $pdo->prepare('INSERT INTO membership_audit_log (member_id, changed_by, old_status, new_status) VALUES (?, ?, ?, ?)')
                ->execute([$memberId, $changedBy, $member['status'], $storedStatus]);
        }
        $pdo->commit();
        return ['status' => $storedStatus === 'approved' ? 'active' : $storedStatus, 'changed' => $changed, 'member' => $member];
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $exception;
    }
}
