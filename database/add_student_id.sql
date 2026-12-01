-- Adds a dedicated Student ID column to the users table.
-- Safe to run multiple times (idempotent) on MySQL 8 / MariaDB.
ALTER TABLE `users` ADD COLUMN `student_id` VARCHAR(50) DEFAULT NULL AFTER `username`;
ALTER TABLE `users` ADD UNIQUE KEY `student_id` (`student_id`);