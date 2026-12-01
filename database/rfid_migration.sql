ALTER TABLE users
    ADD COLUMN rfid_uid VARCHAR(64) NULL,
    ADD UNIQUE KEY uq_users_rfid_uid (rfid_uid);
