-- Separate database for the automated test suite (ADR-013).
CREATE DATABASE IF NOT EXISTS `cargoflow_testing` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
GRANT ALL PRIVILEGES ON `cargoflow_testing`.* TO 'cargoflow'@'%';
FLUSH PRIVILEGES;
