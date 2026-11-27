# Phased implementation requirements

These are requirements for future implementation, not claims of delivered functionality. Existing simulated checkout remains the active scope. External gateway integration is deferred at the user's direction; no real refund or new financial policy is approved here.

## Phase 0 — preserve and establish evidence

- Keep server-authoritative prices, guest limits, schedule locks, cleaning intervals, named therapist preferences, role/ownership checks and the separate simulated ledger.
- Back up before migrations; verify restoration in an isolated database, then compare original columns/records after applying additive changes. Never import the fresh schema over existing tables.
- Record each test's database, server, command, date and outcome. Keep provider fixtures, simulated receipts, authentic sandbox transactions and live receipts distinguishable. No checklist tick may substitute for a test result.
- Obtain a report copy if report-specific traceability is required; the supplied chat does not contain it.

## Phase 1 — real-provider checkout, only if requested later

**Inputs required:** gateway and exact checkout product; merchant sandbox access; official API/version and signature documentation; allowed methods/currency; trusted HTTPS webhook/return address; approved real downpayment, hold duration and balance deadline; cancellation, late-payment and refund decisions. The existing 30% and 15-minute simulated settings remain unchanged and do not automatically become merchant policy.

**Implementation:** reuse `PaymentProvider`, provider registry, attempts, receipts, event ledger and reconciliation cases. Follow the selected gateway's official units, client-reference fields, idempotency/recovery rules, TLS requirements, webhook signature/timestamp protocol and outcome model. Never handle card secrets in this application. Store each attempt and verified transaction's original environment; validate evidence against it. Retain the ability to authenticate late events from the original environment after configuration changes. The current one-environment configuration intentionally rejects mismatched attempts; supporting both environments simultaneously requires explicit credential routing and tests.

**Acceptance:** genuine sandbox full payment; approved downpayment then exact balance; pending/failed/cancelled/expired outcomes; invalid signatures; duplicate checkout and authentic webhook replay; concurrent balance payments; timeout before/after provider session creation with the same idempotency key; recovery when the reference was not saved; payment after local cancellation/expiry; amount/currency/reference/environment mismatch; resources lost before confirmation; and out-of-order events. Reconciliation retains received money without automatically restoring an expired booking or refunding it. Sandbox funds never count as live receipts. Disabling new checkout must not disable verification of earlier transactions.

**Release:** keep `config/payments.php` and private overrides disabled until configuration and genuine sandbox evidence are reviewed. Check the private override too. A future live release requires explicit merchant authorization and separate live configuration; test stubs and browser return flags are never payment evidence.

## Phase 2 — administrative reconciliation and actual refunds

### Reconciliation

**Baseline:** CLI refresh/open-case listing and review flags exist; administrator refund notes do not allocate or refund money.

**Requirements:** role-authorized case queue with environment, immutable evidence references, observed/expected amount and currency, reason, appointment and provider attempt; current-password confirmation for monetary decisions; revision checks and idempotent audited actions. Define permissions and whether a second approver is required. Support explicit allocation, duplicate-charge escalation, unknown-owner investigation and refund referral. A case cannot be closed merely by changing a flag: resolution must record actor, decision, reason, linked receipt/refund and timestamps. No edit of verified historical evidence. Avoid health data and credentials in the queue.

**Acceptance:** unauthorized/stale/concurrent decisions rejected; one receipt cannot fund two bookings; unknown/incorrect currency remains unallocated; repeated resolution creates one audit decision; closing one case cannot conceal another; settled balances derive from verified allocations.

### Actual refunds

**Decisions required:** refundable events, full/partial limits, applicable downpayment forfeiture, fees, approval roles, method restrictions and notification wording. Do not infer these from existing review notes or the simulator.

**Requirements:** a separate refund-capable provider contract using official documentation, refund request and attempt records, immutable original transaction/environment linkage, amount ceiling net of previous verified refunds, approval and idempotency keys. Call the gateway outside the scheduling lock. Record pending, confirmed, failed and uncertain refunds; verify through the gateway before reducing paid amounts. Retain cancellation and original payment rows. A resolved policy review is not proof of a refund.

**Acceptance:** genuine sandbox full/partial refunds if supported; duplicate requests and events; timeout recovery with the same key; excessive/negative/wrong-environment amounts denied; concurrent refunds cannot exceed the refundable balance; failed/uncertain refunds do not look completed. Test cancellation and rescheduling independently from financial settlement.

## Phase 3 — email verification and password recovery

Current recovery supports private links from administrators and automated customer links through Resend. The remaining work for this release is hosted mail configuration and an inbox smoke test. Email ownership verification remains separate future work. [Authentication verification](AUTH-VALIDATION.md)

**Inputs:** approved mail provider, verified sending domain, trusted public origin, delivery/retry rules and policy for unverified existing customers. No historical account should be locked out by an unapproved migration.

