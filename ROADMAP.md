# ApartmentYar — Product Expansion Roadmap

All existing features must remain available. Preserve the emerald Persian RTL interface, shared web/Android application, independent owner and resident ledgers, isolated guest data, and single-building resident access. Do not introduce online charge payments. All Markdown documentation remains English. The WordPress migration follows feature completion and regression testing.

Status labels: **Code added** means source committed, not verified or released. **Planned** means not implemented by this change.

## Phase 1 — Utility and accounting automation

| Feature | Status | Acceptance criteria |
| --- | --- | --- |
| Common water, electricity and gas bill allocation | Code added | Exact whole-toman shares, preview, selected payer role, existing draft/issuance pipeline |
| Allocation by floor | Code added (manual coefficients) | Per-unit coefficients, validation, exact allocation; automatic floor defaults remain planned |
| Submeter register and historical readings | Code added (manager UI, schema and isolation tests; pending verification and deployment) | Meter identity, unit, utility, timestamps, replacement/reset history, duplicate protection |
| Automatic monthly charge issuance | Code added (manager-run scheduled drafts; unattended scheduler pending) | Persian calendar schedule, preview/approval rules, idempotency, job logs and retry |
| Expense invoice and image attachments | Planned | Private storage, manager/accountant authorization, validation and linked accounting entry |
| Bulk SMS to debtors | Code added (opt-in, verified phone, separate owner/resident balance, queue, worker; provider configuration and deployment pending) | Verified recipient scope, preview, opt-in/settings, deduplicated delivery and retry |
| Annual building budget | Code added (category budgets and actuals; verification pending) | Category budgets, actual spending, variance, period selection |
| Debt installment plans | Planned | Separate owner/resident obligations, schedules, partial settlement, no double posting |
| Recurring expenses | Code added (monthly templates and confirmed payment posting; unattended scheduler pending) | Templates, scheduled drafts, confirmation and duplicate prevention |
| Excel bulk import | Code added (XLSX template, validated preview, atomic unit insert; runtime verification pending) | Validated workbook, dry-run, duplicate checks, atomic commit |
| Configurable late fees | Code added (per-invoice capped percentage calculator; automatic policy pending) | Explicit policy, grace period, caps, immutable calculation history and reversals |
| Major repair reserve | Planned | Dedicated fund, transfers and reconciliation |
| Monthly cost comparison | Planned | Net expense comparison with reversal handling |
| Annual financial reports | Partial (cash balance report, date filters, printable/Excel export; full accrual statements pending) | Reconciled ledger totals, exports and date filters |
| Unit clearance certificate | Planned | Point-in-time balance, debt/credit and manager-issued document |
| Petty cash | Planned | Custodian, advances, receipts, settlement and audit |
| Automatic monthly financial report delivery | Planned | Authorized recipients, scheduled reports and delivery history |

## Additional approved requirements

| Feature | Status |
| --- | --- |
| Purchase and sale invoices | Code added: itemized records, validated totals, printable documents. Invoice settlement and non-unit sales accounting remain separate work; recording a document does not post cash. |
| Receipt and payment vouchers | Code added: print existing cash transactions without duplicate posting. |
| Cash balance statements | Code added: per-account opening, incoming, outgoing and closing totals with Excel/PDF printing; not a full accrual balance sheet. |
| Custom charge formula | Code added: fixed amount and per-area, resident, parking and storage coefficients; shares enter the existing draft and approval process. |
| Shared and private meters | Code added: individual and common meter types, reading history, common bill allocation. |
| Pool, class and event bookings | Code added: manager schedules, seat registration and cancellation, shared-space overlap protection; class registration is free for now. |
| Bulletin board | Existing implementation retained, including general and building announcements. |
| Financial balance SMS | Code added: verified linked contacts, resident opt-in, manager selection, daily deduplication, separate dispatch worker. Requires an approved dedicated Melipayamak template with one summary parameter, server-only MELIPAYAMAK_BALANCE_BODY_ID and BALANCE_SMS_WORKER_KEY, a deployed worker and scheduled invocation. Never reuse the OTP template. No SMS has been sent during implementation. |

## Phase 2 — Building operations

- Meeting minutes and board resolutions: draft, approval, attachments and resident publication.
- Building insurance: policies, renewal reminders and protected documents.
- Contract and document archive: categories, private storage, expiration and access audit.
- Move-in and move-out workflows: clearance, scheduling and independent occupancy ledger reconciliation.
- Visitor management: resident authorization, minimum personal data, expiration and access logs.
- Parcel management: receipt, notification, collection and privacy.
- Dedicated building website: opt-in, public-only content and no exposure of resident or financial records.

## Phase 3 — Resident experience

- Confidential complaints: protected author identity, manager response and status tracking.
- Emergency contacts: building-specific directory, permissions and verification.
- Building event calendar: Persian dates, reminders and access scope.
- Cleaning requests: categories, assignment and workflow.
- Lost and found: posting, claim and moderation.
- Resident service directory: categories, management and reporting.

## Phase 4 — Completion and WordPress migration

For every feature, verify live and guest presentation, role-based authorization, building isolation, offline/error states, accessibility and mobile layouts. Guest writes, if enabled, must use isolated disposable state rather than live records.

Use database migrations, automated tests, and an isolated staging environment for any new persisted data. Monetary values must use integer toman, with server-side validation, transaction boundaries, immutable audit records, and idempotent scheduled operations. Do not apply unverified migrations to production. Verify backup and restore, native Android packaging, and BazaarUpdater behavior before release.

After feature parity is established, move the backend to a dedicated WordPress plugin with custom tables and REST endpoints. Preserve existing React screens, identities, accounting history and access controls. Validate migration reconciliation before switching environments.

## Inter-unit rental billing

Source code added: approved parking and storage rentals are previewed with the Persian billing month and posted as matched invoice debits and non-cash owner credits in a single transaction. Partial months are prorated by days. Credits offset the lessor's owner invoice; unused amounts remain on the owner ledger. An overlap check prevents a rental from being billed twice for the same dates. Changed occupancy accounts block posting until reviewed. No cash receipt or expense is generated. Final database and UI tests and production deployment are pending.
