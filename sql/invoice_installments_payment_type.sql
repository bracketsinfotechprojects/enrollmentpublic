-- Add payment_type VARCHAR(60) NULL after invoice_type in enrolment_invoice_installments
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
    ) = 0,
    'ALTER TABLE `enrolment_invoice_installments` ADD COLUMN `payment_type` VARCHAR(60) NULL DEFAULT NULL COMMENT \'Payment Type (e.g. Initial Payment, Instalment: 1)\' AFTER `invoice_type`;',
    'SELECT \'Column payment_type already exists.\';'
));

PREPARE alterTableIfNotExists FROM @preparedStatement;
EXECUTE alterTableIfNotExists;
DEALLOCATE PREPARE alterTableIfNotExists;
