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
