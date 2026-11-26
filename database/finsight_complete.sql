-- =============================================================================
-- FinSight Personal Finance Web Application
-- Consolidated Complete Database Schema & Initial Seed Data
-- Version: 2.0.0 (Includes Phase 9.5 Behavioral Guardrails)
-- Target Engine: MySQL 8.0+ / MariaDB | Character Set: utf8mb4 | Collation: utf8mb4_unicode_ci
-- =============================================================================

CREATE DATABASE IF NOT EXISTS `finsight_db` 
DEFAULT CHARACTER SET utf8mb4 
COLLATE utf8mb4_unicode_ci;

USE `finsight_db`;

-- -----------------------------------------------------------------------------
-- 1. USERS TABLE
-- Manages user authentication, profile, preferred currency, and guardrail limits.
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `users` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `full_name` VARCHAR(100) NOT NULL,
    `email` VARCHAR(150) NOT NULL UNIQUE,
    `password_hash` VARCHAR(255) NOT NULL,
    `currency_symbol` VARCHAR(10) NOT NULL DEFAULT '$',
    `daily_spend_limit` DECIMAL(12, 2) NULL DEFAULT NULL,
    `strict_daily_lock` TINYINT(1) NOT NULL DEFAULT 0,
    `discipline_goal_id` INT NULL DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 2. CATEGORIES TABLE
-- Supports global pre-defined categories (user_id IS NULL) and custom user categories.
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `categories` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT NULL, -- NULL for system-wide default categories; INT for user-defined categories
    `name` VARCHAR(50) NOT NULL,
    `type` ENUM('income', 'expense') NOT NULL,
    `color_code` VARCHAR(7) NOT NULL DEFAULT '#64748b',
    `icon` VARCHAR(50) NOT NULL DEFAULT 'tag',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT `fk_categories_users` 
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) 
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 3. TRANSACTIONS TABLE
-- Stores individual income and expense records with row-level user scoping.
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `transactions` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT NOT NULL,
    `category_id` INT NOT NULL,
    `amount` DECIMAL(12, 2) NOT NULL,
    `type` ENUM('income', 'expense') NOT NULL,
    `transaction_date` DATE NOT NULL,
    `description` VARCHAR(255) NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT `fk_transactions_users` 
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) 
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_transactions_categories` 
        FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) 
        ON DELETE RESTRICT ON UPDATE CASCADE,
    INDEX `idx_transactions_user_date` (`user_id`, `transaction_date`),
    INDEX `idx_transactions_user_type` (`user_id`, `type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 4. BUDGETS TABLE
-- Defines monthly spending limits per category for each user.
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `budgets` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT NOT NULL,
    `category_id` INT NOT NULL,
    `monthly_limit` DECIMAL(12, 2) NOT NULL,
    `month_year` VARCHAR(7) NOT NULL, -- Format: 'YYYY-MM'
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT `fk_budgets_users` 
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) 
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_budgets_categories` 
        FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) 
        ON DELETE CASCADE ON UPDATE CASCADE,
    UNIQUE KEY `uk_user_category_month` (`user_id`, `category_id`, `month_year`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 5. SAVINGS GOALS TABLE
-- Tracks targeted savings goals, progress, milestones, and Vault Lock status.
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `savings_goals` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT NOT NULL,
    `title` VARCHAR(100) NOT NULL,
    `target_amount` DECIMAL(12, 2) NOT NULL,
    `current_amount` DECIMAL(12, 2) NOT NULL DEFAULT 0.00,
    `target_date` DATE NULL,
    `status` ENUM('in_progress', 'achieved', 'cancelled') NOT NULL DEFAULT 'in_progress',
    `is_locked` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT `fk_savings_users` 
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) 
        ON DELETE CASCADE ON UPDATE CASCADE,
    INDEX `idx_savings_user_status` (`user_id`, `status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Add foreign key constraint linking users.discipline_goal_id to savings_goals(id) safely
SET @fk_exists = (
    SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS 
    WHERE CONSTRAINT_SCHEMA = DATABASE() 
      AND TABLE_NAME = 'users' 
      AND CONSTRAINT_NAME = 'fk_users_discipline_goal'
);

SET @sql_fk = IF(@fk_exists = 0, 
    'ALTER TABLE `users` ADD CONSTRAINT `fk_users_discipline_goal` FOREIGN KEY (`discipline_goal_id`) REFERENCES `savings_goals` (`id`) ON DELETE SET NULL ON UPDATE CASCADE',
    'SELECT 1'
);
PREPARE stmt_fk FROM @sql_fk;
EXECUTE stmt_fk;
DEALLOCATE PREPARE stmt_fk;

-- -----------------------------------------------------------------------------
-- 6. COOLING QUEUE TABLE (Phase 9.5 Behavioral Finance)
-- Quarantines impulsive purchases with timed countdowns before decisions.
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `cooling_queue` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT NOT NULL,
    `category_id` INT NOT NULL,
    `item_name` VARCHAR(100) NOT NULL,
    `amount` DECIMAL(12, 2) NOT NULL,
    `unlock_at` DATETIME NOT NULL,
    `status` ENUM('waiting', 'purchased', 'resisted') NOT NULL DEFAULT 'waiting',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_cooling_users` 
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) 
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_cooling_categories` 
        FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) 
        ON DELETE RESTRICT ON UPDATE CASCADE,
    INDEX `idx_cooling_user_status` (`user_id`, `status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 7. USER SESSIONS TABLE (Cloud / Vercel Container Persistence)
-- Stores PHP session data in MySQL to persist user authentication across stateless containers.
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `user_sessions` (
    `id` VARCHAR(128) NOT NULL PRIMARY KEY,
    `data` MEDIUMTEXT NOT NULL,
    `last_access` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_sessions_last_access` (`last_access`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 8. INITIAL SEED DATA: DEFAULT GLOBAL SYSTEM CATEGORIES (user_id IS NULL)
-- -----------------------------------------------------------------------------
INSERT INTO `categories` (`user_id`, `name`, `type`, `color_code`, `icon`) VALUES
(NULL, 'Salary', 'income', '#10b981', 'briefcase'),
(NULL, 'Freelance', 'income', '#059669', 'laptop'),
(NULL, 'Investments', 'income', '#34d399', 'trending-up'),
(NULL, 'Other Income', 'income', '#6ee7b7', 'plus-circle'),
(NULL, 'Food & Dining', 'expense', '#ef4444', 'coffee'),
(NULL, 'Rent & Housing', 'expense', '#dc2626', 'home'),
(NULL, 'Transportation', 'expense', '#f87171', 'truck'),
(NULL, 'Utilities', 'expense', '#b91c1c', 'zap'),
(NULL, 'Entertainment', 'expense', '#f59e0b', 'film'),
(NULL, 'Shopping', 'expense', '#ec4899', 'shopping-bag'),
(NULL, 'Healthcare', 'expense', '#06b6d4', 'activity'),
(NULL, 'Education', 'expense', '#8b5cf6', 'book'),
(NULL, 'Other Expense', 'expense', '#64748b', 'more-horizontal')
ON DUPLICATE KEY UPDATE `name` = VALUES(`name`);
