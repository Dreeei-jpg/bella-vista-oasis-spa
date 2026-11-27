USE bella_vista_spa;

ALTER TABLE password_reset_tokens
    MODIFY created_by BIGINT UNSIGNED NULL,
    ADD delivery_status ENUM('manual','sending','accepted','failed','uncertain') NOT NULL DEFAULT 'manual';

INSERT INTO schema_migrations (version) VALUES ('010_recovery_email');
