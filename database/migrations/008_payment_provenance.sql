USE bella_vista_spa;

-- Preserve historical records without guessing whether they used real or test funds.
ALTER TABLE payment_attempts
    ADD environment ENUM('legacy_unknown','sandbox','live') NOT NULL DEFAULT 'legacy_unknown',
    DROP INDEX uq_attempt_provider,
    ADD UNIQUE KEY uq_attempt_provider (provider,environment,provider_attempt_reference);
ALTER TABLE payments
    ADD environment ENUM('legacy_unknown','sandbox','live') NOT NULL DEFAULT 'legacy_unknown',
    DROP INDEX uq_provider_payment,
    ADD UNIQUE KEY uq_provider_payment (provider,environment,provider_reference);
ALTER TABLE payment_webhook_events
    ADD environment ENUM('legacy_unknown','sandbox','live') NOT NULL DEFAULT 'legacy_unknown',
    DROP INDEX uq_webhook_event,
    ADD UNIQUE KEY uq_webhook_event (provider,environment,provider_event_id);
ALTER TABLE payment_reconciliation_cases
    ADD environment ENUM('legacy_unknown','sandbox','live') NOT NULL DEFAULT 'legacy_unknown';

INSERT INTO schema_migrations (version) VALUES ('008_payment_provenance');
