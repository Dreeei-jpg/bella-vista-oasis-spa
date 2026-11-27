# Feature verification — 17 November 2026

This inventory was checked against the PHP routes, modules, schema, migrations and tests in this project before implementation. The initial extension used the user's feature list and existing checklists because no separate feature-gap report was available. A subsequent authentication-validation document was supplied and checked separately in [AUTH-VALIDATION.md](AUTH-VALIDATION.md); its missing password recovery is now implemented. No broader report-specific completeness is claimed.

The user subsequently confirmed that no external gateway is needed, asked to retain the current policies and asked for no visible “prototype” wording. Provider integration is therefore deferred. Real checkout remains disabled, the provider registry remains empty, and no credentials, provider success or refund policy have been invented. The customer-facing source already contained no “prototype” wording. Test checkout continues to disclose that no funds are transferred.

## Verified feature inventory

| Request | Existing implementation and evidence | Result / action |
|---|---|---|
| Customer/admin registration and access | `auth.php`, `public/auth/`, `require_role()`, owner-filtered appointment queries | Implemented. Separate roles, CSRF, hashed passwords, session invalidation and administrator invitations retained. Email ownership is not verified. |
| Bookings and duplicate submissions | `booking.php::create_booking()`, unique request key, scheduling row lock | Implemented; regression and concurrent-process tests run on a separate database. |
| Prices and guest limits | Catalog prices; server-side room/service/guest validation; exact percentage helpers | Existing ₱800/₱1,800/₱4,000 + ₱750 pricing preserved. Corrected integer casts that discarded fractional catalog prices; whole-peso callers retain existing results. |
| Availability, cleaning and staffing | `room_available()`, `available_therapists()`, `appointment_window()`, `staffing.php` | Implemented. Half-open overlap checks, cleaning after treatment, shift coverage, breaks, qualifications and named therapist preferences retained. |
| Health declaration | Immutable customer-owned declarations; required before booking; customer's own appointment details | Implemented collection and customer access. No clinical approval or administrative/staff health-review workflow. |
| Simulated full/downpayment/balance | `demo.php`, `demo-checkout.php`, `demo_payments` | Implemented; separate from provider records. Current 30% downpayment, 15-minute hold and six-hour change notice retained. |
| Real full/downpayment/balance | `payment_plan()`, `initiate_payment()`, provider interface | Orchestration exists, adapter absent. Deferred by updated scope. Demo policy values are not copied into real-provider settings. |
| Authentic webhooks and provider outcomes | `receive_payment_webhook()`, raw-body authentication interface, independent receipt lookup | Boundary exists; no provider signature implementation. Genuine sandbox/live verification has not been performed. |
| Duplicate provider requests, timeout recovery and late money | Persistent attempts, replay IDs, unique transaction references, `initiation_uncertain` and late-payment review cases | Infrastructure exists; provider-specific retry/reference recovery and authentic outcomes remain unverified. |
| Payment provenance | Previously only global payment environment configuration; no durable per-transaction environment | Added migration 008 and provenance to attempts, provider transactions, webhook events and reconciliation cases. Historical rows remain `legacy_unknown`; simulated records remain in their own ledger. |
| Actual refunds | Refund requests, cancellation records and review notes; no provider refund method | Review only. Resolving a review does not send money. Phased requirements prepared. |
| Administrative reconciliation | CLI verification and open-case listing; transaction allocation flags | Partial. No controlled allocation-resolution interface or audited resolution workflow. Requirements prepared. |
| Email verification | No token, mail delivery or verified-email state | Absent; requirements prepared. Administrator invitation links are manually shared, not emailed. |
| Password recovery | Forgot Password and reset routes, administrator queue, Resend HTTPS transport and migrations 009–010 | Administrator-assisted and automated one-time links implemented. Isolated recovery and concurrency tests passed. Live email needs private configuration and hosted delivery verification. |
| Booking notifications | On-screen records only; no mail transport, outbox or notification worker | Absent; requirements prepared. |
| Price-changing amendments | Customer/admin rescheduling preserves service, room, guests, duration, price and ledger | Absent. Existing safe date/time rescheduling retained; requirements prepared for financial amendments. |
| Controlled staff health review | Therapists are staff records, not login users; no health-review permissions or access audit | Absent; requirements prepared without exposing declarations to all administrators. |
| Retention and backups | Migration tools and manual backup guidance; no retention worker or restore verification workflow | Partial operational guidance only; requirements prepared. A private backup and record-preservation comparison are required for this migration. |

## Optional enhancements — separate scope

| Enhancement | Verified baseline |
|---|---|
| Room editing and maintenance controls | Room status/calendar display exists; `room_blocks` affects availability. No administrative create/edit maintenance or room CRUD interface. |
| Broader business settings | Administrator can change simulated checkout enablement, percentage and hold. No general hours, catalog-price or staffing-requirement editor. |
| Report exports | On-screen daily reports exist. CSV/PDF export is absent. |
| Customer profile editing | Registration and customer records exist. No self-service profile editor. Admin email/password changes are separate. |
| MFA | Not implemented. Password reauthentication and login throttles are not MFA. |
| Rescheduling approval | Eligible changes are applied immediately; admin can acknowledge change history. This is not a pending-approval workflow. |

These optional items are not requirements for the existing booking/payment checklist and were not silently added.

## Changes in this delivery

1. Add durable provider environment provenance and environment-scoped uniqueness. Reject missing/mismatched provider evidence before writing. Retrying/reconciling an existing attempt requires its original configured environment. New checkout cannot mix provider environments on an existing booking or enter a simulated booking.
2. Show environment labels on customer/admin provider activity and separate live, provider sandbox and unknown historical receipt totals. Existing historical monetary records are not reclassified as live revenue.
3. Preserve fractional prices using integer centavos; preserve all existing whole-peso prices and booking rules.
4. Align browser password limits with the server: 72 bytes for customer registration/bcrypt fallback, up to 512 bytes for supported administrator passphrases and login. Reject null-character registration passwords that cannot subsequently sign in.
5. Correct active checklist expectations and document deferred requirements and actual verification.
6. Add the authentication document's missing password recovery with expiring single-use links, administrator reauthentication, explicit identity confirmation, CSRF, throttles, audit events and session invalidation. Revalidate authenticated pages restored through browser history after logout.

Migration 008 adds fields and changes environment-scoped unique indexes; it does not overwrite old transaction identifiers, amounts, dates or statuses. Historical environments must never be inferred from today's configuration. A provider adapter must set `PaymentObservation::environment` from documented authenticated evidence and reject a contradictory response. No adapter has been supplied in this delivery.

See [phased requirements](IMPLEMENTATION-PHASES.md) and [current verification](VERIFICATION-2026-11-17.md). Historical phase reports remain historical evidence, not new test executions.
