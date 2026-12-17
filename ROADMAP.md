# آپارتانو | مدیریت آپارتمان

Brand domain `apartano.ir`.

Selected logo: the owner-provided green building with balconies and a tree, paired with the Persian آپارتانو wordmark, APARTANO and the domain. Use the full artwork for brand pages and the building mark alone for launcher and PWA icons.

Reviewed 2026-12-12 · Branch `arena/82d35a90-ideal` · [Previous scope and acceptance details](https://github.com/kamandbeauty/Ideal/blob/3ffaecef0bf76ac4226da5e54e2fc34a3dfa11d8/ROADMAP.md)

Work from the first open item. If blocked, record the dependency and continue with the next independent item. Reuse earlier work after checking it against the current entry points. Keep deferred items out of the active queue until requested. Update this file in the same change as the work. Check a box only after recording the commit, test result and deployed version where applicable.

## Migration checkpoint · 2026-12-14

Branch `feat/apartano-wordpress-parity-20261214` starts from `7f03b3c`; newer local-only work was not available for inspection. Do not merge until the newer development history is reconciled. No production deployment or database migration was performed.

- R18 / D2: resident repair request form, sanitized descriptions, server-side building and unit membership checks, private requester-only history and manager-only completion. Source commits `1b7b027` and `56487da`. Assignment, recurring maintenance and other facilities still open.
- R13 / D4: guest can open existing manager setup, edit, invoice, repair and poll forms; save actions return to home with a read-only notice and no data mutation or API call. Source `cf1136a`. Regression tests updated in `307b0f0`; not executed yet.
- Online unit charge checkout is deferred to version two: disabled in app configuration and payment-start API (`06fa041`). Existing callback handling, manual receipts and SMS top-ups preserved.
- No legacy sample records need to be imported. Preserve live data, existing financial history and backups. Full migration, PHP/JS tests, live WordPress permissions testing and release approval remain open.

### Group charge checkpoint · 2026-12-14

- R17/R30/C1: added all eight integer-toman calculation methods, explicit occupancy count, optional vacancy exemption, server-calculated preview with editable per-unit amounts, final total, and owner/resident selection for the batch. Zero amounts skip invoice creation. Rates and vacancy policy persist per building upon issuance; issued invoices retain calculation snapshots.
- Batch issuance reuses the invoice pipeline under the existing building lock and transaction. It validates the current preview, rejects foreign/duplicate units and repeated batch IDs, and rolls back on failed inserts. Source commits `8dbbc87`, `09bf7cb`, `f08202d`.
- PHP syntax and 25 formula/confirmation assertions passed for the exact Git blobs `64a7b4d8c6cd480c266ded2d7d3fc55a6622da18` and `78dfe32f2521bc27690bb3c11245920c393b2b53` (tests `13feefa`). Mocked UI test added in `27aa0ba`, not executed. Real WordPress transaction, concurrent request, role isolation, historical snapshot and UI verification remain required. Existing units with unknown occupants must be updated before using occupancy-based methods or vacancy exemption. R30 remains open for full acceptance.
- Still to port: accounting funds and checks, rental offsets, meters, budgets, purchase/sale documents, facilities, messaging, notifications, exports and attachment access. No production deployment.

### Cash management checkpoint · 2026-12-14

- R11/C3: ported multiple cash/bank accounts with opening balances and historical receipts/expenses retained in a default account, explicit fund selection on receipt/expense, paired internal transfers represented by one atomic event, and fund balance/history screens. Transfers preserve aggregate cash; negative balances are permitted as in the legacy contract.
- Managed received and issued checks: create with serial, bank, party, fund, due date (Gregorian date input), and amount. Received checks require an existing invoice and inherit its owner/resident allocation. Pending and returned checks do not move cash. Clearing creates a linked payment or expense through the existing invoice pipeline; duplicate clearance, cross-building funds and excess invoice payment are rejected. Check operations use the existing manager-only building lock and transaction.
- Source commits `b98f02d`, `c387c20`, `a845320`, `b10b3b8`. PHP 8.4 syntax checks and all 25 contract assertions passed for exact Git blobs `3c762e0ee1017adb164cc6b2d241cfd3503f45d5` and `8443b80951f6f8093262aa0bd1a3bd25621c76b9` (test commit `aa38c66`). The tests use a stub of the invoice pipeline; real WordPress DB concurrency/authorization, UI regressions, reversals, accountant role and full financial reconciliation remain open. No production deployment.

### Parking/storage rental checkpoint · 2026-12-14

- R18/D2: WordPress rental catalogue, member-scoped rental request, manager approval/rejection, overlap validation, inclusive date range and prorated monthly amount. Added a period selector in group charge issuance with server-calculated paired debit/credit, editable base charge, net invoice and carry-forward credit. A monthly cycle is recorded once per role under the existing building lock/transaction; zero net charge is not invoiced. Credit and rental breakdown are shown on statements and print views. No cash event is created.
- Current implementation uses Gregorian dates/months and the same selected account role (owner or resident) for both sides. Mixed-role rental contracts, early termination/correction, Persian calendar controls and historical backfill still require work. A manager can explicitly omit rental offsets for supplementary charge issuance.
- Source commits `d5023da`, `7f7f15a`, `81fba98`, `e7e1cca`, `a8714e3`, `f0d85d3`. Added PHP regression suite in `0a1c41f`; not executed. WordPress transaction, authorization, UI and device tests remain open. No production deployment.

### Meter and utility billing checkpoint · 2026-12-14

- C1: manager-only water, gas and electricity meter setup for common areas or individual units, integer register readings, chronological validation, consumption history and explicit replacement baseline. Bills can use actual total or a rate per consumed unit; shared bills are split equally with exact integer-toman totals and individual bills go to the associated unit. Owner/resident liability is selected at issuance.
- WordPress issues invoices and marks readings billed within the existing building transaction; repeated issuance is rejected. Invoice details and print views retain consumption period and scope. No cash movement is recorded until a payment is received.
- Source: `83897e9`, `8429a39`, `c400b2a`; contract test file added in `c0e7003`. Tests added but not executed in this session. Live WordPress, UI and concurrency verification remain open. Dates are Gregorian, readings use whole register units, shared allocation is equal only; decimal readings, Persian calendar, additional allocation methods and recurring jobs remain open. No production deployment.

### Budget and purchase/sale checkpoint · 2026-12-14

- C3: monthly expense budgets by seven categories, append-only budget revisions, monthly/yearly cash performance and budget variance, itemized settled purchase/sale documents with counterparty, reference, date and fund. Server calculates line totals, rejects repeated document references and foreign funds, and writes under existing manager-only building transaction.
- Purchases debit the chosen fund and sales credit it once; reports include ordinary expenses and receipts, and exclude internal transfers and opening balances from income/expense. Ordinary expenses can now carry a category. Existing records default to other.
- Source commits `a1ce7d4`, `a97733f`, `bcc0c55`, `ce97da1`. Contract tests added in `79c7319`, not executed in this session. Live WordPress, UI and concurrency checks remain open. Dates and reporting periods are Gregorian; only immediately settled documents are supported. Credit purchases/sales, partial settlement, formal printable documents, reversals and Persian calendar remain open. No production deployment.

### Shared-space reservation checkpoint · 2026-12-14

- R18/D2: managers can create/edit common spaces, configure weekdays, hours, capacity, per-unit active booking limit, flat reservation fee and active status. Members request a slot for an authorized unit/account. Pending and approved reservations block overlapping slots under the existing building transaction; adjacent slots are allowed. Members see only their own reservation details and anonymized occupied slots.
- Manager approval/rejection and cancellation of pending/free approved bookings are implemented. Paid approval creates a linked invoice atomically using the fee snapshot; no cash movement until receipt, no online payment. Approved paid cancellation is blocked pending financial reversal support.
- Source commits `955dfdd`, `7e2e520`, `e80dec1`. Contract tests added in `7e0e5f4`, not executed in this session. Live WordPress, UI, concurrent bookings and financial rollback checks remain open. Dates are Gregorian with Asia/Tehran times, space usage is exclusive, fee is per booking. Standalone reservation portal, paid cancellation/refunds and notification delivery remain open. No production deployment.

### Private messaging checkpoint · 2026-12-14

- R19/D3: private building-manager/member conversations keyed by unit, account role and active member identity. Managers can initiate/reply to accepted members; residents and owners see only their own thread, including isolation from other members with the same unit and role. Pending invites and revoked members cannot send or read; managers retain historical audit access, read-only after revocation.
- Server validates and sanitizes message body, records unread state by conversation side, and filters raw message events out of workspace history. UI supports inbox, history, send, explicit mark read and manual refresh; guest uses a read-only sample. Existing building lock and request uniqueness apply.
- Source commits `07355ef`, `d5f8117`, `c125b61`; contract tests added in `d506690`, not executed in this session. Live WordPress authorization, concurrent sends, UI regression, pagination, push/SMS notification and private attachments remain open. No production deployment.

### Notifications and debt reminders checkpoint · 2026-12-14

- R20: in-app notification inbox derived from authorized financial, community, repair, rental, reservation and private messaging events. Per-actor read receipts and unread badge, links to relevant pages, manual refresh. Managers can record a debt reminder using server-calculated outstanding invoice balance; one reminder per invoice per Tehran calendar day. Guest sample remains non-persistent.
- SMS preference defaults off. Optional reminder outbox selects only active, consenting members of the invoiced unit and role. Outbox is preparation only; no provider delivery, SMS debit or push delivery is claimed. Provider integration, consent recheck at actual send time, reliable queue processing, delivery receipts, scheduled reminders and Web Push remain open.
- Source commits `4fc7e38`, `23c1a5a`, `0e85c70`, `6f6dcc2`; contract tests added in `8c715cd`, not executed in this session. Live WordPress, UI and concurrency verification remain open. No production deployment.

### Financial export and printing checkpoint · 2026-12-14

- R21/R22: added building print identity settings (issuer, address, registration, phone and footer), captured on new invoices; A4 and 80mm thermal print layouts with charge breakdown, receipts, outstanding balance and a QR encoding only the invoice identifier. A4 includes physical stamp/signature spaces.
- Genuine offline .xlsx generation using OOXML and ZIP storage, not renamed CSV/HTML. Resident exports include their authorized invoices and receipts; manager exports additionally include funds, expenses, settled purchase/sale documents and budget performance. Persian RTL worksheets, numeric toman cells and escaped literal text. Printable financial report uses the same scoped data.
- Browser print dialog can save PDF where supported. Direct PDF generation, uploaded stamp/signature images, authenticated QR lookup, native thermal printer integration and full WordPress/browser/Excel acceptance tests remain open. No tax-authority certification is claimed.
- Source: `11a7d85`, `00aa8f2`, `606449e`, `8a5c80e`, `1055b33`. Regression files `8bf3f0d`, `cff55fb`. JavaScript syntax checked against fetched source, generated sample XLSX ZIP directory and CRC checked, and sample QR decoded independently with OpenCV. Full regression suite not executed. No production deployment.

### Private image and payment evidence checkpoint · 2026-12-14

- R23: repair image and manual payment evidence upload, JPEG/PNG/WebP input limited to 2 MiB and bounded dimensions, server-side WebP conversion using GD, private InnoDB image storage separate from event metadata and no public media URL. Authenticated image retrieval checks building, current unit role and original submitter or manager.
- Members report payment with image, invoice, amount and normalized bank reference. Manager reviews and approves to selected fund through existing payment pipeline or rejects. No balance change before approval, duplicate reference/review checks and atomic image/event storage. Guest writes remain blocked.
- Source: `408a5dc`, `f054d72`, `0447103`, `f37bf41`, `9d65078`; regression tests `e374981`. JavaScript syntax checked; PHP/GD, DB installation, authorization, concurrency, receipt reconciliation and browser acceptance remain unverified. Only one image per submission; encryption at rest, attachment retention, file quotas and message attachments remain open. No production deployment.

### Staff role access checkpoint · 2026-12-14

- R03/R06/R18: building-scoped accountant, guard and technician roles use the existing phone/OTP invitation and revocation path. Staff roles are separate from unit owner/resident roles. Managers see staff directory and assign repair jobs to active technicians. Technicians see only assigned repairs and can mark them complete, including authorized repair-image access. Guards see approved reservation schedules and can register same-day arrivals; duplicate arrival is rejected. Accountants have a read-only financial projection, without raw actor or bank-reference fields.
- Server enforces operation and record scope, staff-only UI is restricted; existing manager, owner and resident permissions retained. Source commits `cf3f323`, `26dac32`, `19d5797`, `ce28083`, `7e94575`; tests added in `a0fdbc2`. JavaScript syntax checked; PHP contract and live WordPress/OTP/UI tests not executed. Accountant write privileges, multi-role switching, tenancy dates, fine-grained permissions and production acceptance remain open. No deployment.

### Invoice adjustments and advance payments checkpoint · 2026-12-14

- R10/R32: append-only discounts, manually assessed late fees and downward corrections with mandatory reasons, preserving original invoice. Shared balance calculation includes adjustments, actual receipts and consumed advances; payment posting, receipt approval, reminders and gateway quote use the adjusted amount.
- Separate unit/role advance ledger, cash received into selected fund once, explicit application to an outstanding invoice without additional cash movement. Reject duplicate receipt references, over-application and use across unit/role. Monthly cash-flow reports include advance deposits, not subsequent application. Installment schedules up to 24 rows require dates in ascending order and exact current balance; later receipts/credits display sequential allocation, and changed balances flag a stale plan.
- UI includes adjustment and installment forms, advance ledger and updated invoice/Excel/print breakdowns. Commits `78ab063`, `835ba8b`, `7b48a1f`, `467327d`, `80320f1`, `77ba399`, `638cba7`; regression fixture `4eac3ed`. JavaScript syntax checked, PHP contract and live WordPress tests not executed. Dates are Gregorian; automated penalties/collection and due-date notices, full receipt/expense reversals, refunds, approved paid booking cancellation, transfer between accounts and tenancy-period isolation remain open. No deployment.

### Compensating entries and fund reconciliation checkpoint · 2026-12-14

- R10/R11: manager-only full reversal of manual payment, expense, settled purchase/sale, advance deposit/application and invoice adjustment. Original event retained; one linked compensating event restores invoice and advance balances and posts inverse cash movement where applicable. Reason required, cash reversals require unique reference and sufficient funds for outgoing refund. Prevent duplicate reversal, refund of consumed advance and reversal of penalty that would create overpayment. Gateway payments and cleared checks remain excluded pending dedicated settlement workflows.
- Fund reconciliation records actual observed balance, server-calculated expected balance, difference and reason without changing cash. UI, cash ledger, receipt state, financial report, print and XLSX reflect reversal history and reconciliation. Refund is an accounting record of a separately executed transaction, not a transfer of funds.
- Source: `15fadb2`, `4e0d9ea`, `05c36dc`, `797785b`, `6e8bc60`, `0c975e2`, `f2bf67c`, `5ac9196`, `a69e5f9`, `915ed4f`. Tests `3ae1b61`, `8561c52`; JavaScript syntax checked, PHP and live acceptance tests not executed. Partial refunds, bank statement import/matching, gateway/check reconciliation, booking refund cancellation and tenancy isolation remain open. No production deployment.

### Ownership and occupancy periods checkpoint · 2026-12-14

- R05: manager can begin or close a unit/role period effective the current Tehran date. Replacement revokes prior membership and requires OTP invitation acceptance even for existing accounts. Closed periods retained for manager audit. New invoices and advances carry a period ID, and credits cannot settle another period's invoice. Member invoice/receipt/notification access and rental/reservation visibility are scoped to active membership and period. Legacy unassigned financial documents remain manager-visible and are not automatically attributed to a replacement.
- Transition blocks unresolved rentals, rental carry balances and pending/future approved bookings. UI displays period dates, debt and credit and provides a change form, period-specific advance ledger and XLSX invoice labels. Source commits include `c80dcd4`, `ec5d4e3`, `54f8298`, `7972d63`, `4fc0e3c`, `f8b63be`, `f8e296a`, `b6f0170`, `02f0977`, `0e0a020`, `7793825`, `462eeba`, `5673549`; regression fixture `55ed78d`.
- JavaScript syntax checked; PHP fixtures, OTP, database and live UI acceptance not executed. Gregorian effective dates are today only, one active period per role, no automatic prorating, historical self-service, legacy attribution or invite renewal UI. Former occupants' nonfinancial histories still require separate lifecycle review. No production deployment.

### Dashboard, debtor report and responsive navigation checkpoint · 2026-12-14

- R14/R15/R22/R26: manager dashboard now derives real outstanding balances, settled invoices, cash funds, unreviewed payment receipts, open repairs, pending rental/reservation requests, unread messages and notices from the authorized workspace. Resident dashboard displays own invoices and requests only; staff-only view retained. Six-month Gregorian net cash-flow chart includes compensating entries and distinguishes negative amounts. Group debtor accounts by unit, role and tenancy period; rank by outstanding balance (not overdue status), drill down to invoice cards and export a dedicated XLSX sheet.
- Responsive green RTL layout uses existing Persian font, KPI cards, recent activity and grouped overview/accounting/service navigation with accessible controls and mobile breakpoints. Source commits `72f1f86`, `ba0f24f`, `3cac73d`, `d4e488f`, `3600abb`. Regression fixture `fe31969`; 18 calculation assertions executed against fetched JavaScript in an isolated runtime and passed. Full browser UI, phone/tablet screenshots, legacy test compatibility, live permissions and WordPress integration remain unverified. Chart dates are Gregorian; no production deployment.

### Unit import, daily Jalali inputs and form validation checkpoint · 2026-12-14

- R16/R17: unit edit and bulk import support block, floor, area, occupancy, parking/storage counts, owner/tenant names and phone numbers; contact metadata does not grant account access. Normalize numeric unit numbers, enforce uniqueness per floor/block, validate and atomically save up to 100 rows per import and cap building at 500 units. Browser reads the conventional first worksheet (sheet1.xml) of bounded .xlsx workbooks, inline/shared strings and stored/deflated ZIP entries, rejects formulas and unsupported formats; provides a real XLSX template and simple delimited-text paste alternative.
- Daily date forms accept validated Jalali text and normalize to ISO Gregorian for the existing API; installment dates also accept Jalali. Monthly budgeting, rental billing and cash charts remain Gregorian. No graphical Jalali date picker yet. Improve progress, duplicate submission handling, error display, invalid-field styles and unit labels.
- Source commits `2fed5b2`, `690eb30`, `7227246`, `5a88176`, `a0b04b6`, `38cb939`. Tests `39ed39b`, `6409629`; 18 isolated JavaScript assertions passed and syntax checked. Actual workbook import/browser device and PHP/WordPress integration tests not executed. CSV paste is simple delimiter-based, not a fully quoted CSV parser. Full button inventory, monthly Jalali accounting, legacy nonnumeric unit identifiers, exact vacancy billing acceptance and deployment remain open.

### API security and ledger reliability checkpoint · 2026-12-14

- R06/R27/R33: validate REST payload shape and bounded body size before building locks, enforce app header and administrator REST nonce, reject corrupt JSON ledger rows and malformed building snapshots instead of silently omitting financial records. Add building/sequence index for existing installations via admin upgrade and fresh activation. Generic errors on caught workspace exceptions preserve transaction rollback.
- OTP: retain per-phone limits and introduce fixed hourly ceilings per directly observed IP (30 sends and 120 verification requests). Uses hashed keys and existing database lock. Reverse proxy/shared-IP configuration must be reviewed on staging. Private conversation keys now include occupancy period; historical conversations remain manager-auditable and are not reopened for a returning tenant. Fix numeric input conversion and allow legitimate numeric poll choices.
- Commits `d3f47a1`, `5bf0aee`, `cdf02e6`, `db26ea2`, `39f9e6d`, `82fd1d4`, `8b60e2d`, `af00cc0`, `ec1f39b`, `d44a259`. Regression `36e96db`: 49 PHP assertions passed using identical Git blob copies in isolated PHP with WordPress mocks; PHP lint passed for the new module and fixture; JS syntax checked. Full PHPCS/WPCS/PHPStan, database migration/concurrency, live OTP, real REST authentication, performance benchmark and deployment remain open. No production installation.

### Reproducible release quality gate · 2026-12-14

- R29/R33: added development-only Composer configuration for full WPCS and PHPStan level 5 with WordPress stubs, a runner that executes every lint/contract/build/UI/static check and preserves independent logs, and branch-specific GitHub Actions workflow. No broad suppressions or production dependencies added.
- First actual CI run [49295226202](https://github.com/kamandbeauty/Ideal/actions/runs/49295226202): PHP and JS lint passed, PWA build passed, 12/15 PHP contract suites passed, 4/4 standalone JS suites passed, UI 79/83 passed. PHPStan reported four findings; WPCS exited 2 with JSON report preserved in artifact 16754218404. The historical counts in R33 are not a fresh measurement of this branch.
- Corrective commits `045843b`, `2375d00`, `f8d5abf`, `6d4a7ad`, `175c15b`, `e771956`, `4f1bdca`, `278021d`: address PHPStan findings and repair test fixtures/selectors without disabling tests. `a75ef17` prints WPCS counts to CI logs. Follow-up run [49295645013](https://github.com/kamandbeauty/Ideal/actions/runs/49295645013) started; results not yet verified at this checkpoint. No production deployment or assertion of zero outstanding defects.

### WPCS formatting and manual remediation · 2026-12-14

- Confirmed run 49295645013: 19,649 WPCS errors + 1,086 warnings, 20,153 fixable; PHPStan level 5 clean, UI 83/83, PHP contracts 15/15, standalone JS 4/4, PWA build passed.
- Run 49296093577 applied PHPCBF to 19 PHP files and committed only after all non-WPCS checks passed. Verified commit `92ef7f0`: 454 errors + 122 warnings, no remaining automatic fixes at that point (97.2% reduction in total findings).
- Manual remediation: hardened session/gateway/admin inputs and output, prepared 21 dynamic table identifiers using WordPress 6.2+ %i placeholders, renamed nonstandard PHP variables; minimum WordPress version explicitly 6.2. Run 49297176817 verified 411 WPCS errors + 132 warnings (28 fixable), all 83 UI tests and 15 PHP contract suites passed; PHPStan reported three redundant type checks. Corrective commits `68900cf`, `7edcc47` removed redundant checks without bypassing WordPress sanitization or token validation.
- Restored the legacy manager-workspace fixture with valid ledger records, WordPress error stubs and a corrupted-history regression; added it to the unified quality gate (`aab85a6`, `b90a691`). Latest run 49297470039 started; final results not yet verified when recording this checkpoint. Remaining WPCS findings include Yoda conditions, documentation, necessary transactional custom-table queries and specific security/formatting diagnostics. No blanket suppression, no production deployment.

## Active v1 completion queue · 2026-12-14

This queue supersedes the older execution order below; its detailed acceptance criteria remain applicable. No item is closed solely because source exists or mocked tests pass. Production on apartano.ir has not been verified from this branch. Latest fully verified plugin audit at `2d51e0f`, run [49304185166](https://github.com/kamandbeauty/Ideal/actions/runs/49304185166): WPCS 0 errors/114 warnings (109 direct-query/cache findings, 1 schema change, 4 JSON findings); PHPStan level 5 0 errors; 19 PHP suites, 4 standalone JS suites, 83 UI tests and PWA build passed. Full tracked-PHP audit remains open, including test fixtures and their isolated mock definitions. Prior verified formatting commit `7a787e0` reduced test WPCS findings from 8,970 to 387.

### Completion batch: recurring plans, evidence, PDF and Jalali picker

- Monthly charge, paid-expense and repair-service plans now use the building lock, server-validated allocation and append-only cycle markers. Execution requires manager confirmation; a cycle can only be recorded once, after its due date. Recurring periods are still Gregorian, and only the current month is executable; automatic scheduler and missed-period recovery remain open. No automatic cash withdrawal or online payment.
- Private expense and purchase-document images use the existing bounded WebP storage. Access is manager-only, with explicit regression coverage.
- Direct offline PDF download is available from the invoice A4/80 mm print view and financial report. It rasterizes Persian text into JPEG pages within a real PDF, preserves QR on invoices and marks guest output. PDF object offsets, dimensions and payload tests passed; visual/device acceptance, text search, real stamp/signature upload and QR lookup remain open.
- Daily date inputs now have a Jalali calendar selector with Persian month names, Saturday-first grid, current date, leap-year handling and validation. The API still receives ISO dates. Monthly financial period conversion is not yet complete.
- Source commits `253f5ba`, `588fb12`, `3ca64b8`, `59981e1`, `6ab2f59`, `0270d0b`, `4f50cf4`, `7b83ce3`, `acdf7c7`, `a62a52f`, `10151e5`, `b144f09`. Run [49383853804](https://github.com/kamandbeauty/Ideal/actions/runs/49383853804) verified 83 UI tests, recurring and PDF tests, PHPStan zero; WPCS 13 errors/131 warnings, 29 fixable. Calendar-enhanced run 49384118567 pending at this checkpoint. No production deployment.

### Login form and deployed pricing parity

- R16: WordPress web login displays the approved horizontal logo. Validate Persian/Arabic digits locally, focus the invalid field, keep submitted values on server failure, and disable duplicate requests while in flight. Moving to the OTP step focuses the code field. Backend OTP and permissions are unchanged.
- Carry the live 0.16.2 private calculator into this branch: 1–4 free; 5–9 at 15,000, 10–19 at 13,000, 20–49 at 10,000, and 50+ at 8,000 toman per unit per month. No data is sent or saved by the estimator; it does not modify existing billing settings. Online unit-charge payment remains disabled.
- Local WordPress UI contract tests use a mocked transport. Real Bale sending, live WordPress testing and the deployment backup gate remain open.

### Recurring schedule confirmation (R18/R30)

- Current-cycle availability now follows Tehran's Gregorian period and the server's short-month rule, with due dates shown in Jalali. The manager sees whether a rule has not started, is waiting, is ready, was recorded, or was stopped.
- The selected cycle travels with the confirmation so a stale page cannot post the next cycle accidentally. No automated or retrospective issuance, payment or cash withdrawal was added.

### Disposable WordPress acceptance checkpoint

- Built and activated 0.16.3 on a fresh isolated WordPress with SQLite. The real public entry emitted the login logo configuration and versioned assets. A real REST round-trip verified an anonymous request is denied, two separate managers each create a building with five units, and each can only read and mutate their own building.
- Reproduce with `WP_ENVIRONMENT_TYPE=local wp --path=/path/to/disposable-wordpress eval-file tests/apartano-wp-local-smoke.php`. Use a fresh loopback-only site with the plugin already activated; the test refuses non-local or non-empty databases and uses synthetic sessions without contacting Bale.
- Local release checks: 83 UI tests, 20 PHP contract suites and seven standalone JavaScript suites passed, plus PWA build and PHP/JS syntax. PHPStan reports no findings; WPCS reports zero errors and 115 warnings, mostly direct transactional queries. Composer analysis versions are pinned for reproducibility.
- These results do not replace MySQL concurrency, real OTP acceptance, resident/owner isolation across tenancy changes, browser/device QA or backup/restore. Do not mark the release gate complete.

### Financial reporting calendar (R26/R31)

- Dashboard cash-flow chart and monthly/yearly finance report now use the same Tehran Gregorian cutoffs for timestamped entries, preserving the explicit local date of purchase/sale documents. Defaults use Tehran's day/month; filters remain Gregorian. No ledger amounts, Jalali monthly periods, rental cycles or payment settings were changed.
- Dashboard regression adds local New Year/month-boundary, offset-timestamp, explicit document-date and invalid timestamp coverage.

### Period-specific finance exports (R21/R23)

- Managers can export only the selected Gregorian month or year from the finance screen. Excel, print preview and direct PDF use the same period data: building and period, cash totals, budget by category and transaction detail (with Jalali day labels). Internal fund transfers are not income or expense. The legacy complete reporting entry remains unchanged in scope.
- Regressions exercise Excel byte contents, classification and sum reconciliation, monthly/yearly preview, exclusion of out-of-period records and the existing complete report. Direct PDF uses the existing PDF engine; handset visual acceptance remains open. No records, balances or payment settings are written by exports.

### Authorized invoice QR lookup (R22/C4)

- Reports now accepts the copied QR payload from an Apartano invoice for signed-in users. It refreshes the existing authorized workspace, matches a literal invoice ID only in the selected building and opens the already authorized print view. No QR code is sent to an endpoint; missing and inaccessible invoice IDs are indistinguishable. Guests and staff-only views do not offer lookup.
- The lookup accepts text copied from the phone’s existing QR scanner rather than asking for camera permission. End-to-end camera/device acceptance remains open.

### Release blockers (v1)
- [ ] Reconcile branch history, confirm authorized staging installation, back up plugin/database/private attachments, validate restore and migration; preserve live records (R01/R02/A1). Legacy sample records need not be imported.
- [ ] Complete live login/invitation/revocation and role isolation, including manager personal account switch, pending co-manager invitations, historical tenancy access rules, fine-grained staff access and separate owner/resident statements (R03–R06/A2–A4).
- [ ] Complete remaining financial edge cases: recurring charges/expenses, opening balances, prorated move-in/out, partial refunds, check reversals, manual bank matching, advance deduction permission, resident ledger visibility, paid booking cancellation, rental termination and role combinations. Validate integer totals and concurrent transactions (R10/R11/R17/R18/R30/R32).
- [ ] Deliver reliable opt-in SMS reminders with a real provider, queue, consent recheck, deduplication, delivery status and wallet reconciliation; implement Web Push and due-date scheduling. Free OTP remains separate (R20/D3).
- [ ] Finish independent downloadable Persian PDF, actual stamp/signature upload, authenticated QR lookup, filtered reports and private expense attachments (R21–R23/C4).
- [ ] Complete standalone common-space reservation, recurring maintenance, building/public news and event history, messaging lifecycle and pagination (R18/R19/D1/D2).
- [ ] Finish graphical Jalali date picker and consistent monthly periods, profile, mobile bottom navigation, guest parity, all control/detail/edit/retry/back paths (R13–R16/R26/R31).
- [ ] Complete central administration, audit trail and backup/restore controls (B2).
- [ ] Bound workspace and ledger reads, paginate, split JS, finish static analysis without blanket suppressions, test large histories and real WordPress database concurrency. Execute two-building/five-unit cross-role staging suite and device/browser matrix (R27–R29/R33).
- [ ] Implement native Android flows, signed APK/AAB, safe upgrade, PWA and iPhone acceptance. Publish only tested version; verify deployment and rollback (R25/R26/F1/F2).

### Implementation already present (acceptance still open)
Eight charge formulas and editable preview; unit Excel import; ownership/tenancy periods; fund/check ledger; adjustments/advance credit and full compensating entries; meter bills; budgets and settled sale/purchase; scoped rental and reservation; repairs/staff; chat/polls; in-app notices and SMS outbox preparation; XLSX and print; private WebP repair/payment evidence; green RTL dashboard. Guest now displays one sample building with five units and example receipt/check/budget/booking (`c1cefe2`, regression `ed30f7f`, full run pending). Guest writes are prohibited.

### Deferred by product decision
- Online unit charge collection and its checkout/payout lifecycle (R07–R09/R12/E1–E2 where charge-specific) belong to v2. Retain safe handling of existing transactions; manual receipts are v1.
- Paid membership and Bazaar Poolakey (R24/B1 paid portions) are not v1 requirements while the app is free. Keep entitlements disabled by default; do not activate billing without approval.
- Earlier excluded comparison items 22–24 and other explicitly deferred extras remain outside this release.

## Audit queue for 0.16.1

This queue sets the execution order. Sections A–F below retain the detailed acceptance criteria. Close related items together only when all their criteria pass. P0 blocks release. P1 covers incomplete workflows. P2 covers usability and scale. Source reviewed at [556afc2](https://github.com/kamandbeauty/Ideal/commit/556afc25c4c72f63a97379593221afa2c9c820b1). Production was last verified at 0.13.0.

### 01 · P0 · Workspace and migration

- [ ] R01. Fix the reproduced stdClass array access in ideal_member_workspace (ideal-core.php lines 75–78). Test empty history, first invoice, payment and settlement with PHP 8 and WordPress. Confirm manager reload succeeds and settlement details stay private.
  - Code fixed in `a76f5b4`. PHP 8 fixture loaded an invoice through the manager workspace and all 82 UI tests passed. WordPress staging and payment/settlement fixtures remain pending.
- [ ] R02. Map legacy React features and data to the active WordPress entry. Record gaps, migrate missing records with stable IDs, reconcile totals and verify no runtime Supabase dependency. Require A1 backup before any upgrade.

### 02 · P0 · Identity and permissions

  - Migration inventory: the active web bundle uses `src/wordpress-entry.ts` and checks for legacy backend references at build time. WordPress equivalents already cover workspace, invoices, receipts, basic repair completion, rules and polls. Legacy `Finance.tsx` and `FinancePlanning.tsx` cover financial workflows still tracked under R07–R12 and R30. `ResidentFacilities.tsx` and `BuildingActivities.tsx` cover workflows still tracked under R18–R20. Preserve legacy source and reconcile stable IDs, counts and balances in staging before migrating live data.
- [ ] R03. Support multiple managers per building, list grants and pending invitations, revoke independently and preserve at least one authorized manager. Run A2–A3.
  - Central panel grants and revokes additional managers per building. The workspace regression covers manager isolation and revocation without removing the primary manager. Pending invitations and end-to-end WordPress validation remain open.
- [ ] R04. Let a manager switch to their personal owner or resident account and pay only eligible personal invoices. Enforce scope on the server and reset context on building changes.
- [ ] R05. Bound occupant access by tenancy dates. Test move-in, move-out and retained balances without exposing previous occupants’ history. Provide separate owner and resident statements.
- [ ] R06. In expired memberships disable blocked actions before form entry and explain renewal. Confirm permitted reads, votes and personal payments still work.
  - Unit/floor add and edit, bulk import and unit access management are disabled before opening forms on a read-only manager workspace. Unit and floor details remain visible, and switching to an active building restores editing. Regression failed before the fix; all 94 UI tests pass after it. Other write actions and real-device acceptance still open.
  - Basic financial entry (individual/group charges, manual receipt and expense) is also disabled before form entry on a read-only manager workspace. Reports and eligible poll voting still work in the UI harness. Regression failed before the fix; 95 UI tests pass. No backend, pricing or payment changes.

### 03 · P0 · Financial integrity

- [ ] R07. Bind checkout return to the correct building, payer, purpose and order. Test building two, cancellation, failure, refresh and session expiry. Show the matching receipt, status, amount, invoice, date, time and reference.
- [ ] R08. Prevent overlapping checkout and manual collection from over-crediting an invoice. Test simultaneous requests, expired reservations, delayed and duplicate callbacks. Route excess funds to review.
- [ ] R09. Persist verified but unposted payments for reconciliation, including database failures. Provide audited retry, refund and resolution with exactly one ledger effect.
- [ ] R10. Add linked reversals and corrected receipts, discounts, late fees and installments. Preserve originals and reconcile partial payments separately by role.
- [ ] R11. Restore multiple funds, paired transfers and cheque lifecycle. Reconcile opening, running and closing balances with expenses, collections and outstanding settlements.
- [ ] R12. Complete E1–E2 with controlled provider tests for charge and SMS. Verify daily beneficiary reports and matched bank references. Keep building money separate from app revenue.

### 04 · P1 · Guest parity

- [ ] R13. Run the same manager forms, details, edits, unit setup, polls and navigation on temporary sample data. Simulate external actions locally. Verify zero writes, no real payments and reset on exit or refresh.

### 05 · P1 · Interface and navigation

- [ ] R14. Build the green RTL dashboard with personalized greeting, Persian date, balance cards, expense chart, role-specific shortcuts and recent activity including repairs and receipt attachments.
- [ ] R15. Group actions by purpose. Restore mobile bottom navigation, distinct profile and shortcuts, dedicated details and edit forms. Test internal and browser back, building switching and desktop layout.
- [ ] R16. Show inline errors, focus the first invalid field, preserve input on retry, show progress and prevent duplicate submissions. Distinguish same-number units by floor and block.
  - Unit form validates area, occupancy, parking and storage locally, focuses the first failing field and keeps entered values. Persian digits and zero occupants pass. Guest save behavior and backend checks unchanged. UI regression failed before the fix; all 96 tests pass.

### 06 · P1 · Property and community

- [ ] R17. Restore editable owner and tenant contacts, block, floor, area, occupancy, vacancy, storage and parking. Test single and bulk entry and exact equal, area, headcount, parking and mixed allocations.
- [ ] R18. Let residents create and follow their own repairs. Verify manager assignment, details, completion and recurring service history. Implement booking conflicts, cancellations, building billing and paired rentals per D2.
- [ ] R19. Separate public news, building news and rules. Restore scoped chat. Show each unit its own vote only, prevent repeat votes and release aggregate counts after approval.
- [ ] R20. Verify push, automated due reminders, consent, delivery logs and SMS wallet deductions. Keep free Bale OTP outside paid SMS accounting.

### 07 · P1 · Documents

- [ ] R21. Generate downloadable and shareable Persian PDFs independent of browser print. Verify formal and thermal layouts, identity, notes, stamp, signature, QR and actual print output.
- [ ] R22. Export filtered Excel and PDF reports for debts by role, payments, funds and settlements. Reconcile rows and totals against the ledger.
- [ ] R23. Upload payment slips and expense invoices, convert images to WebP, store privately on the host and verify authorized preview, retry and restore.

### 08 · P1 · Membership

- [ ] R24. Implement Bazaar Poolakey as the only online app membership channel. Map unit tiers to products, verify tokens server-side, prevent reuse and test renewal, restore, cancellation and expiry. Preserve legacy order reconciliation.

### 09 · P1 · Distribution

- [ ] R25. Replace the external browser launcher with native Android workflows. Test signed APK, AAB, upgrades, OTP and checkout return on device.
- [ ] R26. Test desktop, iPhone Safari and installed PWA across screen sizes, including offline recovery, uploads, navigation and printing.

### 10 · Performance and release gates

- [ ] R27 (P2). Replace full building scans and unbounded history loads with scoped queries and pagination. Bound snapshot growth, precompute invoice balances and benchmark large histories for accuracy and latency.
- [ ] R28 (P2). Split ideal.js into testable API, state, navigation and feature modules. Preserve the active entry and guest parity.
- [ ] R29 (P0). Expand the six current WordPress UI cases beyond mocked responses. Exercise real WordPress, PHP and database paths, two buildings of five units, role isolation, provider failures and restore. Record device evidence, release commit, installed version and rollback results before declaring readiness.

## Product decisions and feature inventory

The numbers below refer to the product comparison reviewed for this roadmap. Existing means present in the active WordPress source. It does not imply live verification. Extend existing routes and screens before adding any replacement.

| Items | Current coverage | Remaining work |
| --- | --- | --- |
| 1 | WordPress web and Android launcher | Verify desktop and iPhone PWA and complete native Android under R25–R26 |
| 2 | Unit setup, bulk entry and invitations | Complete editable owner and tenant records under R03 and R17 |
| 3–4 | Single manager and distinct member permissions | Multiple managers and the manager's personal account under R03–R04 |
| 5–6 | Generic buildings and manager permissions | Validate commercial and office use and add a scoped caretaker role under R03 and R17 |
| 7 | Unit data exists | Add persisted vacancy and its billing policy under R17 and R30 |
| 8–9 | Named expenses and cash receipts | Reuse both flows and complete allocations and reconciliation under R10–R11 and R30 |
| 10 | Manual bank receipt and reference | Add resident card-transfer evidence, pending review and manager approval under R09 and R23 |
| 11–12 | Gateway checkout and manual settlement records | Complete live verification, matching and bank reconciliation under R07–R12 |
| 13 | SMS balance is implemented for managers | Add a distinct resident advance balance under R32 |
| 14–15 | Manager ledger and expense registration | Complete protected fund withdrawals and optional resident visibility under R11 and R32 |
| 16 | No private messaging in the active panel | Implement manager-to-resident messaging under R19 |
| 17–19 | Building announcements, rules and polls | Extend for events, meetings, public news and private ballot access under R19 and R31 |
| 20 | No complete active notification workflow | Deliver event and payment notifications under R20 |
| 21 | Free tier and membership settings in source | Preserve free access below five units and the separate SMS wallet. Complete Bazaar-only paid membership under R24 |
| 22–24 | Excluded by product decision | External manager placement, a service marketplace and social or support links from the comparison stay outside product scope |

### Added acceptance criteria

- [ ] R30 (P1, with R17). Add eight building charge methods using the existing invoice pipeline. Support fixed per unit, area, occupants, occupants plus area, fixed plus occupants, fixed plus area, fixed plus occupants plus area, and occupants multiplied by area. Store the selected method, rates and vacancy policy per building in WordPress. Only authorized managers can edit them. Prefill later cycles and apply edits to future invoices while preserving issued invoices. Preview per-unit amounts and owner or resident allocation. Validate inputs and test each formula, empty units, building isolation, historic snapshot integrity and exact totals.
- [ ] R31 (P0 acceptance with R15–R16 and R29). Inventory all visible panel controls across roles. Every edit control opens its specific form with the saved values, validates and persists through an authorized API and shows the updated result after reload. Connect actions and details to their own working flows. Show disabled actions only with a reason where useful, and remove placeholders and dead links. Verify access denial, errors and retry on mobile and desktop. Guest exercises the same flows with temporary data per R13. Extend current pages, routes and data instead of creating duplicates.
- [ ] R32 (P1, with R11 and R12). Add a resident advance balance with explicit permission for deductions, linked ledger entries and auditable reversals. Keep SMS credit separate. Add manager-controlled, building-scoped resident visibility for the fund ledger. Protect personal payment evidence, references and private account information. Verify cross-building isolation and visibility defaults.
- [ ] R33 (P0 acceptance with R29). Continue static analysis fixes by priority. Record the original counts of 8,353 PHPCS errors, 557 WPCS warnings and 22 PHPStan findings. Re-run both tools and regression tests after each batch. Require zero reported errors and warnings without broad suppressions. Keep the existing audit queue open until its acceptance checks pass.

### Standalone layout · 2026-12-16 Tehran

- Prominent app logo, clearer mobile login and signup hierarchy, visible guest access, and an expandable mobile feature menu above fixed shortcuts. Site theme and permissions unchanged.

### Guest demo fixtures · 2026-12-16 Tehran

- Two isolated synthetic buildings: Aftab with 12 residential floors and two units per floor above separate lobby/guard ground level, and Bahar with five units. Five previous months plus current demo charges, receipts, and elevator maintenance, repairs and guard payroll appear in reports. Guest mode still performs no workspace writes.

### Persian calendar requirement · 2026-12-16 Tehran

- User-facing dates must be Persian (Solar Hijri), including forms, dashboard, reports and exports. Keep ISO dates internally without migrating existing records. Meter histories, check due dates, installment rows, tenancy periods, rent and reservation dates, and purchase/sale dates now show Persian dates. Date inputs already use the native app's Persian calendar.
- The in-app Persian date picker opens from the date field or its button. It supports manual entry, direct month/year selection, today, and Escape; dates are sent to the existing API as ISO.
- PDF, Excel and legacy recurring history now show exact Persian start and end dates without changing the saved period, calculations or coverage.
- Finance now defaults to actual Persian month/year intervals in the UI, PDF and Excel. Interval comparisons use Tehran dates. Legacy Gregorian periods and budgets remain available in the previous-period mode and are not treated as zero budgets in Solar Hijri reports.
- The dashboard groups the six latest months by the Solar Hijri calendar and uses the same cash-flow rules as finance reports.
- Budgets may now be saved against a Persian month. Revisions and annual totals remain separate from legacy Gregorian budgets; an unset budget is distinct from an explicit zero.
- Server-side Persian month boundaries and recurring due-date calculation now have isolated tests including all 3,348 supported month boundaries against the browser calendar. New rules created in the app now store their Solar Hijri calendar and require the exact matching period on manager confirmation. Existing rules retain their original cycle and history.
- Disposable WordPress/SQLite REST acceptance passed for Solar Hijri and legacy recurring expenses: saving is not issuance, explicit Solar Hijri confirmation is required, stale confirmation is rejected, and a second request ID cannot issue the same period twice. The workspace links exactly one expense to the recorded period and due date. No production deployment.
- Rental cycle guards now compare inclusive ISO month ends by role rather than comparing period strings. Legacy Gregorian amounts and keys are unchanged, and the next step can use the same guard for Persian periods. Unit regression cases cover both calendars at the Nowruz boundary; new Persian issuance is not enabled yet.
- WordPress can now preview the exact Solar Hijri rental period and prorate balanced debits and credits. Preview returns dates plus a read-only marker; issuing with that preview is rejected. Legacy billing stays unchanged.
- A Persian month/year selector now opens a clearly read-only rental preview in the app. It sends a Solar Hijri period key, presents the exact boundary, and exposes no issue action; the guest preview runs locally.
- Managers can request a read-only transition quote for the first unbilled Persian month. The response exposes effective dates and both day counts; issuance and normal previews remain unchanged.
- The manager UI now has a separate transition preview showing previously closed day, effective dates, and the number of unbilled days out of the full month. Guest data and issuing charges are unchanged.
- Guest demo ledger and budget samples use six Persian months. Finance in the demo exposes only Persian month and year controls; existing manager records and historical accounting mode are unchanged.
- Guest bulk-charge form offers only the Persian month rental preview; amounts are calculated locally and never issued. The manager’s legacy billing remains intact.
- Occupant changes compare the closed rental cycle end with the agreement end as civil dates, not mixed calendar keys. Pending rentals and unsettled credit still block replacement.
- Closed rental cycles validate explicit effective dates, including a clipped Solar Hijri transition interval. Historical cycles without a snapshot keep their original month boundaries. No new issuance is enabled.
- A unit with a previously approved rental cannot change occupants while same-role rental closing dates are inconsistent, even when another close appears to settle the rental. Historic valid dates and other roles are unaffected.
- The testable transition planner starts on the day following the latest closed Gregorian cycle for each account role, ends on the last day of that Persian month, and keeps the full Persian month as the proration denominator. It does not update history or enable issuance.
- Persian preview tokens now bind the exact effective dates even if no money moves; historical Gregorian token format remains unchanged. The Persian quote still cannot issue charges.
- Disposable WordPress REST checks cover stable quote tokens, role and period separation, and rejection of a Persian quote token on Gregorian issuance without changing the ledger.
- Calendar years are displayed without digit grouping. Keyboard focus stays inside the picker when navigating into the first or last supported month.
- Historical reports can be selected by a day entered or picked in Solar Hijri. The matching original Gregorian month still determines the precise report and budget boundaries.
- Historical budget revisions use a Persian date picker and show the exact historical range before saving. Existing budget keys and values are not migrated.
- Historical rental cycles in the charge form can be selected by a Persian date and show the exact range. The existing Gregorian billing keys and read-only Persian previews are unchanged.
- Next priority: design a separate explicit confirmation path and test atomic issuance. Keep existing issued records and legacy boundaries intact; label historical intervals by their exact Persian start/end rather than relabeling Gregorian months as Persian months. Test Farvardin/year rollover, leap Esfand, Tehran midnight, export totals, and duplicate prevention before changing billing period calculation.

### Local QA checkpoint · 2026-12-15 Tehran
- R06: expired managers can read meter values, reading history and issued bills, but cannot open meter creation, reading, replacement or billing forms. An active membership restores these controls. No production or backend changes.
- R06: expired managers can read monthly plans, due dates and prior runs. Creating, running and stopping a plan are disabled with the renewal explanation, and active buildings retain all three controls. No scheduling, payment or production changes.

- R06: expired managers still see fund balances, reconciliations and check history. Fund creation, transfers, reconciliation, check entry, clearing and returns are visibly disabled before form entry or confirmation; switching to an active building restores the existing controls. The server and payment paths are unchanged.

- R16: the manual receipt form now shows the selected invoice’s exact remaining amount next to an over-limit entry. Switching invoices clears the old limit error without discarding the amount; the existing final checks and online-payment settings are unchanged.

- R16: invoice, expense and recorded receipt forms now show invalid amount feedback beside the field before sending. Persian/Arabic digits and consistent thousands separators remain accepted; scientific notation, fractions, and broken groupings are rejected without clearing the form. Server limits, ledger retry behavior, and guest no-write remain unchanged. No production deployment.

- R15: the standalone WordPress app has narrow-screen bottom shortcuts for home, invoices, the notice board and repairs. Staff-only accounts see their work shortcut instead. The full grouped menu remains available; date, signup and payment flows are unchanged. DOM tests cover guest navigation (zero API calls), focus and staff scope. Physical-device layout, browser Back and profile are still open. No production deployment.

- Exact candidate `c71c0e2`: 84 UI tests, nine meaningful standalone JavaScript suites (including authenticated invoice QR lookup), PWA build and ZIP integrity checks passed. QR lookup uses a pasted code from an external scanner, not an in-app camera.
- Disposable WordPress/SQLite: seeded two managers and two buildings with five persisted units each through REST on 0.16.2, verified anonymous and cross-building isolation, upgraded from 0.16.2 to the exact 0.16.3 ZIP and checked the active version. Compared populated Apartano data before/after and after a separate SQLite restore with 0.16.2; hashes matched. The fixture did not seed finances or attachments. This does not certify a production backup, MySQL compatibility, real delivery of a login code or device acceptance. No production change.

- Invoice QR is also reachable directly from the invoice list. The app-level UI regression covers input validation, another building's invoice, network retry, successful print view and zero writes. All 85 UI tests passed locally.

- Extended the real local WordPress REST smoke test on `aef4b9b`: each of two buildings has five units; an owner and resident sharing a unit see only their own role invoices, neither sees the other building, only the resident sees their partial receipt, members cannot post ledger payments and revocation removes all visibility. Test uses synthetic app sessions on localhost and does not test actual OTP. No production change. A mobile browser run and visual PDF acceptance remain open.

## Verified baseline

- [x] Active production plugin confirmed at 0.13.0 on 2026-12-12.
- [x] Source 0.9.0 committed at [3ffaece](https://github.com/kamandbeauty/Ideal/commit/3ffaecef0bf76ac4226da5e54e2fc34a3dfa11d8). Web build and 82 UI tests passed at that revision. Six cases in [the current UI suite](tests/wordpress.test.ts) exercise guest flows, member controls, setup and OTP forms using simulated responses.
- [x] [Web entry](index.html) points to the WordPress client. [Current server](wordpress/ideal-core/ideal-core.php), [accounts](wordpress/ideal-core/accounts.php) and [UI](wordpress/ideal-core/ideal.js) implement basic setup, role-specific invoices, partial receipts, expenses, repair completion, browser printing and manual settlement records. Verify these paths below before extending them.

## 1. Release and access

Release checkpoint (2026-12-12 Tehran) — 0.13.0 deployed and confirmed active on javiiid.ir. The membership report opens in wp-admin and the database still reports two buildings, ten units and zero events. A private pre-upgrade export exists. Full-site backup, isolated restore, live OTP and cross-role checks remain open.

- [ ] A1. Back up the current plugin and data. Run PHP checks and a staging upgrade from the installed version to the tested release candidate. Restore a backup in isolation and compare both buildings, five units each, contacts, financial totals and attachment references. Resolve any migration gaps. Deploy and verify the active version, admin menu and public app.
- [ ] A2. Configure Safir privately. Test real manager signup, existing login, logout and expired sessions. Verify six-digit codes, five-minute expiry, resend delay, replay rejection and blocking both endpoints after five failures until Tehran midnight. Check enforcement across devices and cache resets. Limit registration abuse. Record delivery results without secrets.
- [ ] A3. Exercise two managers, an owner and a tenant across both buildings through the UI and direct API. Check allowed reads and writes plus denied cross-building, cross-unit and cross-role access. Test pending, expired, revoked and reused invitations, changing occupants and manager reassignment. Verify a new occupant cannot read a predecessor’s history. Keep central privileges exclusive to the site operator.
- [ ] A4. Complete profile editing, multi-manager assignments, floor and unit editing, contact history, vacancy, residents, area, parking, storage and default charges. Preserve stable IDs. Support single, bulk and validated Excel import with duplicate checks and rollback. Check scoped accountant, guard and maintenance permissions.

## 2. Subscription and central administration

0.10.0 source progress — editable per-unit bands, membership quotes, separate manual SMS credits and debits, optional provider estimate, free Bale login. PHP boundary tests in tests/plans.php. Pending deployment, live provider verification, three rates, billing period, payment and automatic reconciliation.

0.11.0 source progress — manual membership activation and renewal, recorded terms and status in the building manager app. Online purchase and enforced expiry remain open.

0.12.0 source progress — optional server-side read-only policy for paid buildings without active membership. Free and unpriced tiers are exempt. Default off. Live verification and online purchase remain open.

0.16.1 decision — online membership purchases and renewals are Bazaar Poolakey only. New Aqaye Pardakht membership checkout is blocked. Native Poolakey checkout, configured products and server-side token verification remain open. Aqaye Pardakht remains for building charges and SMS top-ups.

- [ ] B1. Confirm pricing, periods, trial, expiry behavior and provider. Add configurable plans, purchase, renewal and receipts. Enforce entitlement on the server including direct building creation. Test expired, cancelled and duplicate orders. Keep resident access consistent with the agreed policy.
0.13.0 source progress — central membership counts, expiration by building and date-filtered totals from manual membership records. Gateway reconciliation, account listings, backup and live verification remain open.

- [ ] B2. Central dashboard lists users, assignments, active buildings, subscriptions and service revenue. Verify totals against confirmed orders. Provide authorized backup, restore and action history. Keep app users out of the WordPress dashboard.

## 3. Accounting and documents

- [ ] C1. Reconcile opening debt and credit separately for owners and tenants. Add charge previews, selected units, fixed/equal, area, headcount, parking, storage, floor and mixed formulas. Preserve integer toman totals. Add meter readings, replacements, common bills, recurring charges and expenses with retry-safe monthly execution.
- [ ] C2. Support payment claims with private WebP receipts, approval or rejection, corrections, reversals, installments, capped late fees, discounts and debtor lists. Verify balances, duplicate prevention, timestamps, document numbers and references after each action.
- [ ] C3. Reconcile multiple funds, transfers, checks and reversals. Restore purchase/sale documents, vouchers, budgets, monthly comparisons and annual reports. Test opening plus inflows minus outflows against closing totals.
- [ ] C4. Produce downloadable Persian PDF and Excel reports, full-size and thermal print layouts with configurable contact details, notes, stamp, signature and QR. Verify actual files and print on phones and desktop.

## 4. Building services and interface

0.14.0 source progress — building-scoped announcements and rules, central role directory, and transactional bulk unit entry from Excel clipboard. PHP and UI checks locally verified. Deployment and end-to-end live checks remain open.

0.15.0 source progress — one vote per assigned unit, confidential ballots in app responses, and aggregate results after manager publication. Live deployment and end-to-end testing remain open.

- [ ] D1. Restore general news, building news, rules, chat and anonymous polls. One vote per unit, only its own choice visible, totals released after manager approval. Verify API privacy.
- [ ] D2. Enable resident repair requests, details, status and recurring services. Add shared-space reservations with conflict checks and cancellation. Bill paid bookings to the building. For approved parking and storage rentals, post matched prorated debit and credit once, without a cash movement.
- [ ] D3. Restore announcements, push, due reminders and opt-in balance messages. Verify delivery scope and deduplication. Home shows name, Persian date, role-appropriate activity and protected attachments.
- [ ] D4. Verify green RTL layouts, profile, navigation, detail views, editing, validation and error recovery. Guest uses the same manager workflows with disposable data and zero server writes. Test refresh, exit and building switching.

## 5. Online collections — provider verification pending

Historical 0.16.0 scope (membership superseded by R24) — Aqaye Pardakht checkout and verified posting for memberships, SMS top-ups and unit charge invoices. Configure server-only IDEAL_AQAYEPARDAKHT_PIN, IDEAL_AQAYEPARDAKHT_CHARGE_PIN and IDEAL_MEMBERSHIP_DAYS. Live verification, reconciliation of exceptions and automatic IBAN payouts remain open.

- [ ] E1. Confirm gateway and beneficiary onboarding. Verify amount, payer, invoice and gateway callback server-side. Reconcile duplicate callbacks, failures, refunds and receipts. Separate service subscription revenue from building funds.
- [ ] E2. Extend manual IBAN reporting to daily beneficiary and building breakdowns, date filters, pending and paid totals, bank references and reconciliation. Preserve historical destinations. Enable automatic payouts only with provider support and verified beneficiaries.

## 6. Distribution

- [ ] F1. Verify desktop, iPhone Safari and installed PWA on actual devices, including session expiry, offline recovery, uploads and printing. Confirm no legacy backend traffic.
- [ ] F2. Replace the [Android browser launcher](android-native/app/src/main/AndroidManifest.xml) with native workflows. Verify signed APK and AAB, upgrade and device behavior. Keep signing keys private.

## Deferred from the earlier plan

Reserve and petty cash, clearance certificates, scheduled report delivery, minutes, insurance, contracts, moving workflows, visitors, parcels, public microsites, complaints, emergency contacts, calendar, cleaning, lost property and service directory. Retain the earlier specifications in Git history. Bazaar membership is tracked under R24.

### 0.16.4 candidate: unit labels on issued invoices

New invoices keep the unit number, block and floor label captured at issuance. The print and PDF views use those labels even when a manager later renumbers the unit or renames the floor. Before this release, invoices do not contain a historical unit label; their print view continues to use the current label. No personal data is copied into the new field. This change addresses the document-snapshot portion of R30, not the entire release checklist.

### 0.16.5 candidate: recover an interrupted financial save

If an invoice, manual receipt or expense save loses its response, the app reads the authorized workspace for that same building and matches the request ID and document fields before saying that it saved. It does not send an automatic second write. A manual retry from the same form retains its ID. If the read is also unavailable, the form stays open and explicitly says the result is unknown. This does not add cross-device or cross-reload reconciliation, and does not change gateway or bulk issuance behavior.

### 0.16.6 candidate: privacy request and keyboard access

- App users can request a privacy review from their own signed-in account; the WordPress administrator can review one pending request per account. Guest writes are not permitted and nothing is erased automatically.
- Login and account views link to the public WordPress privacy policy when configured. Signup and OTP reset restore focus to the phone field; input borders and keyboard focus are more visible.
- See [the trust checklist](docs/trust/release-checklist.md) for conditional items and the separate readiness gates for provider checks, data retention and paid membership.

### انتشار رابط زمردی وردپرس (۰٫۱۶٫۱۱)
- چیدمان زمردی، نمودار ماهانهٔ تعاملی، منوی جمع‌شونده دسکتاپ، میانبرهای موبایل، تقویم ساختمان و کارت‌های اطلاعات روی مسیر اصلی وردپرس ادغام شد.
- محاسبات ثبت‌شده، انتخاب ساختمان، تنظیم جداگانهٔ فرمول شارژ، دوره‌های شمسی و بازه‌های قبلی، کنترل دسترسی و حالت مهمان بدون ذخیره حفظ شدند. نصب جایگزین نباید تنظیمات یا اسناد موجود را تغییر دهد.

### پوشش دریافت بدون صورتحساب
- دریافت بانکی، نقدی و کارت‌خوان به صندوق و اعتبار همان واحد ثبت می‌شود؛ تسویهٔ خودکار صورتحساب انجام نمی‌شود. آزمون قطع اتصال برای کارت‌خوان، تشخیص تفاوت واحد/روش/پیوست و تکرار دستی با همان شناسه را پوشش می‌دهد.

### دسترسی به ثبت دریافت از گردش صندوق (۰٫۱۶٫۱۳)
- مدیر از خود گردش صندوق فرم دریافت بدون صورتحساب را باز می‌کند. روش دریافت در عنوان سند مشخص است و پیش‌پرداخت‌های قدیمی برچسب قبلی را حفظ می‌کنند. در گردش خالی پیام راهنما نمایش داده می‌شود. هیچ مسیر مالی یا دسترسی جدیدی به API اضافه نشده است؛ فقط سورس، بدون انتشار.

### فیلتر دریافت از واحد در گردش صندوق (۰٫۱۶٫۱۴)
- گردش صندوق می‌تواند همهٔ تراکنش‌ها، همهٔ دریافت‌های جدید از واحد، یا یک روش دریافت (بانکی، نقدی، کارت‌خوان) را نشان دهد. فیلتر فقط روی نمایش اثر دارد و مانده، گزارش، اسناد قبلی و سطح دسترسی را تغییر نمی‌دهد.

### وضعیت دریافت برگشت‌خورده در گردش صندوق (۰٫۱۶٫۱۵)
- دریافت از واحد پس از ثبت سند معکوس، در همان ردیف با وضعیت «برگشت‌خورده» مشخص می‌شود؛ حتی وقتی فیلتر روش دریافت فعال است. سند اصلی و معکوس در نمای همهٔ تراکنش‌ها باقی می‌مانند و هیچ مبلغی تغییر نمی‌کند.

### گزارش دریافت بدون فاکتور (۰٫۱۶٫۱۶)
- در گزارش کلی مدیر، بخش جداگانهٔ دریافت بدون فاکتور در اکسل و گزارش چاپی اضافه شد: تاریخ شمسی، صندوق، روش، رهگیری و وضعیت برگشت. مبالغ در اکسل عددی و کد رهگیری متن است؛ خود تصویر و گزارش ویژهٔ مدیر به ساکن صادر نمی‌شود. گزارش‌های قبلی و مانده‌ها تغییر نکردند.

- آزمون تعویض ساختمان: خروجی اکسل و پیش‌نمایش چاپ پس از تعویض فقط اطلاعات همان ساختمان را دارند؛ اگر مدیر ساختمان اول در ساختمان دوم فقط ساکن باشد، بخش تفصیلی مدیر و کدهای رهگیری در خروجی او ظاهر نمی‌شوند.

### پیش‌نیاز کارت حساب واحد: تطبیق مانده با گزارش
- آزمون ترکیبی، تخفیف، دریافت مستقیم صورتحساب، برگشت دریافت و مصرف بخشی از پیش‌پرداخت را با هم بررسی می‌کند. ماندهٔ گزارش و ستون‌های عددی اکسل باید یکسان باشند؛ اعتبار مصرف‌نشده ماندهٔ صورتحساب را کاهش نمی‌دهد.
- این آزمون، کارت حساب را به رابط اضافه نمی‌کند. انتخاب واحد، تفکیک مالک/ساکن و دوره، گردش قابل چاپ و بررسی دسترسی پس از تعویض ساختمان، معیارهای پذیرش مرحلهٔ بعد هستند.

### سبک‌تر شدن گزارش کلی (۰٫۱۶٫۱۷)
- نام واحد و نام صندوق در اکسل و گزارش چاپی از فهرست همان ساختمان خوانده می‌شوند؛ برای نام هر صندوق دوباره کل گردش مالی مرور نمی‌شود. آزمون صندوق ثبت‌شده، صندوق اصلی و صندوق قدیمیِ نامشخص در گزارش تأیید شد. مبلغ، نقش و محدودهٔ ساختمان بدون تغییر.

### فیلتر صندوق در گردش مالی (۰٫۱۶٫۱۸)
- مدیر می‌تواند گردش را به یک صندوق محدود کند و هم‌زمان روش دریافت را فیلتر کند. انتقال در هر دو صندوق مرتبط دیده می‌شود؛ ماندهٔ کلی، گزارش‌ها و اسناد تغییری نمی‌کنند.

### ماندهٔ صندوق انتخابی (۰٫۱۶٫۱۹)
- هنگام انتخاب یک صندوق، ماندهٔ همان صندوق در کنار ماندهٔ کلی نمایش داده می‌شود. مانده با فیلتر نوع دریافت تغییر نمی‌کند، چون بر اساس همهٔ تراکنش‌های صندوق است. انتقال و برگشت در تست مانده پوشش داده شدند.

### اکسل گردش صندوق مطابق فیلتر (۰٫۱۶٫۲۰)
- خروجی جداگانهٔ گردش، همان صندوق و نوع دریافت انتخاب‌شده را اعمال می‌کند. نام ساختمان و محدودهٔ خروجی در برگهٔ اول است؛ مبلغ‌ها عددی‌اند و تصویر یا رهگیری در این خروجی وارد نمی‌شود. انتقال داخلی یک‌بار ثبت می‌شود. گزارش کامل قبلی، مانده و اسناد تغییری ندارند.

### پیدا کردن دریافت با شمارهٔ واحد و ماه شمسی (۰٫۱۶٫۲۱)
- در گردش صندوق مدیر، فیلترهای واحد و ماه شمسی با صندوق و روش دریافت ترکیب می‌شوند؛ واحد و ماه فقط برای دریافت بدون فاکتور هستند. مبنای ماه ساعت تهران است و فیلترها بعد از تعویض ساختمان بازنشانی می‌شوند.
- اکسل گردش همان ردیف‌های نمایش‌داده‌شده و محدودهٔ انتخابی را می‌آورد، بدون افزودن رهگیری یا پیوست. ماندهٔ صندوق و گزارش تفصیلی مدیر تغییری ندارند. این قابلیت کارت حساب کامل واحد یا فیلتر دلخواه روز تا روز نیست.

### ستون واحد دریافت در اکسل گردش صندوق (۰٫۱۶٫۲۲)
- دریافت بدون فاکتور، شمارهٔ واحد و در صورت وجود بلوک و طبقه را از ساختمان جاری در ستون مستقل نشان می‌دهد. صفرِ ابتدای شماره حفظ می‌شود. برای انتقال و سایر اسناد ستون خالی است؛ مبلغ‌ها عددی و رهگیری و پیوست همچنان خارج از این خروجی‌اند.

### میانبر دریافت‌ها از کارت واحد (۰٫۱۶٫۲۳)
- مدیر از «واحدهای ساختمان» می‌تواند دریافت‌های بدون فاکتور همان واحد را با یک دکمه در گردش صندوق باز کند. فیلتر از قبل اعمال می‌شود؛ باز کردن گردش از منوی اصلی یا تعویض ساختمان آن را نگه نمی‌دارد. دکمه برای واحد بدون دریافت نشان داده نمی‌شود؛ نوشتن سند یا کارت حساب کامل نیست.

### نسخهٔ اولیهٔ کارت حساب واحد (۰٫۱۶٫۲۴)
- مدیر واحد را از همین ساختمان انتخاب می‌کند و صورتحساب‌ها را در دو بخش مالک و ساکن می‌بیند. مبلغ اولیه و اصلاح‌شده، دریافت معتبر، اعتبار مصرف‌شده و مانده از محاسبات موجود خوانده می‌شوند. دورهٔ هر سند نمایش داده می‌شود و اعتبار مصرف‌نشده مانده را کم نمی‌کند.
- این نمای اولیه فقط خواندنی است. گردش ریز دریافت و پرداخت، تفکیک یا فیلتر دورهٔ دلخواه، چاپ و خروجی اختصاصی کارت حساب هنوز به آن اضافه نشده‌اند.

### سوابق پیش‌پرداخت در کارت حساب (۰٫۱۶٫۲۵)
- غیر از صورتحساب، دریافت پیش‌پرداخت، مصرف و سند برگشت هر واحد به تفکیک مالک و ساکن دیده می‌شود. ثبت اولیهٔ برگشت‌خورده علامت دارد؛ تاریخ شمسی و دورهٔ سکونت یا مالکیت حفظ می‌شوند. ماندهٔ صورتحساب، ثبت سند و مجوزها دست نخورده‌اند.
- گردش کامل دریافت و پرداخت، فیلتر دورهٔ دلخواه و چاپ یا اکسل اختصاصی کارت حساب هنوز باز هستند.

### ریز دریافت صورتحساب در کارت حساب (۰٫۱۶٫۲۶)
- دریافت‌های هر صورتحساب با مبلغ، روش ثبت‌شده، صندوق، شمارهٔ سند و تاریخ شمسی دیده می‌شوند. سند برگشت جدا و دریافت اولیه به‌صورت برگشت‌خورده نمایش داده می‌شود. از مانده فقط دریافت معتبر کم می‌شود؛ پیش‌پرداخت همچنان بخش جداگانه است.
- کارت هنوز فیلتر دورهٔ دلخواه، چاپ/اکسل اختصاصی و پرداخت به اهالی را پوشش نمی‌دهد.

### فیلتر دورهٔ مالکیت یا سکونت در کارت حساب (۰٫۱۶٫۲۷)
- مدیر می‌تواند صورتحساب‌ها و سوابق پیش‌پرداخت را به دورهٔ ثبت‌شدهٔ همان واحد محدود کند؛ اسناد بدون دورهٔ قابل شناسایی جدا قابل مشاهده‌اند. ریز دریافت و برگشت همراه صورتحساب اصلی می‌ماند و مانده دوباره به‌عنوان ماندهٔ تاریخی محاسبه نمی‌شود. تعویض واحد فیلتر را پاک می‌کند.
- بازهٔ تاریخ دلخواه، چاپ/اکسل و ثبت پرداخت به اهالی در این مرحله اضافه نشده‌اند.

### همگرایی مرحلهٔ ۰۳: بازخوانی اعلان و پیام (۰٫۱۶٫۲۸)
- رفتار بازخوانی از تغییرات مرحلهٔ ۰۳ شاخهٔ طراحی به این شاخه منتقل شد: کاهش مجوز مدیر، لغو دسترسی ساختمان و انقضای نشست، رابط قبلی را کنار می‌گذارند؛ در صورت لغو، ساختمان دیگر خودکار باز نمی‌شود.
- آزمون فقط خواندنی، بازخوانی، انتخاب صریح ساختمان و ورود مهمان را با دادهٔ نمونه پوشش می‌دهد. ثبت مالی، رفتار سرور و ادغام کامل شاخه‌ها خارج از این تغییرند.

### همگرایی مرحلهٔ ۰۳: بازخوانی پس از ثبت موفق (۰٫۱۶٫۲۹)
- اگر ثبت تأیید شود ولی هنگام بازخوانی، مجوز ساختمان لغو شده باشد، ساختمان دیگری خودکار باز نمی‌شود. در صورت تغییر نقش، داشبورد مطابق نقش تازه باز می‌شود؛ با انقضای نشست، رابط قبلی پاک می‌شود و کاربر پیام «ثبت شد» و درخواست ورود دوباره می‌بیند.
- بازخوانی اعلان و پیام از همان بررسی‌ها استفاده می‌کند. آزمون دریافت صندوق فقط با دادهٔ نمونه اجرا می‌شود و شمار درخواست‌ها را بررسی می‌کند. منطق صدور سند، رسیدگی به پاسخ نامشخص، ثبت مجدد، مجوز سمت سرور و ادغام کامل شاخه‌ها خارج از این تغییرند.

### همگرایی مرحلهٔ ۰۳: باز کردن اپ با نشست منقضی (۰٫۱۶٫۳۰)
- اگر بازکردن اپ با پاسخ عدم دسترسی روبه‌رو شود، کاربر به فرم ورود برمی‌گردد؛ حتی اگر سرور به‌جای JSON صفحهٔ خطای HTML بدهد. قطع شبکه مسیر تلاش مجدد را نگه می‌دارد و ورود مهمان درخواست تازه‌ای نمی‌فرستد.
- آزمون‌ رابط با پاسخ‌های نمونه اجرا می‌شود؛ هیچ کد تأیید یا درخواست واقعی ارسال نمی‌شود. این تغییر، منطق پاسخ ثبت مالی و مجوز سمت سرور را عوض نمی‌کند.

### همگرایی مرحلهٔ ۰۳: تغییر نقش کارکنان (۰٫۱۶٫۳۱)
- بازخوانی، تغییر دسترسی را فقط با پرچم مدیر نمی‌سنجد؛ تغییر نقش کارکنان یا رفتن از نمای ساکن به نمای اختصاصی کارکنان هم داشبورد را بازنشانی می‌کند. ترتیب نقش‌های یکسان اثری ندارد.
- آزمون رابط، تغییر از دسترسی ساکن به نگهبان و حذف نمای اعلان‌های قبلی را با دادهٔ نمونه و بدون ثبت درخواست آزمود. مجوز سمت سرور و نسخهٔ زنده تغییری نکردند.

### همگرایی مرحلهٔ ۰۳: تغییر دسترسی به واحد (۰٫۱۶٫۳۲)
- بازخوانی برای مالک و ساکن، تغییر واحدهای مجاز یا نقش مالک/ساکن در همان ساختمان را تشخیص می‌دهد و نمای کاربری را به داشبورد برمی‌گرداند. تغییر ترتیب نمایش واحدها یا نقش‌ها اثری ندارد؛ افزودن واحد برای مدیر نیز به‌عنوان تغییر نقش حساب نمی‌شود.
- آزمون فقط خواندنی با واحدها و نقش‌های نمونه اجرا شد. مجوز سمت سرور و نسخهٔ زنده تغییری نکردند.

### جست‌وجوی واحد در کارت حساب (۰٫۱۶٫۳۳)
- شمارهٔ واحد با رقم فارسی، عربی یا لاتین، و بلوک یا طبقه در فهرست همان ساختمان قابل جست‌وجو هستند. جست‌وجو کارت باز را عوض نمی‌کند و انتخاب فقط با فهرست واحدها انجام می‌شود.
- آزمون رابط، صفر اول شماره، جست‌وجوی چندواژه‌ای و حالت بدون نتیجه را با دادهٔ نمونه پوشش می‌دهد. تاریخ دلخواه و خروجی اختصاصی همچنان نیازمند انتقال‌اند.

### بازهٔ تاریخ شمسی در کارت حساب (۰٫۱۶٫۳۴)
- ابتدا/انتهای بازه اختیاری و شامل همان روز به وقت تهران است. بازه با دورهٔ مالکیت یا سکونت ترکیب و هنگام تعویض واحد پاک می‌شود. صورتحساب‌های داخل بازه، ریز دریافت‌های خود را حتی خارج از بازه حفظ می‌کنند؛ ماندهٔ نشان‌داده‌شده جاری است، نه مانده در پایان بازه.
- آزمون تغییر روز در نیمه‌شب تهران، بازهٔ معکوس، تعویض واحد و ماندهٔ صورتحساب با دادهٔ نمونه اجرا شد. خروجی اختصاصی کارت حساب هنوز منتقل نشده است.

### اکسل اختصاصی کارت حساب (۰٫۱۶٫۳۵)
- اکسل هر واحد، فیلتر دوره و بازهٔ شمسی اعمال‌شده را از همان منبع کارت حساب می‌گیرد؛ برگه‌های محدوده، صورتحساب‌ها، ریز دریافت و پیش‌پرداخت جدا هستند. مبالغ عددی‌اند؛ شمارهٔ رهگیری و تصاویر در این خروجی وارد نمی‌شوند.
- آزمون، محدودهٔ خروجی، ریز دریافت خارج از بازه و ماندهٔ جاری را با دادهٔ نمونه تطبیق می‌دهد. PDF و چاپ اختصاصی هنوز باقی‌اند.

### پیش‌نمایش چاپ کارت حساب (۰٫۱۶٫۳۶)
- طرح چاپ از همان داده‌های اکسل و با همان واحد، دوره و بازهٔ شمسی ساخته می‌شود. کاربر قبل از چاپ یا ذخیرهٔ PDF از پنجرهٔ مرورگر، پیش‌نمایش را می‌بیند و با بازگشت فیلترها حفظ می‌شوند.
- آزمون رابط، تطبیق اسناد و مانده، شروع چاپ فقط با دکمه، و بازگشت به بازهٔ قبلی را پوشش داد. دانلود مستقیم PDF کارت حساب و آزمون چاپ روی دستگاه واقعی همچنان باقی‌اند.

### دانلود مستقیم PDF کارت حساب (۰٫۱۶٫۳۷)
- پیش‌نمایش کارت حساب دکمهٔ دانلود PDF مستقل از پنجرهٔ چاپ دارد. PDF از همان داده‌های محدود به واحد، دوره و تاریخ اکسل ساخته می‌شود؛ بدون شمارهٔ رهگیری و عکس. اگر کاربر هنگام ساخت فایل پیش‌نمایش را ترک کند، دانلود لغو می‌شود.
- آزمون رابط، محتوای محدوده‌دار، نوع PDF و لغو پس از خروج از پیش‌نمایش را پوشش داد. کیفیت رندر فارسی و چاپ روی دستگاه واقعی همچنان نیاز به بررسی دارد. سایت زنده تغییر نکرد.

### آزمون مسیر ثبت واریزی تا کارت حساب (۰٫۱۶٫۳۷)
- سناریوی رابط با پاسخ شبیه‌سازی‌شدهٔ وردپرس: مدیر واریزی بانکی را برای یک واحد و صندوق مشخص، بدون صورتحساب، کد رهگیری یا عکس ثبت می‌کند. تنها یک درخواست ثبت ارسال می‌شود. مبلغ در گردش صندوق و سابقه و اکسل همان واحد دیده می‌شود؛ در واحد دیگر ظاهر نمی‌شود و ماندهٔ صورتحساب را خودکار کم نمی‌کند.
- این آزمون اتصال فرم به نماها را پوشش می‌دهد، نه ذخیره‌سازی روی وردپرس واقعی. کد نسخه و سایت زنده تغییر نکردند.

### آزمون مرورگر برای دانلود فارسی کارت حساب (۰٫۱۶٫۳۷)
- فایل A4 نمونه از دکمهٔ دانلود در Chromium با عرض ۳۹۰ پیکسل دریافت شد. فونت محلی فارسی بار شد؛ بازبینی تصویر صفحه، راست‌چین بودن، خوانایی مبلغ‌ها و تاریخ شمسی و قرار گرفتن متن داخل حاشیه را تأیید کرد. فقط یک GET برای دادهٔ نمونه ارسال شد.
- تکرار آزمون: با `playwright-core` و Chromium محلی، `CHROMIUM_EXECUTABLE=/path/to/chromium node tests/apartano-statement-browser.cjs /tmp/statement.pdf` را اجرا کنید. آزمون بدون دادهٔ واقعی و بدون نصب وردپرس است؛ چاپ فیزیکی و گوشی واقعی آزموده نشده‌اند.

### میانبر گردش صندوق به کارت حساب (۰٫۱۶٫۳۸)
- در جزئیات دریافت بدون فاکتور، مدیر با «کارت حساب این واحد» همان واحد ساختمان جاری را باز می‌کند. این میانبر هیچ سندی ثبت نمی‌کند و فیلترهای صندوق را به کارت حساب تحمیل نمی‌کند.
- مسیر ثبت واریزی، باز کردن کارت از همان دریافت، انتخاب خودکار واحد، تمرکز روی عنوان و اکسل با پاسخ نمونهٔ وردپرس آزموده شد. تغییر فقط روی گیت‌هاب است.

### بازگشت از کارت حساب به گردش صندوق (۰٫۱۶٫۳۹)
- وقتی کارت حساب از جزئیات دریافت باز شود، «بازگشت به گردش صندوق» فیلترهای صندوق، روش، واحد و ماه شمسی را برمی‌گرداند و همان ردیف را باز و متمرکز می‌کند. مسیر مستقل کارت حساب، ورود دوباره از منو و ساختمان‌های دیگر این زمینه را به ارث نمی‌برند.
- در آزمون رابط، ثبت واریزی نمونه، فیلتر و بازگشت بدون درخواست اضافی بررسی شد. این تغییر در سایت زنده نصب نشده است.

### پذیرش مرورگر برای بازگشت از کارت حساب
- آزمون مرورگر کارت حساب در عرض ۳۹۰ پیکسل اکنون دو واحد و دو صندوق نمونه دارد. از ردیف دریافت بانکی به کارت همان واحد می‌رود و بازگشت، چهار فیلتر و تمرکز روی خلاصهٔ همان ردیف را برمی‌گرداند. با Enter ردیف بسته می‌شود و دریافت واحد دیگر بیرون فیلتر باقی می‌ماند.
- دانلود PDF فارسی یک‌صفحه‌ای A4 و فقط یک درخواست خواندن داده دوباره تأیید شد. آزمون Chromium با سرور نمونه است؛ کد افزونه و سایت زنده تغییر نکردند.

### پاک‌کردن فیلترهای گردش صندوق (۰٫۱۶٫۴۰)
- اگر فیلتری فعال باشد، مدیر می‌تواند صندوق، روش دریافت، واحد و ماه شمسی را یک‌جا پاک کند. فهرست کامل و اکسل دوباره در دسترس‌اند؛ ماندهٔ کل عوض نمی‌شود و تمرکز به یکی از فیلترهای پاک‌شده برمی‌گردد. تغییر فقط در رابط است و سندی ثبت نمی‌کند.


### جست‌وجوی واحد و شرح اختیاری در دریافت مستقل — ۲۰۲۶-۱۲-۱۷

- [کامیت 64d2152](https://github.com/kamandbeauty/Ideal/commit/64d2152db009ed4b62dddc7209e2197b79b14344): فرم دریافت از واحد بدون فاکتور، جست‌وجوی شماره با ارقام فارسی/عربی/لاتین، بلوک و طبقه در ساختمان جاری دارد. انتخاب خارج از نتایج پاک می‌شود و بدون انتخاب واحد ثبت مجاز نیست. شرح اختیاری با اعتبارسنجی طول و پاک‌سازی سمت سرور در عنوان سند دریافت ثبت و در جزئیات گردش صندوق و سابقهٔ پیش‌پرداخت کارت حساب نمایش داده می‌شود. بدون شرح نیز همان قرارداد قبلی حفظ می‌شود. بازخوانی پاسخ نامشخص شرح را هم تطبیق می‌دهد. ثبت دریافت مستقل هنوز اعتبار حساب و موجودی صندوق را افزایش می‌دهد و هیچ صورتحسابی را خودکار تسویه نمی‌کند.
- [اجرای کیفیت وردپرس](https://github.com/kamandbeauty/Ideal/actions/runs/50008513305): ۱۴۵/۱۴۵ تست رابط در ۳۷ فایل موفق، تست‌های قرارداد اصلاحات شامل شرح اختیاری/پاک‌سازی، عدم تخصیص خودکار و طول نامعتبر نیز موفق. دروازهٔ کلی کیفیت همچنان قرمز است: خطای از قبل موجود `guest is not defined` در تست مستقل، ۱۲ خطا و ۱۳۸ هشدار WPCS (همان اعداد اجرای مبنا [50007199654](https://github.com/kamandbeauty/Ideal/actions/runs/50007199654))، PHPStan و [تحلیل PHP](https://github.com/kamandbeauty/Ideal/actions/runs/50008513337) ناموفق. آزمون وردپرس واقعی و ارتقا با نسخهٔ زنده هنوز لازم است. تغییرات شاخهٔ طراحی به صورت کور ادغام نشدند.
- **مانع انتشار:** نسخهٔ نصب‌شدهٔ apartano.ir از فهرست افزونه‌ها و سربرگ فایل، ۰٫۱۶٫۱۱ تأیید شد. این شاخه ۰٫۱۶٫۴۰ و شاخهٔ طراحی ۰٫۱۶٫۹ است و هر دو دارای تغییرات مستقل‌اند. قبل از انتخاب بستهٔ انتشار، باید تبار و قراردادهای مالی دو شاخه و نسخهٔ نصب‌شده تطبیق داده شوند، CI سبز و تست ارتقا از نسخهٔ زنده به کاندید انجام شود، بکاپ واقعی و امکان بازگشت تأیید شود و مجوز همان نسخه اخذ گردد. نه نسخه تغییر کرد، نه سایت زنده.

### اصلاح آزمون مستقل اکسل مالی
- محیط آزمون مستقل، مانند رابط اصلی، وضعیت مدیر یا مهمان را در اختیار گزارش قرار می‌دهد. خطای `guest is not defined` رفع شد؛ توضیح بودجه‌های قدیمی فقط برای مدیر بازمی‌گردد و جمع گزارش عوض نمی‌شود. آزمون‌های مستقل جاوااسکریپت موفق؛ دروازهٔ کامل PHP و انتشار هنوز جداگانه بررسی می‌شوند.

### بررسی ایستای تقویم و پیش‌نمایش اجاره
- بررسی نوع ورودی تقویم شمسی در زمان اجرا حفظ شد و مستندات با رفتار واقعی ورودی‌های نامعتبر هماهنگ شدند. شرط تکراری پیش‌نمایش اجاره حذف شد؛ پیش‌نمایش بدون مجوز، دورهٔ تکراری و صدور دورهٔ شمسی همچنان مسدودند.
- در آزمایش محلی، ۳٬۳۴۸ ماه شمسی با Intl تطبیق داشتند و آزمون‌های مرز ماه، روز کبیسه، ورودی نامعتبر و پیش‌نمایش دورهٔ گذار موفق بودند. هیچ فرمول یا داده‌ای از سایت زنده تغییر نکرد.
- کیفیت محلی: ۱۴۵ آزمون رابط، ساخت پروژه و PHPStan بدون خطا. WPCS از ۱۲ خطا و ۱۳۸ هشدار به ۹ خطا و ۱۳۷ هشدار رسید؛ دروازهٔ انتشار هنوز کامل نیست.

### رفع خطاهای استاندارد کد شارژ، اجاره و سکونت
- هر ۹ خطای باقیماندهٔ WPCS اختصاصی آپارتانو در قالب آرایه‌ها و مقایسه‌های سخت‌گیرانه رفع شد؛ ترتیب کلیدها، محاسبه و توکن تأیید تغییر نکردند. تست‌های شارژ، اجاره و سکونت و ۱۴۵ آزمون رابط موفق بودند.
- نتیجهٔ محلی WPCS: ۰ خطا و ۱۳۶ هشدار. هشدارها، از جمله گزارش درخواست‌های مستقیم دیتابیس، پنهان یا فیلتر نشدند. بررسی گستردهٔ PHP تمام مخزن جداست و [در اجرای پیشین](https://github.com/kamandbeauty/Ideal/actions/runs/50055239709) همچنان ناموفق بود. این تغییر انتشار سایت نیست.

### سبک‌تر شدن فهرست واحدهای ثبت دریافت (۰٫۱۶٫۴۱)
- باز کردن فرم برای ساخت نام واحدها، دیگر برای هر ردیف دوباره فهرست واحدها و طبقات را جست‌وجو نمی‌کند. برای جست‌وجوی فارسی و عربی، برچسب هر واحد یک بار آماده می‌شود و وقتی نتیجه عوض نشده، گزینه‌ها از نو ساخته نمی‌شوند.
- آزمون ۶۰۰ واحد، ۱۰۰ طبقه، شمارهٔ تکراری در دو بلوک، تغییر نتایج و پاک شدن انتخاب خارج فیلتر را با دادهٔ نمونه پوشش داد. فقط یک بار خواندن اولیه انجام شد؛ هیچ ثبت مالی یا تغییر در سایت زنده صورت نگرفت.
- [کیفیت گیت‌هاب برای کامیت قبلی](https://github.com/kamandbeauty/Ideal/actions/runs/50060215584): ۱۴۵ آزمون رابط، PHPStan بدون خطا، WPCS با صفر خطا و ۱۳۶ هشدار. هشدارها و بررسی کل مخزن همچنان مانع اعلام آمادگی انتشارند.

### جست‌وجوی واحد بدون ثبت ناخواستهٔ دریافت (۰٫۱۶٫۴۲)
- Enter در فیلد جست‌وجو ثبت مالی را شروع نمی‌کند. اگر نتیجه‌ای وجود داشته باشد، تمرکز به انتخاب شمارهٔ واحد می‌رود تا مدیر خودش واحد را انتخاب کند؛ در جست‌وجوی بی‌نتیجه، تمرکز در همان فیلد می‌ماند. تأیید حروف در صفحه‌کلیدهای ترکیبی و عملکرد خود انتخابگر تغییر نکرده است.
- آزمون رابط با دادهٔ نمونه، جابه‌جایی تمرکز، جست‌وجوی بی‌نتیجه و عدم ارسال درخواست ثبت را بررسی کرد. سایت زنده دست‌نخورده است.

### سبک‌تر شدن فهرست واحدها در کارت حساب (۰٫۱۶٫۴۳)
- برچسب واحد و طبقه برای نمایش و جست‌وجو بدون جست‌وجوی مجدد در همهٔ طبقات ساخته می‌شود. وقتی نتایج یکسان‌اند، فهرست دوباره ساخته نمی‌شود؛ باز بودن کارت حساب یک واحد با جست‌وجوی واحد دیگر تغییر نمی‌کند.
- آزمون ۶۰۰ واحد، ۱۰۰ طبقه، رقم و حرف فارسی/عربی، نتیجهٔ خالی و حفظ واحد باز را پوشش داد. فقط یک بار خواندن داده برای ورود کافی بود و هیچ ثبت مالی انجام نشد. سایت زنده تغییر نکرد.

### سبک‌تر شدن صفحهٔ واحدهای ساختمان (۰٫۱۶٫۴۴)
- صفحهٔ واحدها نام طبقه را از فهرست آماده می‌خواند و صورتحساب‌ها را یک بار بر اساس واحد دسته‌بندی می‌کند. ترتیب و اطلاعات نمایش، مجوزها و منطق مالی تغییر نکردند.
- در آزمون ۶۰۰ واحد، ۱۰۰ طبقه و دو صورتحساب، هر صورتحساب فقط در کارت واحد خودش بود و برای ورود به صفحه و سپس کارت حساب فقط خواندن اولیه لازم بود. سایت زنده تغییر نکرد.

### آزمون مرورگر برای Enter در جست‌وجوی واحد دریافت
- در Chromium با عرض ۳۹۰، فرم نمونه از قبل کامل بود. Enter در جست‌وجو هیچ رویداد ثبت یا درخواست مالی ایجاد نکرد، مبلغ و واحد انتخاب‌شده ماندند و تمرکز به انتخاب شماره رسید. برای جست‌وجوی بی‌نتیجه، تمرکز در جست‌وجو ماند و انتخاب نامعتبر پاک شد.
- آزمون بدون محافظ Enter رد و با کد فعلی موفق شد. PDF فارسی و بازگشت به گردش صندوق همچنان درست‌اند؛ این آزمون سرور نمونه است و روی سایت زنده اجرا نشد.

### وضعیت ثبت دریافت کنار دکمه (۰٫۱۶٫۴۵)
- اگر مرورگر آفلاین باشد، دکمهٔ ثبت درخواست تازه نمی‌فرستد؛ پیام زیر دکمه می‌ماند و اطلاعات فرم پاک نمی‌شوند. وصل شدن اینترنت باعث ثبت خودکار نمی‌شود.
- هنگام درخواست، همان دکمه موقتاً غیرفعال است و وضعیت «در حال ثبت دریافت…» زیرش اعلام می‌شود. در خطا فرم و مبلغ می‌مانند و دکمه فعال می‌شود. پیام و مسیر موفقیت فقط پس از تأیید سرور مانند قبل عمل می‌کنند.
- آزمون با پاسخ متوقف‌شده و اتصال نمونه انجام شد؛ دو بار زدن دکمه فقط یک درخواست فرستاد. هیچ دادهٔ واقعی یا سایت زنده تغییر نکرد.

### وضعیت ثبت هزینه کنار دکمه (۰٫۱۶٫۴۶)
- ثبت هزینه در حالت آفلاین درخواست تازه نمی‌فرستد و فرم را پاک نمی‌کند. وصل‌شدن اینترنت به معنی ثبت خودکار نیست. تا رسیدن پاسخ، دکمه غیرفعال و پیام انتظار زیر آن است.
- تأیید موفقیت و نمایش گردش صندوق پس از تأیید سرور انجام می‌شود. آزمون فرم نمونه، قطع اینترنت، حفظ مبلغ و عنوان، ارسال دوباره هنگام انتظار، و مسیر تأیید را پوشش داد. منطق ثبت مالی و سایت زنده تغییر نکرد.

- آزمون پذیرش Chromium در عرض ۳۹۰ پیکسل با فایل PNG نمونه: در حالت آفلاین عنوان، مبلغ و پیوست فرم هزینه ماندند و وصل‌شدن اینترنت ثبت خودکار نداشت. هنگام پاسخ کند، Enter ثبت دوم ایجاد نکرد؛ تأیید سرور یک هزینه را در گردش صندوق نشان داد. آزمون روی سرور نمونه بود، نه گوشی واقعی یا سایت زنده.

### وضعیت صدور شارژ انفرادی کنار دکمه (۰٫۱۶٫۴۷)
- فرم صدور شارژ یک واحد، در قطع اینترنت هیچ درخواست تازه‌ای نمی‌فرستد و واحد، عنوان و مبلغ را حفظ می‌کند. بعد از اتصال، مدیر خودش ثبت را می‌زند. دکمه هنگام انتظار غیرفعال می‌شود و تأیید موفقیت بعد از پاسخ سرور می‌آید.
- آزمون فرم هزینه و صدور شارژ نمونه، حفظ داده و ارسال واحد هنگام پاسخ کند را پوشش داد. صدور گروهی، محاسبات و سایت زنده دست‌نخورده هستند.
