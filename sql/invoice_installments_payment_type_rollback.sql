-- Rollback payment_type column from enrolment_invoice_installments
-- Safe to run multiple times: checks information_schema.COLUMNS first

SET @dbname = DATABASE();
SET @tablename = 'enrolment_invoice_installments';
SET @columnname = 'payment_type';

SET @preparedStatement = (SELECT IF(
    (
        SELECT COUNT(*) FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = @dbname
          AND TABLE_NAME = @tablename
          AND COLUMN_NAME = @columnname
    ) > 0,
    'ALTER TABLE `enrolment_invoice_installments` DROP COLUMN `payment_type`;',
    'SELECT \'Column payment_type does not exist.\';'
));

PREPARE dropColumnIfExists FROM @preparedStatement;
EXECUTE dropColumnIfExists;
DEALLOCATE PREPARE dropColumnIfExists;
