SET @foto_alat_exists = (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'alat'
      AND COLUMN_NAME = 'foto_alat'
);

SET @foto_alat_sql = IF(
    @foto_alat_exists = 0,
    'ALTER TABLE alat ADD COLUMN foto_alat VARCHAR(255) NULL DEFAULT NULL AFTER barcode',
    'SELECT ''Kolom foto_alat sudah tersedia'' AS status'
);

PREPARE foto_alat_statement FROM @foto_alat_sql;
EXECUTE foto_alat_statement;
DEALLOCATE PREPARE foto_alat_statement;
