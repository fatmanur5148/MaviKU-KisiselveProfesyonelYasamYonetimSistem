-- ============================================================================
-- Dosya: database/schema.sql
-- Açıklama: MAVİKU Kişisel ve Profesyonel Yaşam Yönetim Sistemi veritabanı şeması.
-- Bu dosya; users, workspaces, areas, projects, tasks, contacts ve
-- financial_transactions tablolarını ilişkisel bütünlük (Foreign Key) ve
-- performans indeksleri ile birlikte oluşturur. MySQL 5.7+ / 8.0+ uyumludur.
-- ============================================================================

CREATE DATABASE IF NOT EXISTS `maviku_db`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `maviku_db`;

-- 1. Kullanıcı hesap bilgileri tablosu
CREATE TABLE IF NOT EXISTS `users` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `full_name` VARCHAR(120) NOT NULL,
  `email` VARCHAR(190) NOT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Çalışma alanları tablosu (İlk sürümde kullanıcı başına 1 çalışma alanı)
CREATE TABLE IF NOT EXISTS `workspaces` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `name` VARCHAR(120) NOT NULL DEFAULT 'Kişisel Çalışma Alanım',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_workspaces_user` (`user_id`),
  CONSTRAINT `fk_workspaces_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Yaşam alanları ve kategoriler tablosu
CREATE TABLE IF NOT EXISTS `areas` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `workspace_id` INT UNSIGNED NOT NULL,
  `name` VARCHAR(100) NOT NULL,
  `description` VARCHAR(255) DEFAULT NULL,
  `color` VARCHAR(20) NOT NULL DEFAULT '#4EA8DE',
  `icon` VARCHAR(30) NOT NULL DEFAULT 'compass',
  `is_default` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_areas_workspace` (`workspace_id`),
  CONSTRAINT `fk_areas_workspace`
    FOREIGN KEY (`workspace_id`) REFERENCES `workspaces` (`id`)
    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Projeler tablosu
CREATE TABLE IF NOT EXISTS `projects` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `workspace_id` INT UNSIGNED NOT NULL,
  `area_id` INT UNSIGNED NOT NULL,
  `name` VARCHAR(150) NOT NULL,
  `description` TEXT DEFAULT NULL,
  `start_date` DATE DEFAULT NULL,
  `end_date` DATE DEFAULT NULL,
  `status` ENUM('planlandi', 'devam_ediyor', 'beklemede', 'tamamlandi') NOT NULL DEFAULT 'planlandi',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_projects_workspace` (`workspace_id`),
  KEY `idx_projects_area` (`area_id`),
  CONSTRAINT `fk_projects_workspace`
    FOREIGN KEY (`workspace_id`) REFERENCES `workspaces` (`id`)
    ON DELETE CASCADE,
  CONSTRAINT `fk_projects_area`
    FOREIGN KEY (`area_id`) REFERENCES `areas` (`id`)
    ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Görevler tablosu (Proje bağlantısı isteğe bağlıdır)
CREATE TABLE IF NOT EXISTS `tasks` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `workspace_id` INT UNSIGNED NOT NULL,
  `area_id` INT UNSIGNED NOT NULL,
  `project_id` INT UNSIGNED DEFAULT NULL,
  `title` VARCHAR(180) NOT NULL,
  `description` TEXT DEFAULT NULL,
  `due_date` DATE DEFAULT NULL,
  `priority` ENUM('dusuk', 'orta', 'yuksek') NOT NULL DEFAULT 'orta',
  `status` ENUM('yapilacak', 'devam_ediyor', 'tamamlandi') NOT NULL DEFAULT 'yapilacak',
  `completed_at` DATETIME DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_tasks_workspace` (`workspace_id`),
  KEY `idx_tasks_area` (`area_id`),
  KEY `idx_tasks_project` (`project_id`),
  KEY `idx_tasks_due_status` (`workspace_id`, `status`, `due_date`),
  CONSTRAINT `fk_tasks_workspace`
    FOREIGN KEY (`workspace_id`) REFERENCES `workspaces` (`id`)
    ON DELETE CASCADE,
  CONSTRAINT `fk_tasks_area`
    FOREIGN KEY (`area_id`) REFERENCES `areas` (`id`)
    ON DELETE RESTRICT,
  CONSTRAINT `fk_tasks_project`
    FOREIGN KEY (`project_id`) REFERENCES `projects` (`id`)
    ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Kişi ve iletişim kayıtları tablosu
CREATE TABLE IF NOT EXISTS `contacts` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `workspace_id` INT UNSIGNED NOT NULL,
  `full_name` VARCHAR(140) NOT NULL,
  `phone` VARCHAR(40) DEFAULT NULL,
  `email` VARCHAR(190) DEFAULT NULL,
  `contact_type` ENUM('musteri', 'tedarikci', 'is_baglantisi', 'diger') NOT NULL DEFAULT 'diger',
  `notes` TEXT DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_contacts_workspace` (`workspace_id`),
  CONSTRAINT `fk_contacts_workspace`
    FOREIGN KEY (`workspace_id`) REFERENCES `workspaces` (`id`)
    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. Gelir ve gider kayıtları tablosu (Yaşam alanı bağlantısı isteğe bağlıdır)
CREATE TABLE IF NOT EXISTS `financial_transactions` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `workspace_id` INT UNSIGNED NOT NULL,
  `area_id` INT UNSIGNED DEFAULT NULL,
  `description` VARCHAR(200) NOT NULL,
  `transaction_type` ENUM('gelir', 'gider') NOT NULL,
  `amount` DECIMAL(12, 2) NOT NULL,
  `transaction_date` DATE NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_fin_workspace_date` (`workspace_id`, `transaction_date`),
  KEY `idx_fin_area` (`area_id`),
  CONSTRAINT `fk_fin_workspace`
    FOREIGN KEY (`workspace_id`) REFERENCES `workspaces` (`id`)
    ON DELETE CASCADE,
  CONSTRAINT `fk_fin_area`
    FOREIGN KEY (`area_id`) REFERENCES `areas` (`id`)
    ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8. Hızlı notlar tablosu (Modal açmadan anlık fikir/not yakalama)
CREATE TABLE IF NOT EXISTS `quick_notes` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `workspace_id` INT UNSIGNED NOT NULL,
  `content` VARCHAR(500) NOT NULL,
  `is_pinned` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_quick_notes_workspace` (`workspace_id`, `is_pinned`, `created_at`),
  CONSTRAINT `fk_quick_notes_workspace`
    FOREIGN KEY (`workspace_id`) REFERENCES `workspaces` (`id`)
    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
