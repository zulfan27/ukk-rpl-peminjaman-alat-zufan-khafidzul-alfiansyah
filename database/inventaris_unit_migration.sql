CREATE TABLE IF NOT EXISTS inventaris_unit (
    id_unit BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    id_alat INT NOT NULL,
    nomor_unit INT UNSIGNED NOT NULL,
    id_unik VARCHAR(160) NOT NULL,
    barcode_value VARCHAR(160) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id_unit),
    UNIQUE KEY uq_inventaris_unit_nomor (id_alat, nomor_unit),
    UNIQUE KEY uq_inventaris_unit_id_unik (id_unik),
    UNIQUE KEY uq_inventaris_unit_barcode (barcode_value),
    CONSTRAINT fk_inventaris_unit_alat
        FOREIGN KEY (id_alat) REFERENCES alat (id_alat)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE inventaris_unit
    ADD COLUMN IF NOT EXISTS kondisi ENUM('baik','rusak ringan','rusak berat')
    NOT NULL DEFAULT 'baik';
ALTER TABLE inventaris_unit
    ADD COLUMN IF NOT EXISTS status ENUM('tersedia','dipinjam') NOT NULL DEFAULT 'tersedia';
ALTER TABLE inventaris_unit
    ADD COLUMN IF NOT EXISTS id_peminjaman INT NULL,
    ADD KEY IF NOT EXISTS idx_inventaris_unit_peminjaman (id_peminjaman);