**Email verification:** store pending email separately, hash random one-use tokens, bind purpose/user/address, set approved expiry, throttle requests/resends and invalidate older tokens. Apply a new email only after verification and any required password confirmation. Never accept a user-supplied return host. Record verified time and minimal audit evidence; avoid token logging and account enumeration.

**Password recovery:** use generic request responses, email/IP rate limits, hashed expiring single-use tokens and server password rules. Serialize token consumption and password replacement; increment `session_version` and revoke other sessions after success. Do not automatically sign in or email passwords. Administrator recovery policy must explicitly account for privileged access and MFA if later introduced.

**Acceptance:** real sandbox mail delivery and callback; nonexistent/known account response parity; expired/reused/wrong-purpose token denial; resend invalidation; concurrent token use yields one success; old sessions fail; unapproved address changes do not take effect; original users remain usable under the agreed transition policy.

## Phase 4 — booking notifications

**Baseline:** reservation history and status pages exist; there is no delivery service.

**Requirements:** transactional outbox entries committed with successful booking/payment/cancellation/rescheduling changes; retrying worker with event IDs, deduplication, delivery status and sanitized errors. Configure transport and sender independently. Define booking confirmation versus payment-hold notices, reminders, balance reminders and cancellation/amendment messages with approved timing. Render the booking's current revision, Philippine-time schedule, reference and payment environment. Distinguish simulated checkout and real receipts accurately. No health answers or secrets in notifications. Failed delivery cannot undo a successful booking or fabricate delivery.

**Acceptance:** mail outage after database commit; repeated worker delivery; reschedule before reminder; cancelled booking suppresses stale reminders; retries do not duplicate logical messages; user and administrator views show actual delivery state.

## Phase 5 — price-changing booking amendments

**Baseline:** current rescheduling intentionally changes date/time only and preserves the original total and receipt ledger.

**Decisions required:** permitted service/room/guest changes, price version selection, quote expiry, financial settlement deadline, discounts and treatment of negative differences. Never invent refund entitlement.

**Requirements:** amendment proposal with old/new immutable snapshots, revision, price difference and customer consent. Under the scheduling lock validate the new room, capacity, duration, cleaning and staff qualifications. Secure replacement resources before releasing the original. Retain the original booking if validation or required payment fails. Use separate linked charge/refund records; do not overwrite an existing receipt or label unpaid differences as paid. Define what remains reserved while settlement is pending and when a proposal expires.

**Acceptance:** higher/lower/unchanged quote, stale price/revision, simultaneous resource conflict, payment timeout, declined amendment, deadline expiry and duplicate confirmation. Original allocation remains safe on failure; totals and history reconcile to verified financial records in the same environment.

## Phase 6 — controlled staff health review

**Baseline:** therapists have no login accounts; declarations are visible to the owning customer, not administrative appointment details or availability responses.

**Decisions required:** which roles may review, appointment assignment constraints, access period, consent/legal basis, escalation and whether any clinical clearance is needed. The software must not infer medical approval.

**Requirements:** explicit staff identity/permissions rather than granting all administrators access; assigned-appointment scope, minimum necessary fields, purpose and access audit; secure sessions and CSRF for review actions. Separate staff review acknowledgment/escalation from source declaration answers. Preserve declaration version and consent. Prohibit inclusion in ordinary reports, emails, logs and payment metadata.

**Acceptance:** another therapist/customer and an unprivileged administrator cannot read health data; revoked assignment loses access; expired access windows fail; access is audited without copying medical content; original disclosure remains immutable. Migration cannot expose existing declarations by default.

## Phase 7 — retention, backups and restoration

**Decisions required:** retention periods by data class, legal/accounting holds, deletion authority, backup schedule/location/encryption, recovery time and acceptable data-loss targets. No durations are assumed.

**Requirements:** inventory accounts, declarations, appointments, audit, financial records, auth tokens and runtime files. Dry-run retention reports with explicit approval, holds, bounded batches and deletion/anonymization audit. Retain required financial relationships and exclude health content from general audit. Encrypted access-controlled backups outside `public/`, documented key custody, off-device copies and rotation. Before deployment run a real restore into an isolated database, apply migrations and verify row counts, relationships, totals, authentication and resource availability. Backups are not successful until restoration is verified.

**Acceptance:** failed/incomplete backup alerts, wrong-database refusal, restore without production writes, legal-hold preservation, least-privilege access, expired-token cleanup, interrupted retention restart and verified recovery. No automatic deletion of current records is part of this delivery.

## Optional backlog

Room/catalog editing and maintenance controls; broader operating-hour/business settings; CSV/PDF exports; customer profile editing; MFA; and true pending rescheduling approval are separate enhancements. Each needs its own authorization, data changes and acceptance criteria. Existing status screens, review acknowledgments and administrator credential controls must not be mislabelled as these features.
