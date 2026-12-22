CREATE TABLE IF NOT EXISTS rate_limits (
    scope VARCHAR(64) NOT NULL,
    subject VARCHAR(64) NOT NULL,
    window_start DATETIME NOT NULL,
    counter INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (scope, subject, window_start)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS resignation_verification_codes (
    member_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
    code_hash VARCHAR(255) NOT NULL,
    email VARCHAR(255) NOT NULL,
    attempts INT UNSIGNED NOT NULL DEFAULT 0,
    expires_at DATETIME NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS resignation_requests (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    member_id BIGINT UNSIGNED NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'pending',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    processed_at DATETIME DEFAULT NULL,
    processed_by VARCHAR(255) DEFAULT NULL,
    INDEX resignation_member_status (member_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
