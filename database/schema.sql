CREATE DATABASE IF NOT EXISTS sigsas
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE sigsas;

CREATE TABLE IF NOT EXISTS report_frequencies (
 id TINYINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 code VARCHAR(20) NOT NULL UNIQUE,
 label VARCHAR(80) NOT NULL,
 days_per_period SMALLINT UNSIGNED NULL,
 active TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS health_zones (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 code VARCHAR(30) NOT NULL UNIQUE,
 name VARCHAR(150) NOT NULL,
 province VARCHAR(120) NULL,
 territory VARCHAR(120) NULL,
 frequency_id TINYINT UNSIGNED NOT NULL,
 active TINYINT(1) NOT NULL DEFAULT 1,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_zone_frequency FOREIGN KEY (frequency_id) REFERENCES report_frequencies(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS health_areas (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 zone_id BIGINT UNSIGNED NOT NULL,
 code VARCHAR(30) NOT NULL,
 name VARCHAR(150) NOT NULL,
 address VARCHAR(180) NULL,
 contact_person VARCHAR(150) NULL,
 phone VARCHAR(40) NULL,
 active TINYINT(1) NOT NULL DEFAULT 1,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_area_zone_code (zone_id, code),
 CONSTRAINT fk_area_zone FOREIGN KEY (zone_id) REFERENCES health_zones(id)
  ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS users (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 zone_id BIGINT UNSIGNED NULL,
 area_id BIGINT UNSIGNED NULL,
 full_name VARCHAR(150) NOT NULL,
 email VARCHAR(190) NOT NULL UNIQUE,
 password_hash VARCHAR(255) NOT NULL,
 role ENUM('admin','coordinator','area_agent','reader') NOT NULL,
 active TINYINT(1) NOT NULL DEFAULT 1,
 last_login_at DATETIME NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_user_zone FOREIGN KEY (zone_id) REFERENCES health_zones(id)
  ON UPDATE CASCADE ON DELETE SET NULL,
 CONSTRAINT fk_user_area FOREIGN KEY (area_id) REFERENCES health_areas(id)
  ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS indicators (
 id SMALLINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 code VARCHAR(50) NOT NULL UNIQUE,
 label VARCHAR(160) NOT NULL,
 category VARCHAR(100) NOT NULL,
 unit VARCHAR(40) NOT NULL DEFAULT 'cas',
 description VARCHAR(255) NULL,
 active TINYINT(1) NOT NULL DEFAULT 1,
 sort_order SMALLINT NOT NULL DEFAULT 0
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS reports (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 area_id BIGINT UNSIGNED NOT NULL,
 period_start DATE NOT NULL,
 period_end DATE NOT NULL,
 status ENUM('draft','submitted','validated','rejected') NOT NULL DEFAULT 'draft',
 summary_note TEXT NULL,
 created_by BIGINT UNSIGNED NOT NULL,
 reviewed_by BIGINT UNSIGNED NULL,
 submitted_at DATETIME NULL,
 reviewed_at DATETIME NULL,
 review_comment VARCHAR(500) NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 UNIQUE KEY uq_report_area_period (area_id, period_start, period_end),
 KEY idx_report_status_period (status, period_start, period_end),
 CONSTRAINT fk_report_area FOREIGN KEY (area_id) REFERENCES health_areas(id)
  ON UPDATE CASCADE ON DELETE RESTRICT,
 CONSTRAINT fk_report_creator FOREIGN KEY (created_by) REFERENCES users(id)
  ON UPDATE CASCADE ON DELETE RESTRICT,
 CONSTRAINT fk_report_reviewer FOREIGN KEY (reviewed_by) REFERENCES users(id)
  ON UPDATE CASCADE ON DELETE SET NULL,
 CONSTRAINT chk_report_dates CHECK (period_end >= period_start)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS report_values (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 report_id BIGINT UNSIGNED NOT NULL,
 indicator_id SMALLINT UNSIGNED NOT NULL,
 numeric_value DECIMAL(14,2) NOT NULL DEFAULT 0,
 note VARCHAR(255) NULL,
 UNIQUE KEY uq_report_indicator (report_id, indicator_id),
 CONSTRAINT fk_value_report FOREIGN KEY (report_id) REFERENCES reports(id)
  ON UPDATE CASCADE ON DELETE CASCADE,
 CONSTRAINT fk_value_indicator FOREIGN KEY (indicator_id) REFERENCES indicators(id)
  ON UPDATE CASCADE ON DELETE RESTRICT,
 CONSTRAINT chk_value_nonnegative CHECK (numeric_value >= 0)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS audit_logs (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 user_id BIGINT UNSIGNED NULL,
 action VARCHAR(80) NOT NULL,
 entity_type VARCHAR(80) NULL,
 entity_id BIGINT UNSIGNED NULL,
 details VARCHAR(500) NULL,
 ip_address VARCHAR(45) NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 KEY idx_audit_created (created_at),
 CONSTRAINT fk_audit_user FOREIGN KEY (user_id) REFERENCES users(id)
  ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS notifications (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 user_id BIGINT UNSIGNED NOT NULL,
 report_id BIGINT UNSIGNED NULL,
 title VARCHAR(150) NOT NULL,
 message VARCHAR(500) NOT NULL,
 notification_type ENUM('report_submitted','report_validated','report_rejected') NOT NULL,
 is_read TINYINT(1) NOT NULL DEFAULT 0,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 KEY idx_notifications_user_read (user_id,is_read),
 KEY idx_notifications_created (created_at),
 CONSTRAINT fk_notification_user FOREIGN KEY (user_id) REFERENCES users(id)
  ON UPDATE CASCADE ON DELETE CASCADE,
 CONSTRAINT fk_notification_report FOREIGN KEY (report_id) REFERENCES reports(id)
  ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB;

INSERT IGNORE INTO report_frequencies (code,label,days_per_period) VALUES
('weekly','Hebdomadaire',7),('monthly','Mensuelle',30),('quarterly','Trimestrielle',90);

INSERT IGNORE INTO indicators (code,label,category,unit,description,sort_order) VALUES
('curative_consultations','Consultations curatives','Activités','consultations','Nombre total de consultations curatives',10),
('anc_visits','Consultations prénatales','Santé maternelle','visites','Nombre total de consultations prénatales',20),
('deliveries','Accouchements assistés','Santé maternelle','accouchements','Nombre total d accouchements assistés',30),
('children_vaccinated','Enfants vaccinés','Vaccination','enfants','Nombre agrégé d enfants vaccinés',40),
('malaria_cases','Cas de paludisme notifiés','Morbidité','cas','Nombre agrégé de cas notifiés',50),
('maternal_deaths','Décès maternels notifiés','Mortalité','décès','Nombre agrégé de décès maternels notifiés',60),
('stockouts','Ruptures de stock signalées','Logistique','signalements', 'Nombre de produits essentiels en rupture signalée',70);
