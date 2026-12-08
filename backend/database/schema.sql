-- KvartFix – shema baze podataka (MySQL 8 / MariaDB 10.4+)
-- Pokretanje: php backend/bin/setup.php  (ili ručno kroz phpMyAdmin)

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS schema_migrations;
DROP TABLE IF EXISTS rate_limits;
DROP TABLE IF EXISTS activity_log;
DROP TABLE IF EXISTS geocode_cache;
DROP TABLE IF EXISTS notifications;
DROP TABLE IF EXISTS report_subscriptions;
DROP TABLE IF EXISTS report_comments;
DROP TABLE IF EXISTS report_votes;
DROP TABLE IF EXISTS report_status_history;
DROP TABLE IF EXISTS report_images;
DROP TABLE IF EXISTS reports;
DROP TABLE IF EXISTS report_categories;
DROP TABLE IF EXISTS news;
DROP TABLE IF EXISTS news_categories;
DROP TABLE IF EXISTS images;
DROP TABLE IF EXISTS users;
DROP TABLE IF EXISTS roles;

SET FOREIGN_KEY_CHECKS = 1;

-- ---------------------------------------------------------------
-- Korisnici i uloge
-- ---------------------------------------------------------------
CREATE TABLE roles (
    id          TINYINT UNSIGNED NOT NULL AUTO_INCREMENT,
    code        VARCHAR(30)  NOT NULL,
    name        VARCHAR(60)  NOT NULL,
    description VARCHAR(255) NOT NULL DEFAULT '',
    PRIMARY KEY (id),
    UNIQUE KEY uq_roles_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE users (
    id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
    role_id        TINYINT UNSIGNED NOT NULL,
    email          VARCHAR(190) NOT NULL,
    password_hash  VARCHAR(255) NOT NULL,
    first_name     VARCHAR(60)  NOT NULL,
    last_name      VARCHAR(60)  NOT NULL,
    neighborhood   VARCHAR(100) NULL,
    -- služba kojoj pripada komunalni referent (usporedba s report_categories.department)
    department     VARCHAR(120) NULL,
    -- želi li korisnik obavijesti e-poštom o prijavama koje prati
    email_notifications TINYINT(1) NOT NULL DEFAULT 1,
    is_active      TINYINT(1)   NOT NULL DEFAULT 1,
    points         INT UNSIGNED NOT NULL DEFAULT 0,
    created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    last_login_at  DATETIME     NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_users_email (email),
    KEY ix_users_role (role_id),
    CONSTRAINT fk_users_role FOREIGN KEY (role_id) REFERENCES roles (id)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------
-- Slike (zajedničke za vijesti i prijave)
-- ---------------------------------------------------------------
CREATE TABLE images (
    id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
    stored_name    VARCHAR(80)  NOT NULL,
    original_name  VARCHAR(255) NOT NULL,
    mime_type      VARCHAR(50)  NOT NULL,
    size_bytes     INT UNSIGNED NOT NULL,
    width          SMALLINT UNSIGNED NOT NULL,
    height         SMALLINT UNSIGNED NOT NULL,
    uploaded_by    INT UNSIGNED NULL,
    created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_images_stored (stored_name),
    CONSTRAINT fk_images_user FOREIGN KEY (uploaded_by) REFERENCES users (id)
        ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------
-- Vijesti / obavijesti grada
-- ---------------------------------------------------------------
CREATE TABLE news_categories (
    id          SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
    name        VARCHAR(80)  NOT NULL,
    slug        VARCHAR(90)  NOT NULL,
    description VARCHAR(255) NOT NULL DEFAULT '',
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_news_categories_name (name),
    UNIQUE KEY uq_news_categories_slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Kategorija se ne može obrisati dok sadrži vijesti (ON DELETE RESTRICT).
CREATE TABLE news (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    category_id   SMALLINT UNSIGNED NOT NULL,
    author_id     INT UNSIGNED NOT NULL,
    updated_by    INT UNSIGNED NULL,
    image_id      INT UNSIGNED NULL,
    title         VARCHAR(200) NOT NULL,
    slug          VARCHAR(220) NOT NULL,
    summary       VARCHAR(500) NOT NULL,
    content       MEDIUMTEXT   NOT NULL,
    status        ENUM('draft','published','withdrawn') NOT NULL DEFAULT 'draft',
    is_featured   TINYINT(1) NOT NULL DEFAULT 0,
    published_at  DATETIME NULL,
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_news_slug (slug),
    KEY ix_news_public (status, published_at),
    KEY ix_news_category (category_id),
    KEY ix_news_author (author_id),
    CONSTRAINT fk_news_category FOREIGN KEY (category_id) REFERENCES news_categories (id)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_news_author FOREIGN KEY (author_id) REFERENCES users (id)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_news_updated_by FOREIGN KEY (updated_by) REFERENCES users (id)
        ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_news_image FOREIGN KEY (image_id) REFERENCES images (id)
        ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------
-- Prijave komunalnih problema
-- ---------------------------------------------------------------
CREATE TABLE report_categories (
    id          SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
    name        VARCHAR(80)  NOT NULL,
    slug        VARCHAR(90)  NOT NULL,
    description VARCHAR(255) NOT NULL DEFAULT '',
    color       CHAR(7)      NOT NULL DEFAULT '#3b82f6',
    icon        VARCHAR(8)   NOT NULL DEFAULT '📍',
    department  VARCHAR(120) NOT NULL DEFAULT '',
    -- adresa službe na koju stiže svaka nova prijava iz ove kategorije
    department_email VARCHAR(190) NULL,
    is_active   TINYINT(1)   NOT NULL DEFAULT 1,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_report_categories_name (name),
    UNIQUE KEY uq_report_categories_slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Prijavu može poslati registrirani korisnik (user_id) ili građanin bez računa (reporter_email).
CREATE TABLE reports (
    id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id        INT UNSIGNED NULL,
    category_id    SMALLINT UNSIGNED NOT NULL,
    assigned_to    INT UNSIGNED NULL,
    duplicate_of   INT UNSIGNED NULL,
    title          VARCHAR(150) NOT NULL,
    description    TEXT NOT NULL,
    latitude       DECIMAL(9,6) NOT NULL,
    longitude      DECIMAL(9,6) NOT NULL,
    address        VARCHAR(255) NULL,
    address_source ENUM('geocoder','manual') NULL,
    status         ENUM('nova','potvrdena','u_tijeku','rijesena','odbijena') NOT NULL DEFAULT 'nova',
    priority       ENUM('niska','srednja','visoka','hitna') NOT NULL DEFAULT 'srednja',
    is_anonymous   TINYINT(1) NOT NULL DEFAULT 0,
    -- prijava bez računa: kontakt za potvrdu i obavijesti; token (sha256) za fotografije i odjavu obavijesti
    reporter_email VARCHAR(190) NULL,
    reporter_name  VARCHAR(80)  NULL,
    reporter_token_hash CHAR(64) NULL,
    reporter_notify TINYINT(1) NOT NULL DEFAULT 1,
    votes_count    INT UNSIGNED NOT NULL DEFAULT 0,
    created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    resolved_at    DATETIME NULL,
    PRIMARY KEY (id),
    KEY ix_reports_status (status, created_at),
    KEY ix_reports_category (category_id),
    KEY ix_reports_user (user_id),
    KEY ix_reports_geo (latitude, longitude),
    CONSTRAINT fk_reports_user FOREIGN KEY (user_id) REFERENCES users (id)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_reports_category FOREIGN KEY (category_id) REFERENCES report_categories (id)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_reports_assigned FOREIGN KEY (assigned_to) REFERENCES users (id)
        ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_reports_duplicate FOREIGN KEY (duplicate_of) REFERENCES reports (id)
        ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Fotografije prijave: 'prijava' = stanje kod prijave, 'rjesenje' = nakon popravka (prije/poslije)
CREATE TABLE report_images (
    report_id  INT UNSIGNED NOT NULL,
    image_id   INT UNSIGNED NOT NULL,
    kind       ENUM('prijava','rjesenje') NOT NULL DEFAULT 'prijava',
    PRIMARY KEY (report_id, image_id),
    KEY ix_report_images_image (image_id),
    CONSTRAINT fk_report_images_report FOREIGN KEY (report_id) REFERENCES reports (id)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_report_images_image FOREIGN KEY (image_id) REFERENCES images (id)
        ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE report_status_history (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    report_id   INT UNSIGNED NOT NULL,
    old_status  VARCHAR(20) NULL,
    new_status  VARCHAR(20) NOT NULL,
    note        VARCHAR(500) NOT NULL DEFAULT '',
    changed_by  INT UNSIGNED NULL,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY ix_history_report (report_id, created_at),
    CONSTRAINT fk_history_report FOREIGN KEY (report_id) REFERENCES reports (id)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_history_user FOREIGN KEY (changed_by) REFERENCES users (id)
        ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- "I mene muči" – jedan glas po korisniku po prijavi
CREATE TABLE report_votes (
    report_id  INT UNSIGNED NOT NULL,
    user_id    INT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (report_id, user_id),
    KEY ix_votes_user (user_id),
    CONSTRAINT fk_votes_report FOREIGN KEY (report_id) REFERENCES reports (id)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_votes_user FOREIGN KEY (user_id) REFERENCES users (id)
        ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE report_comments (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    report_id   INT UNSIGNED NOT NULL,
    user_id     INT UNSIGNED NOT NULL,
    body        TEXT NOT NULL,
    is_official TINYINT(1) NOT NULL DEFAULT 0,
    is_hidden   TINYINT(1) NOT NULL DEFAULT 0,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY ix_comments_report (report_id, created_at),
    CONSTRAINT fk_comments_report FOREIGN KEY (report_id) REFERENCES reports (id)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_comments_user FOREIGN KEY (user_id) REFERENCES users (id)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE report_subscriptions (
    report_id  INT UNSIGNED NOT NULL,
    user_id    INT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (report_id, user_id),
    KEY ix_subscriptions_user (user_id),
    CONSTRAINT fk_subs_report FOREIGN KEY (report_id) REFERENCES reports (id)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_subs_user FOREIGN KEY (user_id) REFERENCES users (id)
        ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE notifications (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id     INT UNSIGNED NOT NULL,
    report_id   INT UNSIGNED NULL,
    type        VARCHAR(30)  NOT NULL,
    message     VARCHAR(255) NOT NULL,
    is_read     TINYINT(1) NOT NULL DEFAULT 0,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY ix_notifications_user (user_id, is_read, created_at),
    CONSTRAINT fk_notifications_user FOREIGN KEY (user_id) REFERENCES users (id)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_notifications_report FOREIGN KEY (report_id) REFERENCES reports (id)
        ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------
-- Pomoćne tablice
-- ---------------------------------------------------------------
-- Predmemorija odgovora vanjskog servisa (Nominatim)
CREATE TABLE geocode_cache (
    cache_key     CHAR(64)     NOT NULL,
    query_type    ENUM('reverse','search') NOT NULL,
    response_json MEDIUMTEXT   NOT NULL,
    fetched_at    DATETIME     NOT NULL,
    PRIMARY KEY (cache_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE activity_log (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id     INT UNSIGNED NULL,
    action      VARCHAR(60)  NOT NULL,
    entity_type VARCHAR(40)  NOT NULL,
    entity_id   INT UNSIGNED NULL,
    details     VARCHAR(1000) NOT NULL DEFAULT '',
    ip_address  VARCHAR(45)  NOT NULL DEFAULT '',
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY ix_activity_created (created_at),
    KEY ix_activity_user (user_id),
    CONSTRAINT fk_activity_user FOREIGN KEY (user_id) REFERENCES users (id)
        ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Ograničavanje broja pokušaja (prijava, registracija, nove prijave)
CREATE TABLE rate_limits (
    bucket       CHAR(64) NOT NULL,
    window_start DATETIME NOT NULL,
    hits         INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (bucket)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Evidencija primijenjenih migracija (bin/migrate.php). Nova instalacija ih sve označi primijenjenima.
CREATE TABLE schema_migrations (
    name       VARCHAR(190) NOT NULL,
    applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
