SET @status_type = (SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'members' AND COLUMN_NAME = 'status');
SET @status_nullable = (SELECT IS_NULLABLE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'members' AND COLUMN_NAME = 'status');
SET @status_default = (SELECT COLUMN_DEFAULT FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'members' AND COLUMN_NAME = 'status');
SET @status_ddl = IF(LEFT(LOWER(@status_type), 5) = 'enum(' AND LOCATE(CHAR(39,119,105,116,104,100,114,97,119,110,39), @status_type) = 0,
    CONCAT('ALTER TABLE members MODIFY COLUMN status ', LEFT(@status_type, LENGTH(@status_type) - 1), ',''withdrawn'')',
        IF(@status_nullable = 'NO', ' NOT NULL', ' NULL'),
        IF(@status_default IS NULL, '', CONCAT(' DEFAULT ', IF(LEFT(@status_default, 1) = CHAR(39), @status_default, QUOTE(@status_default))))),
    'SELECT 1');
PREPARE status_statement FROM @status_ddl;
EXECUTE status_statement;
DEALLOCATE PREPARE status_statement;

CREATE TABLE IF NOT EXISTS membership_audit_log (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    member_id BIGINT UNSIGNED NOT NULL,
    changed_by VARCHAR(255) NOT NULL,
    old_status VARCHAR(50) NOT NULL,
    new_status VARCHAR(50) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX membership_audit_member (member_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS resignation_notifications (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    request_id BIGINT UNSIGNED NOT NULL,
    event_type ENUM('received', 'processed') NOT NULL,
    recipient_email VARCHAR(255) NOT NULL,
    recipient_name VARCHAR(255) NOT NULL,
    membership_number VARCHAR(100) NOT NULL,
    status ENUM('pending', 'sending', 'sent', 'failed') NOT NULL DEFAULT 'pending',
    attempts INT UNSIGNED NOT NULL DEFAULT 0,
    last_error VARCHAR(255) DEFAULT NULL,
    claim_token CHAR(32) DEFAULT NULL,
    lease_until DATETIME DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    sent_at DATETIME DEFAULT NULL,
    UNIQUE KEY resignation_notification_event (request_id, event_type),
    INDEX resignation_notification_status (status, lease_until)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO resignation_notifications (request_id, event_type, recipient_email, recipient_name, membership_number)
SELECT r.id, 'received', m.email, TRIM(CONCAT(m.surname, ' ', m.other_names)), m.membership_number
FROM resignation_requests r JOIN members m ON m.id = r.member_id
WHERE m.email IS NOT NULL AND m.email <> '';

INSERT IGNORE INTO resignation_notifications (request_id, event_type, recipient_email, recipient_name, membership_number)
SELECT r.id, 'processed', m.email, TRIM(CONCAT(m.surname, ' ', m.other_names)), m.membership_number
FROM resignation_requests r JOIN members m ON m.id = r.member_id
WHERE r.status = 'processed' AND m.email IS NOT NULL AND m.email <> '';
