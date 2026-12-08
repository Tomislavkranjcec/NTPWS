-- Nadogradnja postojeće baze na MVP (obavijesti e-poštom, usmjeravanje službama, prijava bez računa).
-- Nova instalacija ne treba ovu datoteku: schema.sql već sadrži sve stupce.
-- Pokretanje: php backend/bin/migrate.php

ALTER TABLE users
    ADD COLUMN department VARCHAR(120) NULL AFTER neighborhood,
    ADD COLUMN email_notifications TINYINT(1) NOT NULL DEFAULT 1 AFTER department;

ALTER TABLE report_categories
    ADD COLUMN department_email VARCHAR(190) NULL AFTER department;

ALTER TABLE reports
    MODIFY user_id INT UNSIGNED NULL,
    ADD COLUMN reporter_email VARCHAR(190) NULL AFTER is_anonymous,
    ADD COLUMN reporter_name VARCHAR(80) NULL AFTER reporter_email,
    ADD COLUMN reporter_token_hash CHAR(64) NULL AFTER reporter_name,
    ADD COLUMN reporter_notify TINYINT(1) NOT NULL DEFAULT 1 AFTER reporter_token_hash;
