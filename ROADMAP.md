# Roadmap

Reviewed 2026-12-12 · Branch `arena/82d35a90-ideal` · [Previous scope and acceptance details](https://github.com/kamandbeauty/Ideal/blob/3ffaecef0bf76ac4226da5e54e2fc34a3dfa11d8/ROADMAP.md)

Work from the first open item. If blocked, record the dependency and continue with the next independent item. Reuse earlier work after checking it against the current entry points. Keep deferred items out of the active queue until requested. Update this file in the same change as the work. Check a box only after recording the commit, test result and deployed version where applicable.

## Verified baseline

- [x] Active production plugin confirmed at 0.13.0 on 2026-12-12.
- [x] Source 0.9.0 committed at [3ffaece](https://github.com/kamandbeauty/Ideal/commit/3ffaecef0bf76ac4226da5e54e2fc34a3dfa11d8). Web build and 82 UI tests passed at that revision. Six cases in [the current UI suite](tests/wordpress.test.ts) exercise guest flows, member controls, setup and OTP forms using simulated responses.
- [x] [Web entry](index.html) points to the WordPress client. [Current server](wordpress/ideal-core/ideal-core.php), [accounts](wordpress/ideal-core/accounts.php) and [UI](wordpress/ideal-core/ideal.js) implement basic setup, role-specific invoices, partial receipts, expenses, repair completion, browser printing and manual settlement records. Verify these paths below before extending them.

## 1. Release and access — current priority

Release checkpoint (2026-12-12 Tehran) — 0.13.0 deployed and confirmed active on javiiid.ir. The membership report opens in wp-admin and the database still reports two buildings, ten units and zero events. A private pre-upgrade export exists. Full-site backup, isolated restore, live OTP and cross-role checks remain open.

- [ ] A1. Back up the current plugin and data. Run PHP checks and a staging upgrade to 0.9.0. Restore a backup in isolation and compare both buildings, five units each, contacts, financial totals and attachment references. Resolve any migration gaps. Deploy and verify the active version, admin menu and public app.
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

## 5. Online collections — later, provider dependent

0.16.0 source progress — Aqaye Pardakht checkout and verified posting for memberships, SMS top-ups and unit charge invoices. Configure server-only IDEAL_AQAYEPARDAKHT_PIN, IDEAL_AQAYEPARDAKHT_CHARGE_PIN and IDEAL_MEMBERSHIP_DAYS. Live verification, reconciliation of exceptions and automatic IBAN payouts remain open.

- [ ] E1. Confirm gateway and beneficiary onboarding. Verify amount, payer, invoice and gateway callback server-side. Reconcile duplicate callbacks, failures, refunds and receipts. Separate service subscription revenue from building funds.
- [ ] E2. Extend manual IBAN reporting to daily beneficiary and building breakdowns, date filters, pending and paid totals, bank references and reconciliation. Preserve historical destinations. Enable automatic payouts only with provider support and verified beneficiaries.

## 6. Distribution

- [ ] F1. Verify desktop, iPhone Safari and installed PWA on actual devices, including session expiry, offline recovery, uploads and printing. Confirm no legacy backend traffic.
- [ ] F2. Replace the [Android browser launcher](android-native/app/src/main/AndroidManifest.xml) with native workflows. Verify signed APK and AAB, upgrade and device behavior. Keep signing keys private.

## Deferred from the earlier plan

Reserve and petty cash, clearance certificates, scheduled report delivery, minutes, insurance, contracts, moving workflows, visitors, parcels, public microsites, complaints, emergency contacts, calendar, cleaning, lost property and service directory. Retain the earlier specifications in Git history. Bazaar billing is outside the current web subscription scope.
