ALTER TABLE users
    ADD COLUMN email_verified TINYINT(1) NOT NULL DEFAULT 1,
    ADD COLUMN verification_token_hash CHAR(64) NULL,
    ADD COLUMN verification_expires_at DATETIME NULL,
    ADD UNIQUE KEY users_verification_token_hash_unique (verification_token_hash);
