CREATE DATABASE IF NOT EXISTS `smarthome`
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE `smarthome`;

CREATE TABLE IF NOT EXISTS `users` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `username` VARCHAR(20) NOT NULL,
    `password` VARCHAR(255) NOT NULL,
    `email` VARCHAR(50) NULL,
    `nomor_hp` VARCHAR(20) NULL,
    `alamat` VARCHAR(100) NULL,
    `email_verified` TINYINT(1) NOT NULL DEFAULT 1,
    `verification_token_hash` CHAR(64) NULL,
    `verification_expires_at` DATETIME NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `users_username_unique` (`username`),
    UNIQUE KEY `users_email_unique` (`email`),
    UNIQUE KEY `users_verification_token_hash_unique` (`verification_token_hash`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `admins` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `username` VARCHAR(50) NOT NULL,
    `password` VARCHAR(255) NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `admins_username_unique` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `rooms` (
    `id_ruang` VARCHAR(20) NOT NULL,
    `nama` VARCHAR(100) NOT NULL,
    `perangkat` VARCHAR(100) NULL,
    `status` VARCHAR(20) NOT NULL DEFAULT 'Offline',
    `ip_address_control` VARCHAR(45) NULL,
    `ldrthreshold` INT NOT NULL DEFAULT 0,
    `tempthreshold` DECIMAL(6,2) NOT NULL DEFAULT 0.00,
    `on_time` TIME NULL,
    `off_time` TIME NULL,
    `suhu` DECIMAL(7,2) NULL,
    `kelembapan` DECIMAL(7,2) NULL,
    `kecerahan` INT NULL,
    `timestamp` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id_ruang`),
    KEY `rooms_timestamp_idx` (`timestamp`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `user_rooms` (
    `user_id` INT UNSIGNED NOT NULL,
    `room_id` VARCHAR(20) NOT NULL,
    PRIMARY KEY (`user_id`, `room_id`),
    KEY `user_rooms_room_id_idx` (`room_id`),
    CONSTRAINT `user_rooms_user_fk`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `user_rooms_room_fk`
        FOREIGN KEY (`room_id`) REFERENCES `rooms` (`id_ruang`)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
