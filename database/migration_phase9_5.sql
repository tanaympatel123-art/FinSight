-- =============================================================================
-- FinSight — Phase 9.5 Migration: Behavioral Finance & Smart Guardrails
-- Target Database: finsight_db
-- =============================================================================

USE `finsight_db`;

-- 1. Alter users table to add daily spend limit, strict lock, and discipline goal
ALTER TABLE `users`
    ADD COLUMN IF NOT EXISTS `daily_spend_limit` DECIMAL(12,2) NULL DEFAULT NULL AFTER `currency_symbol`,
    ADD COLUMN IF NOT EXISTS `strict_daily_lock` TINYINT(1) NOT NULL DEFAULT 0 AFTER `daily_spend_limit`,
    ADD COLUMN IF NOT EXISTS `discipline_goal_id` INT NULL DEFAULT NULL AFTER `strict_daily_lock`;

-- Add foreign key constraint for discipline_goal_id if it does not already exist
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

-- 2. Alter savings_goals table to add Vault Lock (is_locked)
ALTER TABLE `savings_goals`
    ADD COLUMN IF NOT EXISTS `is_locked` TINYINT(1) NOT NULL DEFAULT 0 AFTER `status`;

-- 3. Create cooling_queue table for impulse-buy cooling off
CREATE TABLE IF NOT EXISTS `cooling_queue` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT NOT NULL,
    `category_id` INT NOT NULL,
    `item_name` VARCHAR(100) NOT NULL,
    `amount` DECIMAL(12,2) NOT NULL,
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
