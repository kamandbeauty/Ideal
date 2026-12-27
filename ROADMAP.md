## 0.17+ — Unified pricing and membership revenue report (2026-12-27)

- [x] Public quote uses the same server schedule as the manager/admin membership calculation. Only public period and tier minimum/rate are projected, with no wallet, gateway or entitlement data. New defaults implement approved prices without changing stored options. Configured unpriced tiers are explicitly unpriced. [PHP](https://github.com/kamandbeauty/Ideal/commit/f8d15486c294f789269d214f167c5a686986106c) · [UI](https://github.com/kamandbeauty/Ideal/commit/1cec2fbfcdfd5357cad35e58bb3e3644a6d7b26b).
- [x] Local Node syntax, configured period/rate boundary tests, null-rate handling and role policy passed. [WordPress quality](https://github.com/kamandbeauty/Ideal/actions/runs/52100308824) passed all 237 UI tests, plan/SMS contracts, disposable membership expiry/renewal, upgrade and restore. [Independent PHP audit](https://github.com/kamandbeauty/Ideal/actions/runs/52100308834) removed the three previous test warnings but reported one new associative-array formatting error; corrected in `480ae76`.
- [x] Central admin membership report now gives each building's recorded subscription count and revenue, with reconciled total and zero rows, separate from cash funds and SMS. The date range and displayed expiry/history use Solar Hijri Tehran dates with Persian/Arabic/Latin digit validation and explicit rejection of invalid ranges. [Code](https://github.com/kamandbeauty/Ideal/commit/0cd1c6aabe54c913d43513364b6cd09245d41bb1) · [tests](https://github.com/kamandbeauty/Ideal/commit/480ae76d84531f4ef732ff04cdcdb60389ebb91b).
- [x] Updated PHP plans runtime fixture passed in [independent audit 52100564728](https://github.com/kamandbeauty/Ideal/actions/runs/52100564728); the audit still failed on two coding-style findings (nested template indentation and Yoda condition). Both corrected in `3b1cb8c` / `e83635f`.
- [ ] Verify latest [WordPress quality](https://github.com/kamandbeauty/Ideal/actions/runs/52100748450) and [PHP audit](https://github.com/kamandbeauty/Ideal/actions/runs/52100748454), then verify the admin view in browser. No production changes, paid membership enforcement remains opt-in, no online charge activation.

## 0.17+ — Membership expiry and personal payment claims (2026-12-27)

- Preserve R06: expired paid buildings remain readable; a scoped owner/resident can submit their own manual payment receipt for review and vote. No new cash movement, gateway, or approval permission. The receipt's invoice/tenancy authorization remains enforced. Non-manager workspaces contain only the read-only flag, not plan prices, revenue or wallet details. [Server](https://github.com/kamandbeauty/Ideal/commit/88318f0acab4ed8e4826a6672f020b9055ff44dc).
- Disable blocked manager and selected shared/staff write routes before opening forms, including dashboard shortcuts, while leaving readable reports, invoices and allowed personal claims enabled. [UI](https://github.com/kamandbeauty/Ideal/commit/b0e68aadfcb5f0ae64fa1719ea4b21f4c384c41e).
- [x] Local Node syntax and [policy regression](https://github.com/kamandbeauty/Ideal/commit/277fe2432be38a12c134e44bdd8cbe710e1a989c) passed. Added [disposable WordPress integration](https://github.com/kamandbeauty/Ideal/commit/9cd1ebe78192fa3fc114c3ff76614490a2f113bc) covering opt-in paid membership, scoped claim, vote, blocked approval and subscription renewal without a building-fund movement; [WordPress quality 52072086540](https://github.com/kamandbeauty/Ideal/actions/runs/52072086540) passed both jobs: 237 UI tests plus membership expiry, scoped receipt and vote, renewal and separate subscription revenue on upgraded and restored WordPress. Independent PHP audit found three test alignment warnings, corrected in `d84114c`.
- [x] Align the public estimator and server schedule (new default 0–4 free, 5–9 15,000, 10–19 13,000, 20–49 10,000, 50+ 8,000 toman per unit per month). Explicitly stored settings are not migrated or overwritten; the estimator uses configured period and tiers, including null rates (not free). Enforcement remains opt-in and off by default. [WordPress quality 52100308824](https://github.com/kamandbeauty/Ideal/actions/runs/52100308824) passed (237/237 UI tests, PHP plans contract, pricing and renewal, upgrade/restore).
- [ ] Physical devices, real provider credentials, Bazaar tokens and actual subscription purchases remain unverified. No live changes, no activation of online building charge payments.

## 0.17+ — Block manager expense preview and scoped Excel report (2026-12-26)

- [x] Preview the petty-cash balance while entering an expense, including a clearly signed negative result. The saved balance still comes from the authorized server response; the preview does not change the ledger or prohibit a negative balance.
- [x] Add an Excel export for the selected block: current balance, outstanding invoices, and recorded block activity with numeric amounts. Topup requests are labeled separately from actual transfers. Export remains available during read-only membership; foreign block events and invoices are excluded. [Implementation](https://github.com/kamandbeauty/Ideal/commit/aa05c5b2e6368ee57466a9fdd4ec2d61a2a63973).
- [x] Local Node syntax and [scoped UI regression](https://github.com/kamandbeauty/Ideal/commit/6838f4b5c59d8f73c20dbfbb0b8afbb10b359713) passed, including grouped Persian amounts, invalid numbers, negative balances, exclusion of foreign records and read-only behavior. Local generation with the production XLSX encoder and openpyxl 3.1.5 opened all three worksheets, verified signed numeric amounts and excluded foreign records. Actual browser download and physical mobile interaction require further verification.
- CI run [51991281748](https://github.com/kamandbeauty/Ideal/actions/runs/51991281748) revealed four stale reconciliation/check label assertions and a candidate-only equipment test running against the old baseline. Adjusted [check assertions](https://github.com/kamandbeauty/Ideal/commit/8f8328199588e12bca427afd0f4a1caaffdd4a81) and moved [equipment integration](https://github.com/kamandbeauty/Ideal/commit/8c5f0ad900408cee190aab091c944826a50fcfe7) to the candidate upgrade/restore section. [Quality run 51999076335](https://github.com/kamandbeauty/Ideal/actions/runs/51999076335) initially passed 237/237 UI tests, all independent checks and WPCS (zero errors/warnings), but WP-CLI installation failed on its runner. The rerun on 2026-12-27 passed both quality and live-lineage upgrade jobs. Disposable WordPress confirmed checks, equipment, block ledger isolation, upgrade, and independent restore.
- No production changes or online charge payment activation.

## 0.17+ — Building equipment and maintenance expenses

- Manager view under repairs: equipment location, dated service history and next appointment. The dashboard lists up to five overdue or upcoming items through seven days ahead, recalculated on render in Tehran time. No external message is sent.
- An optional equipment ID on an ordinary expense links the existing ledger document to one device within the same building. Equipment totals exclude reversals; the two-sheet Excel report retains reversed entries in detail.
- Local Chromium at 360 and 1280 pixels with simulated API responses: service date validation, equipment selection, lost response recovery, reversal-aware totals and downloaded XLSX contents. Regression tests in tests/wordpress-dialogs.test.ts. No production deployment.
- [x] Disposable WordPress verified authorized equipment writes, foreign-device rejection, expense retry and reversal on both upgraded and independently restored databases in [quality run 51999076335](https://github.com/kamandbeauty/Ideal/actions/runs/51999076335) (successful rerun, 2026-12-27).
- [ ] Physical mobile testing and the separate review of inventory beyond serviceable equipment remain open.

## 0.17+ — Compact recurring, budget and meter editors

- Implemented recurring plan creation, monthly budget entry, meter creation, reading, replacement and bill issuance in shared dialogs. On completion, refresh only the originating section. Match the authorized building event by request ID, operation and applicable target before showing success. Retry an ambiguous write by reading history without another POST.
- Local Chromium at 360 and 1280 CSS pixels with simulated manager responses: exercised all six editors after a lost response. Also checked offline meter drafts and stale history followed by manual recovery. [Implementation](https://github.com/kamandbeauty/Ideal/commit/244892dabc159ee3bf0c8a788256e2f2d445a31f) and [regression test](https://github.com/kamandbeauty/Ideal/commit/1b4ab0c5f2a8e3fcb74876d1c7a6e674f195628a).
- [ ] Verify on a disposable WordPress site with actual role permissions, real network interruptions, legacy periods, and physical devices. No live deployment.

## 0.17+ — Navigation and direct actions (2026-12-26)

- Candidate 4a3064bba11aa008341851e5038d177d679550d5 restores the exact meter label while retaining a required indicator, adds a return to the selected unit, corrects the document date label, and confirms repair completion.
- Local headless Chromium at 360 and 1280 CSS pixels: exercised 38 guest navigation targets, checked heading changes on transitions, page width and script errors, and verified the meter label and selected-unit round trip. Direct-action offline, double-click and cleanup checks used a simulated save.
- [ ] Verify authorized writes, permissions, actual network interruption and device-specific printing separately. These smoke checks do not certify every button, role or module. No live deployment.
- [Quality run](https://github.com/kamandbeauty/Ideal/actions/runs/51986681378) · [Visual run](https://github.com/kamandbeauty/Ideal/actions/runs/51986681254)

## 0.17+ — Small workspace usability corrections (2026-12-24)

- [x] Clarified recurring plan setup, payment fund, currency and empty state; meter reading/replacement actions and billing guidance; budget replacement and Excel guidance; maintenance assignment; shared-space capacity and reservation approval; notification empty states and SMS consent. These are copy-level improvements, not completed feature modules.
- [x] Restored the existing report print accessible label after five regression tests failed on the changed label. Corrected candidate `a0eb30f76d69cb50f5faeff6c38a96a20f44bbf4`: [WordPress quality](https://github.com/kamandbeauty/Ideal/actions/runs/51421228264) and [visual baseline](https://github.com/kamandbeauty/Ideal/actions/runs/51421228378) both completed successfully.
- [ ] Follow up on compact editor acceptance checks above for all supported roles and devices.
- [ ] Inventory/equipment and subscription administration require a repository-wide gap review before implementation; do not infer missing backend functionality from UI text searches alone.
- No live deployment.

## 0.17+ — Check lifecycle dialogs and independent received checks (2026-12-23)

- [x] Open check creation, clearance/payment and return as responsive native dialogs over the Checks workspace. Preserve reminder preferences, expanded check records, current list and focus; replace only the list following an authorized read. Finalization displays the exact check identity, fund, amount, consequences and explicit final confirmation.
- [x] Received check invoice allocation is **optional**, per user clarification. The empty selection means an independent building receipt; a selected invoice remains linked and an unknown nonempty invoice is rejected. Pending checks have no cash effect. Independent clearance creates one payment event with an explicit independent-check marker, check ID and no invoice/unit/tenancy allocation; it credits the selected fund, does not alter account debt or invent an invoice, and is labeled separately in ledgers and exports. It remains scoped to financial access and follows the existing terminal-check and reversal rules.
- [x] Use instant building-scoped unit search when an invoice is needed and the Persian date picker in the modal. Hide and disable invoice controls on issued checks. Validate amount, duplicate check, fund and date; preserve the existing issued/allocated/returned check ledger rules.
- [x] Extend the existing actor-specific atomic acknowledgment contract to check registration, clearance and return. Clear/return receipt target is the check ID; allocated creation target is the invoice ID; independent/issued creation target is the request ID. A lost response requires exact authorized acknowledgment and resulting event; confirmed stale reads retry GET only. No duplicate cash movement or replay on ambiguous responses.
- [x] Local dialog regression suite: 43/43 passed. Added contract and disposable WordPress integration tests for independent and allocated checks, issued payment, return, exact replay, foreign access denial and unchanged debt for unallocated receipts. JS and Python syntax checks passed.
- [x] Local full suite: 118/118 across seven suites. First GitHub candidate `44e69ff05efbc67250dd12bbecde3387a6429e3d` passed 234/234 UI tests and disposable WordPress integration, but had four PHP comparison-format violations (one plugin, three test) and a non-unique Playwright label lookup. Corrected these without changing accounting behavior. Final candidate `c9d5eb21e292c74e59835690b4f44340a93f8cf5`: **234/234 UI tests in 44 suites, WPCS zero errors/warnings, PHPStan zero errors, disposable WordPress integration after upgrade and isolated restore including independent receipt and debt isolation, live-lineage upgrade, and real Chromium at 320, 390, 768 and 1440 widths all passed**. [WordPress quality](https://github.com/kamandbeauty/Ideal/actions/runs/51190782327), [PHP audit](https://github.com/kamandbeauty/Ideal/actions/runs/51190782434), [Chromium](https://github.com/kamandbeauty/Ideal/actions/runs/51190782326). No live deployment.
- [ ] Next: compact recurring plan editors and remaining small financial forms.

## 0.17+ — Compact fund creation and internal transfers (2026-12-22)

- [x] Open fund creation and internal transfers from the current Funds screen in the native responsive dialog. Preserve the surrounding workspace, expanded records, focus and scroll. Update the fund balance, total and transfer/reconciliation histories from the authorized response without a page reload or optimistic ledger modifications.
- [x] Validate opening balance (including zero), transfer amount, distinct existing funds and duplicate fund name. Preserve the existing ledger's balance policy; internal transfer is not a new receipt or expense and does not change the total.
- [x] Extend the existing bounded actor- and exact-payload-scoped acknowledgement contract to both operations, atomically with the ledger event. Read only on ambiguous response, require matching event and receipt, keep the same form locked for an acknowledged but stale read, and refresh rather than replay. Consume a recovered snapshot once so a continuation can fetch fresh state.
- [x] Local dialog regression suite: 36/36 passed, including validation, zero opening amount, offline and lost response, exact acknowledgement, stale snapshot with read-only continuation and preserved balances. JS and Python syntax checks passed.
- [x] Local full suite: 111/111 across seven suites on a bounded worker rerun. The first run exposed an old navigation test that attempted to leave the workspace while the new modal was still open and two concurrent timing failures; updated the old test to close the modal normally and reran with fewer workers. The initial all-PHP audit flagged one associative-array formatting issue in the new integration assertion; corrected it without changing behavior. Candidate `181927db3b5f9422d92c8b67fdbc2046a50510e5`: **227/227 UI tests in 44 suites, WPCS zero errors/warnings, PHPStan zero errors, disposable WordPress integration after upgrade and isolated restore (including exact replay, ledger balances and manager access), and live-lineage upgrade all passed**. Real Chromium passed at 320, 390, 768 and 1440 widths on the same application source (initial candidate `7265e2b139db6b6918d6a0c3b5a32bbca9deb0f2`); subsequent corrections changed tests only. [WordPress quality](https://github.com/kamandbeauty/Ideal/actions/runs/51109651340), [PHP audit](https://github.com/kamandbeauty/Ideal/actions/runs/51109652286), [Chromium](https://github.com/kamandbeauty/Ideal/actions/runs/51109397135). Existing transfer balance policy unchanged. No live deployment.
- [ ] Next: compact check lifecycle forms and the remaining short financial editors.

## 0.17+ — Compact unit access and occupancy changes (2026-12-22)

- [x] Open owner/resident access grant/revocation from Units (general or fixed unit) and tenancy changes from the periods page in the shared native dialog. Use the existing immediate building-scoped unit search; the fixed-unit dialog cannot be redirected to another unit. Preserve the directory, filters, selected tenancy view, expanded history and originating focus. Existing unit contact fields remain independent of account access and ledger. Block writes when membership has expired; confirm sensitive revocation and occupancy changes.
- [x] Extend the existing bounded actor-scoped transactional acknowledgment contract to membership and tenancy changes. Same actor/exact payload replay returns acknowledgment only, never a new or previously issued invitation; changed-payload/foreign-scope requests are rejected. No raw invite, phone, or credential is stored in the acknowledgment or returned through the workspace. An ambiguous response is resolved only by an exact authorized acknowledgment read, not another POST.
- [x] After the acknowledged write and fresh authorized read, show the actually returned private invitation inside the dialog only, select the readonly field for copying, then remove it on close. If an invitation may have been issued but the original response is lost, explicitly report that the link cannot be recovered; do not generate or resend it automatically. Occupancy history is refreshed in place rather than changed optimistically. The full-page staff fallback also receives ambiguity protection.
- [x] Local JS and Python syntax checks; 31/31 dialog regressions pass. Broader local suite passed 96/96 in six suites using a bounded 15-second test timeout after an initial concurrent-run timeout. Added tests for grant/revocation, fixed-unit tampering, immediate search, exact lost-response recovery, private invitation lifetime, no replay, expired membership and fresh period history. Added real disposable WordPress integration assertions and four-viewport Chromium acceptance; Chromium passed all four viewports on the first revision. Initial PHP audit identified test-only formatting violations; the initial integration run mistakenly exercised candidate-only access assertions against the 0.16.8 seed plugin, and an older UI test navigated while the new modal was still open. Move candidate-only assertions to the post-upgrade/restore branch, correct WPCS formatting and close the modal before continuing the old UI flow; reran candidate WordPress quality successfully on `249b93d77f6f88443f8480677fb84a5ced10048b`: 222/222 UI tests, live-lineage upgrade, disposable REST checks after upgrade and isolated restore (including private invite non-replay and scoped access), WPCS zero plugin errors/warnings and PHPStan success. The separate all-PHP audit found three remaining alignment-only test warnings; corrected those precisely and the all-PHP audit passed on `ef8d2f7d65e3cda2982137a4288380fba0b3db3b` with WPCS/PHPStan clean. [PHP audit](https://github.com/kamandbeauty/Ideal/actions/runs/51067884959). [Browser run](https://github.com/kamandbeauty/Ideal/actions/runs/51066490949); [Candidate quality run](https://github.com/kamandbeauty/Ideal/actions/runs/51067297165). PHP runtime and local Chromium executable not available here.
- [ ] Next: continue short financial editor inventory, and separately design a safe explicit administrator reissue flow for a lost one-time invite if required. No live deployment.

## 0.17+ — Complete compact building/floor/unit setup (2026-12-22)

- [x] Existing building rename, floor edit and unit edit already use the shared native workspace dialog. Complete the missing short add-floor and single-unit setup flows with the same modal (new-building onboarding and bulk import remain separate workflows).
- [x] Explicit create vs edit intent: a blank target creates a record identified by the one request ID; reject a tampered target and reject single-unit creation without an existing floor. Existing authorization, membership, guest and server-side validation are preserved.
- [x] After a confirmed write, require the exact floor/unit record in the fresh authorized workspace before closing the dialog; if the read is stale or lost, "continue" only reads and cannot repeat the POST. Keep the underlying directory, filter state, page and expanded cards; return focus to the originating action. Guest create remains open with a no-write message and discard confirmation.
- [x] Local JS/Python syntax and 90/90 UI tests in six suites (25 shared dialog cases). Added successful building rename, new floor with acknowledged but stale read, target tampering and lost-response new unit regressions; updated the guest journey for modal semantics and bounded its full-fixture test timeout. Extended four-viewport Chromium acceptance with exact floor creation recovery, unit creation, directory state, focus and context identity. WordPress quality/upgrade/restore passed and Chromium 320/390/768 px passed; at 1440 px the sticky desktop menu intercepted the add-unit action because the stable refresh wrapper used display:contents. Corrected both shared wrapper layout boxes to respect the desktop sidebar offset, added a geometric non-overlap assertion, and reran CI successfully at 320/390/768/1440 px on `bcb39eec1af93ca92084fc74cb6584418727b0e0`. WordPress quality/integration/restore, live-lineage upgrade and WPCS (0 errors, 0 warnings) pass. [Visual run](https://github.com/kamandbeauty/Ideal/actions/runs/51063097221); [Quality run](https://github.com/kamandbeauty/Ideal/actions/runs/51063097193).
- [ ] Next: compact member/role forms where appropriate, sensitive invitation/tenancy handling, and remaining financial editors. No production deployment.

## 0.17+ — Compact print profile and fund reconciliation dialogs (2026-12-22)

- [x] Open print profile from Reports and fund reconciliation from Funds in the shared accessible native modal; retain the desktop centered / narrow viewport bottom-sheet standard, manual retry, offline draft and server-acknowledged success. Do not trigger a page reload or navigate away from the original view.
- [x] Apply only the fresh authorized workspace result to the original report issuer summary (retain QR lookup draft and form identity) and fund balance/reconciliation/transfer containers (retain expanded records and section identity, and require the exact reconciliation event). Reconciliation does not mutate the recorded ledger balance. Restore focus to the originating button after successful close; disable write controls on read-only memberships. No new server endpoints or financial rules.
- [x] Local JS syntax, Python visual-test syntax and 87/87 UI tests across six suites (22 dialog tests) pass. Added regressions for targetless settings payload, preserved QR input, escaped issuer, fund offline input and lost acknowledgment recovery without a second POST, unchanged balance, section identity, expanded records, focus and expired membership. Added real Chromium acceptance cases for both dialogs across the existing four viewports; CI passed on `43e75dd706628e35211da1d66b57df56f422f8a5`: Chromium at 320, 390, 768 and 1440 px, WordPress quality and disposable integration/restore, live-lineage upgrade, WPCS zero errors/warnings. [Visual run](https://github.com/kamandbeauty/Ideal/actions/runs/51060851220); [Quality run](https://github.com/kamandbeauty/Ideal/actions/runs/51060851217).
- [ ] Continue inventory of other short edits, especially remaining building/floor and member forms, without changing larger multi-step workflows into modals. Retain real browser CI and WordPress integration coverage; no live deployment.

## 0.17+ — Legacy installation and branch retirement (2026-12-22)

- Active development remains on `feat/apartano-unified-0.17.0`. Retain the old commit history for audit, reproducible upgrade fixtures, and potential recovery; do not merge legacy file contents into the active source tree.
- Retired-branch history reference: `feat/apartano-emerald-redesign` — `233df5c1533622b2df856d40384e8225812dbabd` (already an ancestor).
- Retired-branch history reference: `feat/apartano-wordpress-parity-20261214` — `6ed9733b99c2bc62841f1c083464b42216e2af5a` (retained as a history-only parent).
- Retired-branch history reference: `qa/apartano-stage1-format-2295412` — `56d55e5a06f02cd667ea46710fdaa266393c8c81` (retained as a history-only parent).
- Old installation ZIPs were moved to Library trash. Data backups and design resources were preserved. Deleted the three named legacy branches in GitHub and verified that only `feat/apartano-unified-0.17.0` matches the Apartano branch search. All three are ancestors of the active revision; the history-preservation commit changes only this roadmap. Library re-search found zero old versioned installation ZIPs (19 moved to trash). No production deployment or database deletion.

## 0.17.0 — Manager operation acknowledgment and safe continuation (2026-12-22)

- [x] Extend the existing bounded actor-scoped acknowledgment contract to seven manager operations: approve/reject a receipt, save charge calculation and print settings, reconcile fund balance, mark a notice or conversation read. Persist the acknowledgment atomically with the settings or event under the building lock, not as a separate success flag; exact same-actor/payload replay is acknowledged without repeating the mutation. Changed-payload or foreign-actor replay is denied. Retain the existing 128-entry bound and manager-only view; credentials or private payload contents are not returned.
- [x] In the submitting form, recover only by reading the exact request ID, operation and target; no second POST on an ambiguous response, including when the first authorized read also fails. With absent/mismatched acknowledgments remain fail-closed. Preserve open dialogs, message drafts and receipt list identity. Member operations without this contract remain unchanged. No invitation plaintext, automatic retry, or new browser storage.
- [x] Local regression: 84/84 tests in six UI suites (19 shared dialog cases). JavaScript syntax checked. Added actual disposable WordPress integration assertions for receipt approval/rejection replays, changed data, foreign/owner denial, exactly one financial effect, unchanged fund on balance report and delayed settings replay. PHP executable is unavailable in the local environment; independent PHP/WordPress and Chromium CI pending.
- [x] Correct PHPCS alignment and retain the prior constant-time actor/signature checks and operation-specific target whitelist. Add a Chromium test where the approval commits, both the POST response and initial GET are lost, the form remains open, and manual confirmation issues only a GET. PHP quality and Chromium (320/390/768/1440) passed on the first corrected revision. The upgrade fixture seeds 0.16.8; new acknowledgment assertions now run only after installing the candidate and after independent restore, rather than expecting the old version to have the new feature. Final independent candidate CI succeeded at `8a8ceb5c089eb0136260a50e23ae19f1cc6ba5b4` (210/210 UI assertions; WPCS 0 errors/0 warnings; PHPStan 0 errors; disposable WordPress upgrade and restore both confirmed exact replay and no duplicate financial effects). Chromium 4 widths passed on `376d9c12098b0da4d12bd1d9bfe743399ee4ee5f`; subsequent changes only adjusted the PHP smoke fixture and roadmap. Actual iOS/Android device acceptance remains open.
- [ ] Remaining: safe recovery across reload with an opaque non-sensitive token; other operations, including invitation/tenancy outcomes and member writes; remaining compact edits, bank and reporting stages, real device and deployment acceptance. Old servers without the acknowledgement cannot give a recovered success. No production deployment.

## 0.17.0 — Scoped block manager instant search and receipt compatibility (2026-12-22)

- [x] Extend live unit search to the block manager charge collection form. Index authorized unit labels, available names/floors and open invoices; show direct results, normalize Persian/Arabic/Latin numbers, exclude settled and non-scoped invoice records, keep the current selection when still valid and block Enter from submitting. No requests per keystroke, no additional rights or backend changes. Calculate block due totals with one indexed pass.
- [x] Keep the established receipt review heading, do not offer unusable receipt review actions in a read-only membership, and explain renewal instead. Previous full visual check passed; the original mobile review access test now passes without alteration.
- [x] Local regression on this checkpoint: 75/75 tests across six WordPress suites, including 10 dialog cases and 6 live-search cases, JS and Python syntax passed. Extended the isolated Chromium block-manager scenario with search, explicit invoice selection and zero-write/Enter checks. Independent WordPress quality (50991948257) and visual baseline (50991948240) both succeeded; 201/201 UI tests, zero WPCS errors/warnings and migration passed.
- [ ] Finish the remaining compact edit/confirmation audit, durable operation outcome lookup, financial and report stages, physical-device and production acceptance. No live deployment.

## 0.17.0 — Receipt review overlay (2026-12-22)

- [x] Manager's receipt inbox now opens approval and rejection as separate explicit confirmation dialogs. Display the unit, amount and tracking number; choose the destination fund for approval. No write when opening or dismissing. After acknowledgement and verified refreshed receipt state, replace only receipt cards in the existing list, preserve expansion, restore focus to the updated receipt summary. Do not replay uncertain financial writes.
- [x] Local regression: 69/69 tests in five WordPress UI suites (nine shared dialog cases); JS/Python syntax passed. Added four-viewport Chromium fixture checks for approval/rejection, list identity, exact write count and focus. Visual baseline 50991341939 succeeded on all four viewports. WordPress quality run 50991341941 passed the live-lineage upgrade, but 198/199 UI tests passed because the existing mobile review heading contract expected “بررسی رسید”. Restore that exact heading (the test is unchanged); the next checkpoint verifies that regression. Mock/fixture tests are not independent proof of ledger integrity or production readiness.
- [ ] Continue compact edit/confirmation inventory and remaining stages; exact outcome recovery for receipt review and all other uncovered operations remains open. No live deployment.

## 0.17.0 — Notification details and desktop overlay follow-up (2026-12-22)

- [x] Open notification details in the common responsive overlay, with explicitly selected read marking, server-confirmed success, updated unread counts in header/navigation/list without replacing the page, and explicit navigation to the related section. Preserve expanded cards and focus; retain fail-closed behavior on uncertain writes. This does not implement delivery or background notifications.
- [x] Visual run 50990290214 exposed a desktop centering regression after the earlier direct-summary selector fix: the expanded sidebar's 226px sibling margin also affected the dialog. Exclude workspace and private-image dialogs from that page-content margin. Keep the geometry assertions unchanged and add bounds diagnostics.
- [x] Local regression: 67/67 tests in five WordPress UI suites, including seven shared-dialog tests; JavaScript and Python syntax passed. Add actual Chromium notification read and in-place DOM checks to the four-viewport visual workflow. Independent WordPress quality run 50990868455 and visual baseline run 50990868172 both succeeded; the four explicit 320/390/768/1440 viewport scenarios passed (native geometry, offline draft, preserved directory + focus, live search, message and notification). Actual hardware acceptance still open.
- [ ] Remaining compact action migrations, form inventory/complete retry contracts, physical mobile access and cross-role acceptance, finance/reporting and remaining roadmap stages. No production deployment.

## 0.17.0 — Global responsive edit-dialog and instant unit-search standard (2026-12-22)

- User-approved interface standard: short edits, approvals and compact messages open in a single accessible overlay, never a new full page; long multi-step, financial and bulk-entry forms retain dedicated screens. Use a centered lightweight dialog on desktop and a bottom sheet on phones, clear labels, 44px touch targets, independent scrolling, a visible save/close action, keyboard/focus handling, safe-area support, and reduced-motion support. Maintain RTL, the existing Persian font and emerald palette.
- Keep the underlying page mounted; preserve its scroll position, filters, paging and expanded records. After an acknowledged write, refresh the authorized data and update the affected views in place. Do not show success before server confirmation or auto-replay an ambiguous mutation. Protect dirty forms with a discard confirmation; retain fields on connection failure; do not keep private drafts or tokens in browser storage. On loss of access, clear private UI rather than restoring stale content.
- First implementation: building-name, floor and unit edits in the unit directory; private conversation dialogs with in-place list refresh, message composer and draft preservation on read-only refresh. Creation/bulk forms and other short dialog migrations are tracked separately. The existing workspace GET still retrieves the authorized snapshot after a confirmed mutation; only affected UI blocks are replaced, not the full screen. No claim of delta-only server transfer or physical-device performance.
- Instant unit-search standard for charge receipts, independent receipts, payments to residents, individual charge issuance, repair and advance-entry forms, membership/tenancy selection and both account-card views: search Persian/Arabic/Latin digits, name, block or floor as appropriate; show up to eight directly selectable results while preserving all matching native-select options; show empty results and never submit a financial form on Enter in search. Use the already authorized local snapshot (zero per-keystroke network requests), cached indexes and immediate filtering rather than expensive AJAX on every character. Use authenticated server-side paginated/debounced search if a future screen does not load the complete authorized unit list.
- [x] Local regression: 65/65 tests across the five WordPress UI suites (including 10 new dialog/search cases); JavaScript and Python syntax checks passed. WordPress quality run 50915703554 succeeded: 195/195 UI tests in 44 files, WPCS zero errors/warnings, PHPStan and separate live-lineage upgrade passed. Visual run 50915703386 failed because the unit card contained two descendant summaries; the follow-up scopes the locator to the card's direct summary without removing any acceptance assertion. Chromium visual acceptance for widths 320/390/768/1440 remains pending until the corrected push passes.
- [ ] Migrate all remaining suitable compact edits, notification details and confirmations to the shared overlay; verify screen readers, touch, mobile IME/keyboard, slow internet, scroll position, permissions, ambiguous write recovery, and actual iOS/Android hardware. No production deployment from this checkpoint.

## 0.17.0 — Shared form reliability checkpoint (2026-12-21)

- [x] Shared save errors appear beside the submitting form; local report filters remain usable offline ([fc38db3](https://github.com/kamandbeauty/Ideal/commit/fc38db37e3527d28ace3a3785d5dc02ac94f948b)).
- [x] Unsupported ambiguous writes fail closed within the current form instead of replaying automatically ([e69757b](https://github.com/kamandbeauty/Ideal/commit/e69757b5179d5ea3d877d8579c768b003e61df4f)). Existing financial reconciliation is retained. Both commits passed the WordPress quality and visual baseline push workflows (four successful runs). These checks are not proof of universal form acceptance.
- [x] Add an atomic acknowledgment for building creation/rename, floor and unit creation/edit, and bulk unit entry. Keep the latest 128 structure acknowledgments per building; only the authenticated manager's own acknowledgment IDs, operation and target are exposed, not actor or payload signatures. Retained IDs for existing-building mutations acknowledge identical requests without reapplying them; reuse with another payload is rejected. Manual recovery from a lost POST response is read-only and requires the exact acknowledgment, not a matching display name. Missing/evicted receipts fail closed. Local browser-mock tests: 6 new recovery cases and 49 existing WordPress/ledger cases passed. Independent checks passed on code revision [896563f](https://github.com/kamandbeauty/Ideal/commit/896563ff759f52d817b7e9611e8a1963c4ae6f77): [PHP quality](https://github.com/kamandbeauty/Ideal/actions/runs/50884197098), [WordPress quality](https://github.com/kamandbeauty/Ideal/actions/runs/50884197022) and [visual baseline](https://github.com/kamandbeauty/Ideal/actions/runs/50884197240). All 185 UI tests passed on the initial revision, as did actual disposable WordPress integration (delayed edit retry, changed-payload rejection, owner isolation, ledger and contact-history preservation) and live-lineage upgrade; the initial PHP lint findings were corrected before all three final workflows succeeded. This is bounded recovery, not unlimited idempotency or recovery across a reload.
- [ ] Implement authorized server-side idempotency and outcome lookup for remaining mutations, including safe manual retry and recovery across reloads. The current fail-closed behavior is an interim safeguard, not complete recovery.
- [ ] Inventory all forms and verify no reload, retained fields/files, offline status below submit, manual retry, processing status, duplicate prevention, ambiguous outcome recovery, server-confirmed success, correct continuation, slow network, mobile and desktop. Include authentication and profile paths and isolated financial fixtures.
- No production deployment or live data changes. Online building-charge payments remain out of scope.

## 0.17.0 — Large-building unit directory and account-card performance (2026-12-21)

- [x] Reproduced the previous 600-unit localized account-card search timeout locally: 6,287 ms (5,000 ms limit). After optimization, the exact unchanged test passed in 864 ms and 957 ms in two local runs.
- [x] Render a maximum of 50 unit cards at once; filter across the complete authorized building, reset paging on new filters, preserve the current page during export, and keep the existing unit/account/edit actions. Index invoices by unit and occupied floor identifiers instead of repeatedly scanning the full lists.
- [x] New 121-unit regression test verifies next/previous boundaries, last-page search, full 110-row filtered XLSX, untouched rendered page, building isolation and zero network writes. Local targeted suites: 51/51 (existing account-card and WordPress UI); 16/16 (final account-card, paging and bank comparison).
- [x] Independent GitHub Actions: code revision [ee34f10](https://github.com/kamandbeauty/Ideal/commit/ee34f1062fddabdec4f95266b0e0e7ca746de05a), [WordPress quality](https://github.com/kamandbeauty/Ideal/actions/runs/50766341032) and [visual baseline](https://github.com/kamandbeauty/Ideal/actions/runs/50766341083) both succeeded. All 179/179 UI tests across 41 test files passed; the formerly failing 600-unit test passed in 481 ms. Real disposable WordPress integration, block manager scope/central receipts/negative petty cash and live-lineage upgrade passed. No test timeout or assertion weakened; no production deployment. Physical-device performance not measured. Next: durable bank reconciliation reports and audited manual corrections. Stage 08 remains partial.

## 0.17.0 — Stage 08 bank statement file import / report (2026-12-21)

- [x] Local CSV/TSV file parsing, bounded input validation, signed toman/rial values and leading-zero references: focused Node checks passed; existing bank-matching smoke passed.
- [x] Generate a local three-sheet Excel reconciliation report (summary, bank rows, ledger rows); generated file opened independently with openpyxl, including numeric negative amounts and text reference zeros.
- [x] Browser acceptance of CSV and first-sheet XLSX import, rejected numeric date/reference cells, stale async reads, scope and export: all five dedicated bank comparison tests passed in both attempts. XLSX uses the same bounded workbook reader as the existing unit/receipt import, with a bank-specific three-column schema and 501-row limit including optional exact template header.
- No server upload, automatic matching writes, financial edits or production deployment. Generic template only; bank-specific statement formats, durable report storage, audited manual reconciliation corrections, real-device and production acceptance remain open. The complete candidate is not release-ready: [quality run 50760347012](https://github.com/kamandbeauty/Ideal/actions/runs/50760347012) passed 177/178 UI tests on both attempts except the existing 600-unit localized account-card search test, which exceeded its five-second test timeout. No assertion was removed or timeout increased. Real disposable WordPress integration and the live-lineage upgrade job passed; [visual run 50760346927](https://github.com/kamandbeauty/Ideal/actions/runs/50760346927) passed. Code revision [3c32088](https://github.com/kamandbeauty/Ideal/commit/3c32088229bce97baddc23ff6a2b9c49dbe1cedc). Next: isolate and optimize the large-list regression before release. Stage 08 remains partial.

## 0.17.0 — verified unified technical acceptance

Code revision [b769998](https://github.com/kamandbeauty/Ideal/commit/b769998e37e34387c44eb5326630379b82a52702): [WordPress quality](https://github.com/kamandbeauty/Ideal/actions/runs/50758046236) and [visual baseline](https://github.com/kamandbeauty/Ideal/actions/runs/50758046081) both succeeded. All 175 UI tests across 41 test files passed (no UI test failures); independent quality checks, actual disposable WordPress isolation, upgrade/restore and HTTP OTP lifecycle (simulated provider), all eight charge methods, block manager scope, signed negative petty cash, central collection, topup and revocation passed. The separate exact 0.16.47 live-lineage migration and synthetic data restore job passed. This closes the unified candidate regression gate, not physical-device acceptance, live provider verification or production approval. Next: review remaining stage 03–06 acceptance on actual devices and complete stage 08/09 reporting and finance gaps; verify a restorable production backup and rollback before any deployment. No live change was made.

### Follow-up test result

Commit 9bab59d: 172/175 UI tests passed (previously 164/175), live-lineage migration and restore passed. Remaining: async announcement refresh fixture, large-list detail navigation, and PDF cancellation test timing. The next commit adds direct detailed-account navigation and waits for the actual asynchronous PDF/refresh operation before testing cancellation/revocation. These tests are not counted as passed until CI completes.

## 0.17.0 — follow-up on the unified release

Baseline 2a765e6: PHP quality and visual workflow passed; actual WordPress migration from 0.16.47 and integration/restore, eight charging methods and scoped block manager lifecycle passed. UI: 164/175 passed; 11 failures. This patch preserves access-denial HTTP status even when a proxy returns non-JSON, indexes unit/floor lookups per workspace, reconnects the unit-specific independent receipt filter, and reconciles legacy UI test routes with the separate detailed statement and receipt history screens without removing financial assertions. Local syntax, Jalali date, finance export, recurring UI, dashboard and login checks passed; full CI pending. Production remains unchanged.

## 0.17.0 integration candidate — December 21, 2026

**Not production-ready or deployed.** Integrates overlapping plugin files from the 0.16.47 live lineage and the 0.16.9 emerald redesign. Candidate includes the scoped block manager ledger, central receipt account, manager-authorized petty cash replenishment and negative balances, plus live Persian date, recurring and charge-policy functionality. JavaScript syntax and scoped negative-balance UI smoke passed locally. Independent CI, financial regression, conflicting legacy test contract reconciliation, migration from 0.16.47 and backup/restore must pass before release. No completion percentages are upgraded on this basis.

First candidate CI: package verification passed, PHP quality failed (274 errors and 33 warnings, predominantly formatting), visual regression failed on expense form success. Corrected the obsolete form feedback reference and verified local Gregorian/Persian financial-export and date display regressions. The separate migration job succeeded from exact deployed source revision 6ed9733b (0.16.47): synthetic building, ledger and private image snapshots matched after upgrade and restore (GitHub Actions run 50707112799). Second UI run: 156 passed, 19 failed of 175; no completion credit for failing contracts. Applied independently generated PHP formatting patch and corrected remaining fixture assertions; pending retest. The first real WordPress run preserved building, financial and private image records from 0.16.8 through upgrade and restore, and passed privacy and multiple authenticated HTTP checks; the later charge-method fixture failed because it omitted the new required settings step. Updated the fixture to assert that refusal and save each formula before preview. Optimized direct-receipt search with an indexed option cache. Third candidate (f579de8) passed actual WordPress REST/HTTP smoke, OTP lifecycle with simulated provider, block manager scoped access, central collection, negative petty cash, top-up and revocation, both migration checks and the visual workflow. Standalone analysis still failed; the PHPCS re-run at 94b0f3a found zero errors and three warnings; documented the necessary atomic database commit and standalone calendar encoder exceptions. Corrected further UI routing, confirmed save context, search Enter and report period consistency; validation is pending. Re-run all independent checks; no production release authorized until green. 

The live lineage roadmap remains available on `feat/apartano-wordpress-parity-20261214`; conflicting test expectations are retained in that branch history, not counted as passed.

# Stage 5 — Block manager (development candidate)

- [x] Verify block manager workflow in disposable WordPress and Chromium mobile/desktop viewport tests (candidate `95951e8`, all three GitHub Actions workflows succeeded).
- [ ] Verify the integrated release candidate against the live-version lineage and perform production acceptance after a safe upgrade.
- Candidate source: primary building manager (or central administrator) registers a named block and assigns/revokes an existing account. The scope resolves only to units with the exact registered block label. Only one block per account per building is supported at present.
- Block manager reads their own units and invoice balances, registers receipts to the main building fund, expenses to their own petty cash, and requests topups. No charge issuance, unit edits, other-block access, or topup permission is granted. Only a building manager may transfer funds from the main fund to block petty cash. A request creates no cash entry.
- Expenses may exceed the petty cash balance; the balance remains signed, shown in red when negative, with the minus sign to the left of the Persian digits. The same ledger records every action with actor and timestamp; the manager can inspect the audit and topup requests on the units page. Private expense images use the authenticated attachment route.
- First CI candidate: syntax, PHPStan, existing UI suite, visual baseline, sandbox upgrade/restore passed; WPCS and an obsolete HTTP expectation (unassigned block role now returns 403 rather than 400) required corrections. Scoped UI rendering test passed locally. Re-run the full suite on the corrected commit.
- Verified on commit 491f249: disposable WordPress HTTP scope, denied foreign invoice, denied unauthorized operations, signed petty cash, main fund receipt, duplicate request, topup request without cash movement, topup and revocation. Existing 147 UI tests, module UI smoke, PHPStan and existing visual baseline passed. WPCS remained open; corrected candidate adds specific Chromium offline/RTL test, private image and co-manager topup regression. Corrected candidate `95951e8`: all three Actions workflows passed, including 147 UI tests, zero WPCS errors/warnings, zero PHPStan errors, real disposable WordPress HTTP (private expense image, co-manager topup, duplicate rejection and revocation), and 390/1440 Chromium offline and RTL tests with an isolated API fixture. Real iOS/Android device tests and production verification remain open.
- Deployment blocker discovered: live plugin is 0.16.47 from `feat/apartano-wordpress-parity-20261214` (`6ed9733b`), not the 0.16.9 redesign candidate. GitHub compare shows divergent history (77 live-only and 138 candidate-only commits); a three-way trial on overlapping source files found 67 conflict regions (57 in JS). Do not overwrite the live plugin; reconcile both lineages, verify upgrades from 0.16.47, back up live site and deploy a tested release only.

# آپارتانو | مدیریت آپارتمان

Brand domain `apartano.ir`.

Selected logo: the owner-provided green building with balconies and a tree, paired with the Persian آپارتانو wordmark, APARTANO and the domain. Use the full artwork for brand pages and the building mark alone for launcher and PWA icons.

## برنامهٔ اجرایی تکمیل آپارتانو

شاخهٔ توسعه `feat/apartano-emerald-redesign` در مخزن `kamandbeauty/Ideal` است. این بخش ترتیب اجرای کارها را تعیین می‌کند. فهرست تطبیق با آپارتمانا و شناسه‌های A تا F و R در ادامهٔ فایل، جزئیات و سابقهٔ پذیرش‌اند. تیک‌های قدیمی به‌تنهایی وضعیت امروز را نشان نمی‌دهند.

### پذیرش تکمیلی مراحل ۰۳ و ۰۴ — ۲۰۲۶-۱۲-۲۰

[نسخهٔ 6fc743d](https://github.com/kamandbeauty/Ideal/commit/6fc743de220cbffff03f154b64d9b25da147a5ca) در [آزمون وردپرس](https://github.com/kamandbeauty/Ideal/actions/runs/50664031052) با ۱۴۷ تست رابط در ۳۷ فایل و صفر خطا و هشدار WPCS موفق شد. [آزمون تصویری](https://github.com/kamandbeauty/Ideal/actions/runs/50664031049) نیز موفق است.

- ۰۳: در انتخاب ساختمان با یک نقش شناخته‌شده، نمای همان نقش صریحاً درخواست می‌شود. در پایان نشست (۴۰۱)، زمینهٔ حساب برنامه و دادهٔ نمایش داده‌شده پاک می‌شود. خروج آفلاین انجام نمی‌شود و پیام روشن دارد؛ خطای سرور حفظ می‌شود. آزمون Chromium در عرض ۳۹۰ و ۱۴۴۰ شامل درخواست OTP، حفظ کد هنگام قطع اتصال، رد کد نادرست، ورود موفق و خروج دستی پس از اتصال موفق بود. چرخهٔ HTTP واقعی در وردپرس ایزوله نیز با ارائه‌دهندهٔ شبیه‌سازی‌شده پاس شد. ارسال واقعی سرویس بله، دستگاه واقعی و پذیرش نقش مدیر بلوک هنوز باز است.
- ۰۴: دکمهٔ به‌روزرسانی داشبورد فقط خواندن مجاز را انجام می‌دهد، دادهٔ قبلی هنگام آفلاین باقی می‌ماند و تازه‌شدن فقط پس از پاسخ معتبر اعلام می‌شود. در لغو دسترسی نقش، داشبورد و دادهٔ قبلی پاک می‌شوند. مسیرهای فعالیت‌ها تکمیل و برچسب‌هایشان از ناوبری اصلی متمایز شدند. آزمون مرورگر بازخوانی، تغییر مانده و لغو دسترسی در عرض‌های ۳۲۰، ۳۹۰، ۷۶۸ و ۱۴۴۰ بدون سرریز موفق شد. آزمون بارگذاری محلی با Chrome، شبکهٔ ۴۰۰ کیلوبیت بر ثانیه، تأخیر ۶۰۰ میلی‌ثانیه و حالت صرفه‌جویی داده حدود ۵٫۵۵ ثانیه گزارش کرد؛ این اندازه‌گیری سرور زنده نیست. پذیرش همه مسیرها روی دستگاه فیزیکی و عملکرد سرور تولید باز است.
- هیچ تغییری در سایت زنده انجام نشد. مراحل ۰۳ و ۰۴ تا پذیرش موارد باز، تکمیل قطعی اعلام نمی‌شوند.

### وضعیت قبلی مراحل ۰۳ تا ۰۶ — ۲۰۲۶-۱۲-۲۰

[نسخهٔ 3824414](https://github.com/kamandbeauty/Ideal/commit/3824414520f85468e5d0574e3f6fa8050a340139) در [آزمون وردپرس](https://github.com/kamandbeauty/Ideal/actions/runs/50662940532) با ۱۴۶ تست رابط موفق، صفر خطا و هشدار WPCS و [آزمون مرورگر](https://github.com/kamandbeauty/Ideal/actions/runs/50662940654) تأیید شد. این گزارش بر وضعیت‌های قدیمی‌تر پایین فایل مقدم است.

- ۰۳ — شمارش معکوس یک‌دقیقه‌ای درخواست مجدد، حفظ اطلاعات دعوت و بازگشت تمرکز آزموده شد. ارائه‌دهندهٔ بله در آزمایش شبیه‌سازی شده است.
- ۰۴ — بازهٔ نمودار در بازگشت از جزئیات حفظ می‌شود. در تقویم، فهرست مقصد رویداد و تفکیک چک‌ها و اسناد مالی بین مدیر و اهالی آزموده شد. آزمون لمسی روی گوشی واقعی باز است.
- ۰۵ — تغییر مالک و ساکن در وردپرس ایزوله، محدودیت تغییر دوباره در همان روز، پذیرش دعوت، لغو دسترسی قبلی، محرمانگی سوابق و حفظ اسناد هر دو دوره برای مدیر تأیید شد. تاریخ شروع دورهٔ نخست فقط در دادهٔ آزمایشی عقب برده شد. اجرای دسترسی مدیر بلوک طبق تصمیم زیر باز است.
- ۰۶ — پذیرش فنی چرخهٔ مالی در محیط آزمایشی انجام شد. پس از صدور ۴۰۰، تخفیف ۴۰، دریافت ۱۰۰، پیش‌دریافت ۹۰ و تخصیص ۶۰، بدهی ۲۰۰، اعتبار باقی‌مانده ۳۰ و صندوق ۱۹۰ بود. برگشت پیش‌دریافت مصرف‌شده رد شد. چهار سند معکوس به ترتیب، بدهی را به ۴۰۰ و صندوق و اعتبار را به صفر بازگرداندند. برگشت تکراری هر سند رد شد.

### تصمیم تأییدشدهٔ مالک محصول برای مدیر بلوک و نظارت مدیر اصلی ساختمان

مدل دسترسی تصویب شده و پیاده‌سازی و آزمون جداسازی بلوک‌ها باقی مانده است. نقش مدیر بلوک فعلاً فعال نیست. «مدیر کل» در این تصمیم مدیر اصلی همان ساختمان است. سطح مدیرکل وردپرس مستقل باقی می‌ماند.

- مدیر بلوک همهٔ عملیات روزمرهٔ بلوک خود را انجام دهد. دامنه شامل واحدها و تغییر سکونت، تماس‌های مجاز، دعوت، صدور شارژ، دریافت، هزینه، اسناد اصلاحی، تعمیرات، اعلانات، مشاعات و خروجی‌های همان بلوک است.
- مدیر اصلی همهٔ بلوک‌ها را ببیند و واگذاری یا لغو نقش، جابه‌جایی واحد بین بلوک‌ها، تنظیمات کل ساختمان، صندوق مشترک و انتقال بین بلوک‌ها را کنترل کند. هزینهٔ مشترک را مدیر بلوک پیشنهاد دهد و مدیر اصلی تأیید کند.
- پیش‌نیاز فنی، شناسهٔ پایدار بلوک و مالکیت مشخص منابع و صندوق‌هاست. نام متنی بلوک روی واحد برای کنترل مجوز کافی نیست. سرور در هر خواندن، نوشتن، عملیات گروهی، گزارش یا دریافت پیوست محدوده را کنترل کند. دادهٔ بدون بلوک یا مشترک به‌طور پیش‌فرض به اختیار مدیر بلوک درنیاید. مدیر بلوک به فهرست هم‌مدیران سراسری اضافه نشود.
- گزارش تغییرات برای مدیر اصلی شامل زمان شمسی تهران، عامل، بلوک، نوع عملیات، شناسهٔ سند، مقادیر تغییرکردهٔ قبل و بعد و دلیل اصلاح باشد. اطلاعات محرمانه و محتوای پیوست‌ها در گزارش کپی نشوند. ثبت سابقه همراه با عملیات در یک تراکنش انجام شود. برای اسناد مالی از سند اصلاحی یا معکوس استفاده شود. مدیر بلوک نتواند سابقه را پاک یا ویرایش کند.
- پذیرش با دو بلوک هم‌شماره، حساب‌های متفاوت، تغییر نام بلوک، درخواست مستقیم، لغو دسترسی در نشست باز، جلوگیری از افشای داده بین بلوک‌ها و تطبیق گزارش مدیر اصلی با دفتر انجام شود.

### بررسی قبلی مراحل ۰۳ تا ۰۶ — ۲۰۲۶-۱۲-۲۰

[نسخهٔ آزموده‌شده](https://github.com/kamandbeauty/Ideal/commit/a88530951bc96bf9410bf164a0a36cb8fdaa377e) در [آزمون وردپرس](https://github.com/kamandbeauty/Ideal/actions/runs/50661585531) با ۱۴۴ تست موفق در ۳۷ فایل، صفر خطا و هشدار WPCS و ارتقا و بازیابی آزمایشی پذیرفته شد. [آزمون تصویری](https://github.com/kamandbeauty/Ideal/actions/runs/50661585534) داشبورد را در عرض ۳۲۰، ۳۹۰، ۷۶۸ و ۱۴۴۰ بدون سرریز گزارش کرد. [بررسی PHP](https://github.com/kamandbeauty/Ideal/actions/runs/50661398808) برای آخرین تغییر PHP موفق بود.

- ۰۳ — درخواست مجدد کد با حفظ شماره و اطلاعات دعوت یا ثبت‌نام و بازگشت تمرکز به کد. چرخهٔ ورود در وردپرس با سرویس شبیه‌سازی‌شده آزموده شد. تحویل واقعی در بله و آزمون گوشی باز است.
- ۰۴ — نمودار ماهانه با بازه‌های ۱، ۳، ۶، ۱۲ ماه و تمام ماه‌های دارای گردش به همراه ماه جاری. بازه‌ها، جزئیات ماه و جمع‌ها آزموده شدند. پذیرش تمام میانبرها و رویدادهای تقویم برای نقش‌های مختلف روی دستگاه واقعی باز است.
- ۰۵ — تغییر مدیر اصلی در پنل مدیرکل با تأیید صریح، کنترل مدیر و نسخهٔ قبلی و نگهداری ۵۰ تغییر آخر. وردپرس آزمایشی درخواست قدیمی یا تأییدنشده را رد کرد و دسترسی مدیریتی قبلی لغو شد. سابقه در نمای مدیر ساختمان منتشر نمی‌شود. مجوز مدیر بلوک تا تعیین دامنهٔ اختیارات و آزمون جداسازی فعال نشده است. آزمون کامل تعویض دورهٔ سکونت باز است.
- ۰۶ — اعتبارسنجی یکسان نرخ و مبلغ ویرایش‌شده، نمایش عنوان، روش و نقش در پیش‌نمایش. آزمون REST هر هشت روش، معافیت واحد خالی، پیش‌نمایش بدون ثبت، حذف مبلغ صفر، نگهداری مبلغ محاسبه‌شدهٔ ۴۲۰ پس از ویرایش به ۴۰۰ و رد ارسال تکراری موفق بود. تطبیق سرتاسری اصلاحات، دریافت جزئی، تخصیص اعتبار و سند معکوس با دفتر در یک چرخه هنوز باز است.

سایت زنده تغییری نکرده است. گزارش‌های تاریخ‌دار بعدی در این فایل سوابق قبلی هستند.

**نقطهٔ شروع** — در [نسخهٔ مبنا](https://github.com/kamandbeauty/Ideal/commit/73a7a2e6c6b875d3aa47942b7d92182878de9949) منوی گروهی و کارت حساب واحد پیاده شده‌اند. [آزمون مبنا](https://github.com/kamandbeauty/Ideal/actions/runs/49838512664) شامل ۱۱۱ تست رابط موفق و ارتقا و بازیابی روی وردپرس آزمایشی است. PHPCS با ۱۱۹ هشدار و صفر خطا مانع سبزشدن CI است. تطبیق بصری، صحت همهٔ گردش‌های مالی و آمادگی انتشار عمومی هنوز تأیید نشده‌اند.

**وضعیت جاری — ۲۰۲۶-۱۲-۱۷:** مرحلهٔ ۰۱ (مبنای تصویری و کنترل کیفیت فنی) پذیرفته شد. مرحلهٔ ۰۲ (نمونهٔ کارت حساب و اجزای مشترک) در پذیرش فنی و مرورگر پذیرفته شد؛ در ادامه قابلیت‌های مراحل ۰۳ تا ۰۶ تا حدود ثبت مستقل و گردش دوره‌ای پیش رفته‌اند (جزئیات و موارد باز در گزارش‌های پایین)؛ مرحلهٔ ۰۷ (دریافت گروهی Excel و ثبت مستقل پرداخت هزینه‌ای به اهالی) در دامنهٔ فعلی از نظر فنی پذیرفته شد؛ گام بعد مرحلهٔ ۰۸، یادآوری روزانه چک و «دیگر نپرس» است. آزمون لمسی روی گوشی واقعی و پذیرش نهایی انتشار در مرحلهٔ ۱۲ بازند.

### پیشرفت مرحلهٔ ۰۸ — یادآوری روزانهٔ چک (۲۰۲۶-۱۲-۲۰)

- داشبورد مدیر در ورود یا بازگشت به صفحهٔ خانه، سررسید امروز و چک‌های سررسیدگذشتهٔ تعیین‌تکلیف‌نشده را بر اساس تاریخ تهران نشان می‌دهد؛ چک آینده، وصول‌شده، برگشتی یا تاریخ نامعتبر در شمارش نیست. دکمهٔ مشاهده، همان صفحهٔ مدیریت چک را باز می‌کند.
- «امروز یادآوری نکن» تا تغییر روز تهران و «دیگر نپرس» تا فعال‌سازی مجدد در صفحهٔ چک‌ها عمل می‌کنند. تنظیم فقط در مرورگر همان مدیر/ساختمان ذخیره می‌شود؛ کلید نام‌فضای غیرمحرمانه از پاسخ مجاز سرور ساخته می‌شود. در مهمان و مرورگر بدون امکان ذخیره، تنظیم موقت است. هیچ سند، مبلغ، شناسهٔ چک یا دادهٔ مالی در localStorage ذخیره نمی‌شود؛ دکمه‌های یادآوری هیچ POST یا تغییر دادهٔ مالی ایجاد نمی‌کنند. این قابلیت اعلان پس‌زمینه یا SMS نیست.
- بررسی محلی Node برای فیلتر وضعیت، نیمه‌شب تهران، تفکیک ساختمان/حساب، بازفعال‌سازی، مهمان و ذخیره‌گاه غیرقابل‌دسترسی موفق شد؛ تست رابط jsdom افزوده شده است. [CI نخست](https://github.com/kamandbeauty/Ideal/actions/runs/50602073956) با ۱۳۵/۱۳۵ تست رابط و PHPStan بدون خطا، وردپرس و بازیابی موفق، اما ۷ هشدار چیدمان PHPCS و نبود شبیه‌ساز wp_hash در آزمون مستقل روبه‌رو شد. [آزمون تصویری](https://github.com/kamandbeauty/Ideal/actions/runs/50602073957) در چهار عرض موفق بود. قالب‌بندی و شبیه‌ساز هش اصلاح شدند؛ [PHP quality](https://github.com/kamandbeauty/Ideal/actions/runs/50602495858) و [WordPress quality](https://github.com/kamandbeauty/Ideal/actions/runs/50602495845) برای نسخهٔ 7639c84 موفق‌اند. دستگاه واقعی باز است. نسخهٔ زنده تغییر نکرد و مرحلهٔ ۰۸ تا تطبیق کامل حساب‌های صندوق/بانک و پذیرش‌های باقی‌مانده باز است.

### پیشرفت مرحلهٔ ۰۸ — مقایسهٔ گردش بانک و دفتر صندوق (۲۰۲۶-۱۲-۲۰)

- تطبیق ماندهٔ موجود حفظ شده است. مدیر از صندوق‌ها، یک صندوق بانکی و بازهٔ شمسی را انتخاب می‌کند و سه ستون گردش بانک (تاریخ، مبلغ علامت‌دار، رهگیری) را از Excel کپی می‌کند؛ تومان و ریال با تبدیل دقیق پشتیبانی می‌شوند. سقف ۵۰۰ ردیف بانک و ۱۰۰۰ ردیف دفتر در هر مقایسه، جهت انتقال‌ها و سند معکوس اعمال می‌شوند.
- فقط رهگیری یکتا با تاریخ و مبلغ علامت‌دار یکسان «تطبیق دقیق» است. موارد تکراری، بدون رهگیری و مشابه ولی ناسازگار نیازمند بررسی‌اند؛ ردیف‌های بدون قرینه در هر سمت جداگانه نمایش داده می‌شوند. اختلاف خالص گردش است، نه اختلاف موجودی پایان دوره. ردیف‌های نامعتبر دفتر هشدار دارند.
- مقایسه فقط محلی، بدون POST یا ذخیرهٔ دادهٔ بانکی، حتی در قطع اینترنت با دادهٔ بارگیری‌شده انجام می‌شود. هیچ سند، مانده، تنظیم پرداخت یا دادهٔ سایت تغییر نمی‌کند. تغییر ورودی نتیجهٔ قبلی را پاک می‌کند؛ تعویض صفحه/ساختمان دادهٔ واردشده را دور می‌اندازد. برای نتیجهٔ معتبر گردش کامل و دفتر به‌روز لازم است.
- آزمون محلی مستقل با دادهٔ مصنوعی و کنترل syntax موفق شد؛ تست رابط برای قطع اینترنت، عدم ارسال اطلاعات، حفظ ورودی خطادار، جداسازی صندوق و ساختمان و عدم دسترسی اهالی افزوده شد؛ [CI نخست](https://github.com/kamandbeauty/Ideal/actions/runs/50607233363) شامل ۱۳۷ تست رابط موفق و ارتقا و بازیابی وردپرس موفق است، اما آزمون مستقل ورود/تعرفه در تعیین اولین رخداد input شکست خورد. رخداد پاک‌کردن مقایسه در همان شنوندهٔ موجود ادغام شد و تست مستقل ورود و مقایسه و syntax محلی مجدداً موفق شدند. [مبنای تصویری](https://github.com/kamandbeauty/Ideal/actions/runs/50607233402) موفق است؛ [CI اصلاحیهٔ وردپرس](https://github.com/kamandbeauty/Ideal/actions/runs/50607438395) و [آزمون تصویری اصلاحیه](https://github.com/kamandbeauty/Ideal/actions/runs/50607438106) موفق شدند. تطبیق فایل مستقیم بانک، ذخیرهٔ گزارش و حل مغایرت با سند حسابرسی‌شده، پذیرش دستگاه واقعی و باقی مرحلهٔ ۰۸ بازند.

### بازگشت به مراحل ۰۳، ۰۴ و ۰۵ به درخواست کاربر (۲۰۲۶-۱۲-۲۰)

- ۰۳: مسیر ایجاد ساختمان از انتخابگر چندساختمانی و انصراف بدون نوشتن اضافه شد؛ انتخاب صریح ساختمان و نقش همچنان اجباری است. ارسال واقعی OTP، دستگاه واقعی و تعیین دامنهٔ اختیارات مدیر بلوک بازند؛ نقش بلوک بدون سیاست مجوز مستقل فعال نمی‌شود.
- ۰۴: کارت‌های وضعیت سکونت (دارای ساکن، خالی و نامشخص) مستقیماً به فیلتر هم‌نام فهرست واحدها می‌رسند. نمودار شش ماه شمسی و صفحهٔ جزئیات همان ماه از یک محاسبه مشترک استفاده می‌کنند؛ نقل‌وانتقال بین صندوق‌ها، مانده اولیه و رویدادهای آینده در آن نیستند. گزارش دوره‌های موجود بودجه تغییر نکرده است. خلاصهٔ صورتحساب‌ها نیز مانده، دریافت خالص و اعتبار مصرفی را با محاسبهٔ داشبورد نشان می‌دهد.
- ۰۵: مدیر مجاز نام ساختمان را بدون تغییر شناسه، طبقات، واحدها یا رویدادهای مالی ویرایش می‌کند؛ بررسی سمت سرور شناسه و مجوز همان ساختمان، عضویت و نام قبلی را کنترل می‌کند. بازنویسی نام قدیمی رد می‌شود و تکرار همان تغییر بی‌اثر است. فیلتر وضعیت سکونت هم با تفکیک بلوک، طبقه و جست‌وجو ترکیب می‌شود.
- syntax جاوااسکریپت، تست مستقل دسته‌بندی سکونت، مرز ماه شمسی، حذف انتقال داخلی و آینده، برگشت هزینه و escape نام، آزمون ورود/تعرفه و ۲۸ assertion قبلی داشبورد محلی موفق شدند. سناریوهای جدید رابط و REST واقعی در وردپرس جداگانه اضافه شدند؛ [CI نخست](https://github.com/kamandbeauty/Ideal/actions/runs/50608075973) آزمون واقعی تغییر نام در وردپرس ارتقایافته و بازگردانی‌شده را گذراند؛ ۱۳۷ تست قبلی رابط موفق‌اند، سه تست تازه به‌دلیل نبود شماره سند اجباری در fixture و WPCS یک شرط Yoda ناموفق بودند. نمونه و شرط اصلاح شدند؛ [CI نهایی وردپرس](https://github.com/kamandbeauty/Ideal/actions/runs/50608387411)، [PHP](https://github.com/kamandbeauty/Ideal/actions/runs/50608387426) و [آزمون تصویری](https://github.com/kamandbeauty/Ideal/actions/runs/50608387379) برای 2751754 موفق: ۱۴۱/۱۴۱ تست رابط در ۳۷ فایل، WPCS صفر خطا و هشدار، PHPStan موفق، ارتقا و بازیابی بدون اختلاف، و آزمون واقعی تغییر نام/تفکیک نقش و ساختمان موفق. هیچ انتشار یا تغییر دادهٔ تولید انجام نشد.

- ۰۵: ورود گروهی واحدها مرحلهٔ پیش‌نمایش محلی پیدا کرد. طبقه، تکرار شمارهٔ نرمال‌شده در همان بلوک/طبقه، سقف تعداد، شماره تماس و طول متن کنترل می‌شوند؛ فایل یا متن تا تأیید نهایی به سرور ارسال نمی‌شود. تغییر ورودی پیش‌نمایش را باطل می‌کند؛ ثبت در قطع اینترنت انجام نمی‌شود و پیش‌نمایش و ورودی در فرم باز محفوظ‌اند. مجوز و اعتبارسنجی تراکنشی سرور همچنان برقرار است. تست محلی تکرار داخل فایل و واحد قبلی، طبقهٔ غیرمجاز و بلوک متفاوت پاس شد؛ تست رابط شامل پیش‌نمایش، آفلاین، حفظ ورودی و فقط یک POST پس از تأیید در CI نهایی موفق است.

- ۰۵: ویرایش اطلاعات تماس واحد، تغییرات قبلی و جدید را با زمان ثبت در ۵۰ ویرایش اخیر حفظ می‌کند (فقط مدیر مجاز). این دفترچه مستقل از دورهٔ سکونت و دسترسی است و سوابق مالی را تغییر نمی‌دهد. از جزئیات واحد، دوره‌های همان واحد قابل نمایش و فرم تغییر دوره با واحد انتخاب‌شده باز می‌شود. شارژ ماهانهٔ پیشنهادی اختیاری است؛ فقط با دکمهٔ صریح در صدور شارژ تکی مبلغ را پر می‌کند، با تعویض واحد مبلغ پیشنهادی استفاده‌شده پاک می‌شود و مبلغ دستی متفاوت حفظ می‌شود. صدور گروهی و محاسبهٔ قبلی دست‌نخورده‌اند. آزمون‌های قرارداد PHP، رابط و REST واقعی افزوده شدند؛ [CI وردپرس نخست](https://github.com/kamandbeauty/Ideal/actions/runs/50609042258): ۱۴۲/۱۴۲ تست رابط و آزمون REST واقعی پس از ارتقا و بازیابی موفق، شامل عدم افشای جزئیات واحد به مالک، عدم ثبت تکراری سابقه و حفظ دفتر مالی/دوره‌ها. [آزمون تصویری](https://github.com/kamandbeauty/Ideal/actions/runs/50609042241) موفق؛ [PHP quality](https://github.com/kamandbeauty/Ideal/actions/runs/50609042240) در PHPStan و قراردادهای اجرایی موفق اما چهار ایراد PHPCS دارد. اصلاح قالب‌بندی و گزارش کامل PHPCS در ed0e0b7 انجام شد. [CI نهایی وردپرس](https://github.com/kamandbeauty/Ideal/actions/runs/50609330409)، [PHP](https://github.com/kamandbeauty/Ideal/actions/runs/50609330423) و [آزمون تصویری](https://github.com/kamandbeauty/Ideal/actions/runs/50609330441) هر سه موفق: ۱۴۲/۱۴۲ تست در ۳۷ فایل، صفر خطا و هشدار WPCS، PHPStan و قراردادهای PHP موفق و آزمون واقعی REST شامل تاریخچه، شارژ پیشنهادی، پایداری دفتر مالی و انزوای نقش پس از ارتقا و بازیابی موفق. دستگاه واقعی، خروجی فهرست واحدها و تأیید کامل تغییر دوره و انتقال مدیریت همچنان بازند. نسخهٔ زنده تغییر نکرده است.

- ۰۵: خروجی فهرست واحدها و اهالی برای مدیر از همان فیلترهای صفحه (جست‌وجو، طبقه، بلوک، وضعیت سکونت) و فقط اطلاعات ساختمان جاری ساخته می‌شود. فایل XLSX واقعی با خلاصه تعداد و دادهٔ عددی، و PDF فارسی صفحه‌بندی‌شده به‌صورت محلی تولید می‌شوند؛ نام و موبایل فعلی و شارژ پیشنهادی فقط با انتخاب صریح مدیر درج می‌شوند. داده‌های دوره‌های قبلی، شناسه‌های داخلی و اسناد مالی خارج از خروجی‌اند؛ شماره واحد و موبایل متن‌اند و نام‌های شبیه فرمول به‌صورت متن امن صادر می‌شوند. فیلتر بدون نتیجه خروجی ندارد؛ در PDF بسیار حجیم باید فیلتر محدودتر یا Excel انتخاب شود. تست محلی syntax، مدل فیلتر، بازشدن فایل واقعی Excel با openpyxl و کنترل نوع سلول/صفر/موبایل موفق شدند. سناریوی دانلود واقعی PDF و XLSX در مرورگر CI و کنترل نقش در آزمون رابط افزوده شد؛ [آزمون تصویری نخست](https://github.com/kamandbeauty/Ideal/actions/runs/50610159426) دانلود واقعی XLSX و PDF را در ۳۹۰ و ۱۴۴۰ پیکسل آفلاین، حفظ صفر و موبایل، متن امن فرمول، انتخاب صریح تماس، فیلتر و عدم دسترسی مالک تأیید کرد؛ overflow صفر بود. [CI وردپرس نخست](https://github.com/kamandbeauty/Ideal/actions/runs/50610159367) ۱۴۲ از ۱۴۳ تست و WPCS صفر خطا و هشدار داشت؛ تست قدیمی عضویت منقضی به‌دلیل افزودن دومین اعلان status مبهم شد. برچسب مستقل وضعیت عضویت و وضعیت خروجی و آزمون فعال‌بودن خروجی فقط خواندنی اصلاح شد. [CI نهایی وردپرس](https://github.com/kamandbeauty/Ideal/actions/runs/50610414469) برای c77a2ea با ۱۴۳/۱۴۳ تست رابط در ۳۷ فایل، WPCS صفر خطا و هشدار و ارتقا و بازیابی وردپرس موفق شد. [آزمون تصویری نهایی](https://github.com/kamandbeauty/Ideal/actions/runs/50610414497) نیز موفق بود. فایل PDF نمونه از artifact آزمون اول با PyMuPDF باز و صفحه A4 فارسی و تصاویر موبایل/دسکتاپ بررسی شدند؛ XLSX همان آزمون با openpyxl باز شد. PDF با سازوکار تصویری موجود ساخته می‌شود (متن قابل انتخاب نیست)؛ Excel برای تحلیل و ویرایش داده‌هاست. مرحلهٔ ۰۵ برای انتقال مدیریت و مجوز مدیر بلوک و پذیرش دستگاه واقعی هنوز باز است. سایت زنده دست‌نخورده است.

### طراحی گرافیکی فایل‌های چاپی به درخواست کاربر (۲۰۲۶-۱۲-۲۰)

- ۰۹: موتور مشترک PDF با سربرگ آپارتانو و پالت سبز کم‌مصرف، عنوان و نوار بخش، جدول RTL با سلول‌های شکسته‌شونده و تکرار سرستون در صفحات بعد، کادر شمارنده‌های فهرست واحدها و تأکید مانده در صورتحساب/کارت حساب بازطراحی شد. برای گزارش‌های بیش از هشت ستون، تمام مقادیر با نام فیلد در رکوردهای خوانا حفظ می‌شوند؛ جدول‌های عریض فشرده و ناخوانا نمی‌شوند. قالب حرارتی ۸۰ میلی‌متری سیاه‌وسفید، QR و اندازهٔ صفحه را حفظ می‌کند. محل مهر و امضا در A4 صرفاً جایگاه خالی است؛ امضا/مهر واقعی ساخته یا آپلود نمی‌شود. چاپ مرورگری صورتحساب، گزارش و کارت حساب نیز سربرگ و جدول هماهنگ دارد. منطق مالی/مجوزها و داده‌های خروجی Excel تغییر نکرده‌اند. PDF همچنان تصویری و مناسب چاپ است و متن قابل انتخاب ندارد.
- آزمون محلی syntax و شبیه‌ساز کنترل محدوده ترسیم، ۵۰۰ واحد همراه تماس/شارژ، تکرار عنوان جدول و آخرین رکورد در ۵۸ صفحه، ابعاد A4/حرارتی، حفظ مبلغ/QR/محل امضا و ساخت PDF موفق شدند. سناریوهای جدید دانلود واقعی صورتحساب A4 و حرارتی و گزارش چندصفحه‌ای و کنترل بیرون‌زدگی متن به مرورگر CI اضافه شدند؛ هنوز باید نتیجهٔ CI تأیید شود. نسخهٔ زنده تغییر نکرد.

### مسیر اجرا و معیار پایان هر مرحله

هر بار اولین کار باز با پیش‌نیاز آماده انتخاب شود. در صورت مانع، علت و شاهد ثبت شود و اولین کار مستقل جلو برود. تغییرات مالی، دسترسی و دادهٔ کاربران با دادهٔ مصنوعی در محیط جداگانه آزموده شوند. قبل از تغییر، سر شاخه و گزارش آخر بررسی و بعد از تغییر، نتیجه در همین فایل ثبت شود.

| مرحله | خروجی قابل تحویل | وابستگی | آزمون پذیرش |
| --- | --- | --- | --- |
| ۰۱ | مبنای تصویری و فهرست ایرادها | نسخهٔ مبنا | ثبت تصویر و مسیر بازتولید برای ورود، داشبورد و کارت حساب در موبایل و دسکتاپ، دسته‌بندی خطاهای CI |
| ۰۲ | کتابخانهٔ اجزای رابط و کارت حساب نمونه | ۰۱ | اجرای سناریوهای کارت حساب پایین صفحه، تأیید تصویری نمونه و گذر تست‌های قبلی |
| ۰۳ | ورود، انتخاب نقش و ساختمان، پروفایل و دمو | ۰۲، A2–A3 | ورود، انقضا، دعوت و لغو، تغییر ساختمان و خروج بدون نمایش دادهٔ حساب قبلی، صفر نوشتن مهمان |
| ۰۴ | داشبورد مدیر و اهالی و تقویم | ۰۲، ۰۳ | عدد هر کارت با گزارش مقصد یکسان باشد. نمودار، روزهای رویداد و میانبرها با نقش درست باز شوند |
| ۰۵ | ساختمان، بلوک، طبقه، واحد، مدیران و سکونت | ۰۳، A4 | ورود تکی و گروهی و Excel، کنترل ردیف تکراری، تفکیک شماره‌های یکسان، انتقال مدیریت و عدم افشای سوابق ساکن قبلی |
| ۰۶ | شارژ و صورتحساب، پیش‌دریافت و رسید | ۰۵، R10، R17، R30 | هشت روش، واحد خالی، مبلغ صفر، ریز اصلاحات، دریافت جزئی، ثبت تکراری و سند معکوس با تطبیق دفتر |
| ۰۷ | دریافت گروهی از Excel و پرداخت مستقل به اهالی | ۰۵، ۰۶ | قالب، اعتبارسنجی، پیش‌نمایش، جمع، تأیید مدیر، جلوگیری از ثبت ناقص یا تکراری، ثبت دریافت‌کننده و مرجع سند |
| ۰۸ | صندوق، بانک، چک، کنتور، بودجه و اسناد دوره‌ای | ۰۶، C1–C3 | مانده ابتدا به‌اضافه ورودی منهای خروجی برابر مانده پایان. انتقال داخلی جمع کل را تغییر ندهد. یادآوری چک روزانه با «دیگر نپرس» آزموده شود |
| ۰۹ | ده گزارش مدیر و کارت حساب قابل چاپ | ۰۷، ۰۸، C4 | جمع و تعداد ردیفِ فیلترشده در صفحه، PDF و Excel برابر باشد. فایل واقعی باز و چاپ A4 و حرارتی بررسی شود |
| ۱۰ | تعمیرات، رزرو، مشاعات، اموال، پیام‌ها و نظرسنجی | ۰۳، ۰۵ و برای صدور هزینه ۰۶ | هم‌زمانی رزرو، لغو، حریم پیام، یک رأی در هر واحد و تفکیک دسترسی کارکنان با REST و رابط |
| ۱۱ | اشتراک، تعرفه، اعتبار پیامک و پنل مدیرکل | ۰۳، B1–B2، R20، R24 | آزمون مرز تعداد واحدها، تمدید و انقضا، تفکیک اعتبار و درآمد، ثبت هزینه فقط با نتیجهٔ معتبر سرویس |
| ۱۲ | پذیرش وب‌اپ و انتشار کنترل‌شده | ۰۱ تا ۱۱ در دامنهٔ مصوب نسخه، A1، F1 | قبولی کنترل‌های انتشار پایین، نسخه و بستهٔ مشخص، گزارش بازیابی و مجوز همان نسخه |
| ۱۳ | اندروید بومی و خرید عضویت پولکی | قراردادهای پایدار ۰۳ و ۱۱، F2 | APK و AAB امضاشده، نصب و ارتقا روی دستگاه، اعتبارسنجی سمت سرور و جلوگیری از مصرف دوبارهٔ توکن |
| ۱۴ | توسعه‌های بعدی و اتصال‌های بیرونی | مشخصات و دسترسی آزمایشی هر سرویس | پرداخت آنلاین شارژ در نسخهٔ بعد، اتصال POS، محک، اکسس‌کنترل و قبوض هرکدام با آزمون و تصمیم انتشار مستقل |

مسیرهای ۰۵ و ۱۰ پس از آماده‌شدن پیش‌نیاز خود می‌توانند جداگانه پیش بروند. برای خرید آنلاین عضویت، مسیر پولکی به مرحلهٔ ۱۳ وابسته است. ارسال واقعی، فعال‌سازی درگاه و تغییر دادهٔ تولید جزو آزمون‌ها نیستند.

### دستور طراحی رابط و تجربهٔ کاربر

- **هویت بصری** — سبز تیره #003F2E، سبز اصلی #006C40، تأکید #009B50، زمینه #F4F7F9 و سطح سفید. فونت محلی وزیرمتن، راست‌به‌چپ، رقم فارسی، تومان و تاریخ شمسی به وقت تهران. رنگ به‌تنهایی حامل وضعیت نباشد. نشان و لوگوی خود آپارتانو در جای مناسب استفاده شوند.
- **ابعاد و اجزا** — فاصله‌ها بر پایهٔ ۴ و ۸ پیکسل، هدف لمسی حداقل ۴۴ پیکسل، کنتراست متن عادی حداقل ۴٫۵ به ۱، فوکوس واضح، ترتیب تب منطقی و برچسب قابل خواندن با صفحه‌خوان. اجزای مشترک شامل دکمه، ورودی مبلغ، تاریخ‌گزین، نوار فیلتر، برچسب وضعیت، جدول، کارت، پنجرهٔ تأیید و اعلان نتیجه‌اند.
- **گرافیک** — تصویر ساختمان برای خوش‌آمد، گاوصندوق برای مانده، آیکون‌های خطی هماهنگ و نمودار با راهنمای متنی و جدول جایگزین. تصاویر WebP یا AVIF با ابعاد ثابت و متن جایگزین مناسب. حرکت کوتاه و سازگار با کاهش حرکت سیستم. ارقام و عملیات اصلی همیشه خوانا بمانند.
- **موبایل** — هدر فشرده، انتخاب ساختمان، منوی گروهی و پنج میانبر پایین متناسب با نقش. فرم مرحله‌ای و پنل پایین برای فیلتر. عملیات اصلی در دسترس شست. جداول عریض به کارت خلاصه و جزئیات تبدیل شوند. نوار پایین روی دکمهٔ ذخیره یا آخرین ردیف قرار نگیرد.
- **دسکتاپ** — منوی راست جمع‌شونده، مسیر صفحه و نام ساختمان در هدر، شبکهٔ ۱۲ ستونی، نوار عملیات اصلی بالای فهرست، فیلتر و خروجی هم‌جوار جدول. جست‌وجو، بازگشت از جزئیات با حفظ فیلترها و صفحه‌بندی برای فهرست‌های بزرگ.
- **رفتار همهٔ صفحه‌ها** — حالت بارگذاری، خالی، خطا، قطع اتصال، تلاش دوباره، فقط‌خواندنی، موفقیت و فقدان مجوز طراحی و تست شود. ورودی در خطای قابل بازیابی حفظ شود. وضعیت نامشخص تراکنش قبل از ارسال دوباره با سرور بررسی شود. متن تأیید مالی شامل مبلغ، واحد، نقش و صندوق باشد.

### اولین بستهٔ کاری — کارت حساب واحد

- [x] **۰۱٫۱** — از شاخهٔ جاری با دادهٔ دمو برای عرض‌های ۳۲۰، ۳۹۰، ۷۶۸ و ۱۴۴۰ پیکسل تصویر ورود، داشبورد و کارت حساب تهیه و خطاهای چیدمان، دسترسی و کارایی را با مسیر بازتولید ثبت کن. دادهٔ خصوصی در تصویر نباشد.
- [x] **۰۱٫۲** — ۱۱۹ هشدار PHPCS را با گزارش تازه تطبیق بده. برحسب نوع و فایل دسته‌بندی و در تغییرات کوچک رفع کن. خطای مالی، افشای اطلاعات یا از دست رفتن داده مانع انتشار است. برای سبزشدن CI قواعد را غیرفعال نکن.
- [x] **۰۲٫۱** — نمونهٔ واقعی کارت حساب با انتخاب جست‌وجوپذیر بلوک، طبقه و واحد، دورهٔ سکونت، تاریخ برش، تفکیک مالک و ساکن، جمع بدهی و اعتبار، و ریز گردش شامل تاریخ، سند، شرح، بدهکار، بستانکار و ماندهٔ سطری. اقدامات ثبت دریافت، بررسی رسید و چاپ با مجوز درست.
- [x] **۰۲٫۲** — دادهٔ پذیرش شامل دو ساختمان، واحدهای هم‌شماره، حساب بدون گردش، ساکن قبلی، پیش‌پرداخت، برگشت سند و رسید معلق باشد. برای شارژ ۱۲۰ هزار تومانی و دریافت ۳۰ هزار تومانی، مانده قبل از تأیید ۱۲۰ هزار و بعد از تأیید ۹۰ هزار تومان باشد. تغییر واحد تمام ردیف‌های قبلی را پاک کند.
- [x] **۰۲٫۳** — عکس قبل و بعد در هر چهار عرض، تست صفحه‌کلید، تغییر نقش، تغییر ساختمان و تست گردش واقعی وردپرس ثبت شود. پس از تأیید نمونه، الگو در فرم‌ها و گزارش‌های بعدی استفاده شود.

### پیشرفت مرحلهٔ ۰۲

- در [3485fca](https://github.com/kamandbeauty/Ideal/commit/3485fca050ea40acd6db5713867d20e0afd84735) ظاهر فرم‌ها، فیلترها، دکمه‌های عملیات، فوکوس و کارت‌ها یکپارچه شد. [آزمون Chrome](https://github.com/kamandbeauty/Ideal/actions/runs/49843543921) اکنون ۲۰ تصویر شامل دریافت و پرداخت و فرم هزینه را ثبت می‌کند. در دو صفحهٔ جدید سرریز افقی سند و کنترل بررسی‌شدهٔ کوتاه‌تر از ۴۴ پیکسل ثبت نشد. [۱۱۱ تست رابط و ارتقا و بازیابی](https://github.com/kamandbeauty/Ideal/actions/runs/49843543654) موفق بودند. PHPCS همچنان ۱۱۹ هشدار دارد. ارزیابی دستی گرافیک و کارایی فهرست بلند اسناد باز است.

- در `45f5ed8` گردش سطری هر نقش و دوره، در `b43debf` جست‌وجوی واحد و فیلتر شمسی گردش با ماندهٔ ابتدا و پایان، و در `59b5440` اصلاح رویداد ورودی ثبت شد. خلاصهٔ حساب کل دوره را نشان می‌دهد. [۱۱۱ تست رابط، ورود و بازیابی](https://github.com/kamandbeauty/Ideal/actions/runs/49842192986) و [نمایش در چهار عرض](https://github.com/kamandbeauty/Ideal/actions/runs/49842193088) موفق بودند. PHPCS هنوز ۱۱۹ هشدار دارد. خروجی کارت حساب، انتخاب دورهٔ سکونت و تأیید دستی بازند.

### گزارش مرحلهٔ ۰۱

- [x] مبنای خودکار در [کامیت 18d7901](https://github.com/kamandbeauty/Ideal/commit/18d79013d0491946fb20d2e75c96a4f52569245a) ثبت شد. [۱۲ تصویر و گزارش اجرا](https://github.com/kamandbeauty/Ideal/actions/runs/49840361425) از ورود، داشبورد مهمان و کارت حساب اولین واحد اولین ساختمان در Chrome با چهار عرض ثبت شد. در این نمونه‌ها صفحه از عرض نمایشگر بیرون نزد و کنترل قابل مشاهده با ارتفاع کمتر از ۴۴ پیکسل در گروه‌های بررسی‌شده گزارش نشد. بررسی دستی گرافیک، فوکوس و دستگاه واقعی باز است.
- [x] دسته‌بندی [۱۱۹ هشدار مبنا](https://github.com/kamandbeauty/Ideal/actions/runs/49838512664) انجام شد. ۶۱ پرس‌وجوی مستقیم، ۵۱ هشدار کش، ۴ فراخوانی JSON، یک تغییر طرح دیتابیس، یک هشدار چیدمان و یک بررسی nonce. توزیع در فایل‌های PHP به ترتیب تعداد: ideal-core (۵۸)، plans (۱۸)، accounts (۱۶)، payments (۱۵)، community و privacy (هرکدام ۴)، attachments (۲)، messages و rentals (هرکدام ۱). ابتدا زمینهٔ درخواست nonce و سپس عملیات پایگاه‌داده بررسی شود. تغییر کش باید با حفظ تازگی مانده‌ها و جداسازی دسترسی آزموده شود.

### پیشرفت مراحل ۰۲ تا ۰۵ — ۲۰۲۶-۱۲-۱۶

- [تغییرات رابط](https://github.com/kamandbeauty/Ideal/commit/27a6a942c97013ed555669b553f421bb73d31b67) شامل وضعیت حساب دورهٔ سکونت، نقش و تعداد واحدهای در دسترس، میانبر کارت حساب مدیر و جست‌وجوی واحد با فیلتر بلوک و طبقه است.
- [اصلاح فیلتر](https://github.com/kamandbeauty/Ideal/commit/19de21f1bea8b80204e36993dcc6a35fdd75bd66) پس از شکست تست دمو، طبقات بدون واحد در دسترس را حذف کرد. تفکیک شمارهٔ یکسان با ارقام فارسی و بدون درخواست اضافه آزموده شد.
- [آزمون تصویری](https://github.com/kamandbeauty/Ideal/actions/runs/49845080701) در عرض‌های ۳۲۰، ۳۹۰، ۷۶۸ و ۱۴۴۰ موفق بود. [کیفیت وردپرس](https://github.com/kamandbeauty/Ideal/actions/runs/49845080436) با وجود موفقیت ۱۱۲ تست و ارتقا و بازیابی، به دلیل ۱۱۹ هشدار PHPCS با صفر خطا مردود است.
- مراحل باز می‌مانند. بررسی دستی دستگاه، دعوت و تغییر نقش، تطبیق اعداد داشبورد و تقویم با گزارش، ورود گروهی و انتقال مدیریت هنوز نیاز به تأیید دارند. انتشار انجام نشد.

### کنترل کیفیت وردپرس — ۲۰۲۶-۱۲-۱۶

[اصلاح JSON و قالب‌بندی](https://github.com/kamandbeauty/Ideal/commit/10032b2bd013328cb62ff601b7808bba46885ab1) و [تکمیل آزمون واحد](https://github.com/kamandbeauty/Ideal/commit/9b59f3e03f3dc4ba999a9a6fd615ae65b4c35613) هشدارها را از ۱۱۹ به ۱۱۴ رساند. [آزمون وردپرس](https://github.com/kamandbeauty/Ideal/actions/runs/49847736786) شامل ۱۱۲ تست رابط، جزئیات واحد، تفکیک ساختمان‌ها و ارتقا و بازیابی موفق بود. PHPCS هنوز ۱۱۳ هشدار پایگاه داده و یک هشدار بررسی nonce دارد. [تحلیل مستقل PHP](https://github.com/kamandbeauty/Ideal/actions/runs/49847737023) نیز مردود است. انتشار مسدود است.

### ایمنی صف حریم خصوصی — ۲۰۲۶-۱۲-۱۶

- [اعتبارسنجی صفحه‌بندی و کنترل دسترسی](https://github.com/kamandbeauty/Ideal/commit/e790fef750ec070b46e9a2c2eb45d310c46d99a8): ورودی آرایه‌ای رد می‌شود و حد بالای شمارهٔ صفحه از سرریز offset جلوگیری می‌کند. خواندن GET صرفاً صفحه را انتخاب می‌کند و پس از احراز دسترسی مدیر انجام می‌شود؛ استثنای محدود PHPCS برای همین ورودی خواندنی مستند شده است. عملیات تغییر وضعیت همچنان نیازمند manage_options و nonce اختصاصی درخواست است.
- [اصلاح شبیه‌سازهای آزمون](https://github.com/kamandbeauty/Ideal/commit/b54a9dcbfaf35e2f2b7f75229c8bb59f08f59cc6) و [اجرای نهایی تست وردپرس](https://github.com/kamandbeauty/Ideal/actions/runs/49894053337): آزمون صف حریم خصوصی، درخواست بدون مجوز، کلید نامعتبر، nonce مفقود و وابسته به درخواست دیگر، بررسی مجاز و تکرار آن موفق بود. هر ۱۱۲ تست رابط، تفکیک ساختمان، نقش‌ها، تاریخ شمسی و ارتقا و بازیابی نیز موفق بودند.
- [تحلیل PHP](https://github.com/kamandbeauty/Ideal/actions/runs/49894053619) از ۴۵ خطا به ۳۲ خطا کاهش یافت. PHPCS از ۱۱۴ هشدار به ۱۱۳ هشدار (همگی مربوط به پایگاه داده) با صفر خطا رسید. [آزمون تصویری تغییر کد](https://github.com/kamandbeauty/Ideal/actions/runs/49893568695) موفق بود.
- گام بعد: اصلاح خطاهای باقیماندهٔ تحلیل PHP و بررسی جداگانهٔ عملیات پایگاه داده، به‌ویژه در مسیرهای مالی و تفکیک ساختمان‌ها. انتشار زنده هنوز مجاز و تأیید نشده است.

### تحلیل مستقل PHP و آزمون حریم خصوصی روی وردپرس واقعی — ۲۰۲۶-۱۲-۱۷

- [اصلاح محیط‌های تحلیل](https://github.com/kamandbeauty/Ideal/commit/8ff94219f31f4676122516bff13bd764e9207c58) کد افزونه و آزمون‌های یکپارچهٔ واقعی وردپرس را با پیکربندی اصلی و هر آزمون مستقل را جدا از شبیه‌سازهای دیگر، با PHPStan سطح ۵ تحلیل می‌کند. کنترل PHPCS همهٔ فایل‌های PHP و بررسی نحوی حفظ شده‌اند. هیچ قاعدهٔ PHPStan کنار گذاشته نشده است؛ ابزارها از فایل قفل وابستگی موجود نصب می‌شوند.
- [اصلاح شبیه‌سازها و مقایسهٔ کامل داده](https://github.com/kamandbeauty/Ideal/commit/f5d46b405a4280ef91e63838e70628ca5bbe7907) و [تأیید نوع خطا](https://github.com/kamandbeauty/Ideal/commit/5b81df49c2125b50d51a2b9f89cb3453e87bea45) پس از اجرای مجدد، تحلیل کد افزونه، آزمون‌های یکپارچه و هر ۲۱ آزمون مستقل را به صفر خطا رساندند. [گزارش PHP](https://github.com/kamandbeauty/Ideal/actions/runs/49904517480) دارای ۲۲ نتیجهٔ بدون خطای PHPStan است؛ کل گردش CI به‌دلیل PHPCS هنوز مردود است.
- [گزارش کیفیت وردپرس](https://github.com/kamandbeauty/Ideal/actions/runs/49904517606): هر ۱۱۲ تست رابط، نقش‌ها، تفکیک ساختمان، تاریخ شمسی، ارتقا و بازیابی و ۷ کنترل مسیر حریم خصوصی روی وردپرس آزمایشی بازیابی‌شده موفق‌اند. PHPCS افزونه ۰ خطا و ۱۱۳ هشدار پایگاه‌داده دارد. بررسی سراسری فایل‌های PHP شامل آزمون‌ها ۱۱۴۶ خطا و ۲۷۰ هشدار PHPCS گزارش می‌کند؛ ۱۱۴۶ خطا در فایل‌های آزمون‌اند. افزودن شبیه‌سازها و بررسی‌های جدید، موارد نگارشی آن فایل‌ها را افزایش داد و باید در کار بعد اصلاح شود. این اعداد با گزارش افزونه یا PHPStan یکی نیستند.
- **وضعیت مراحل:** ۱۴ مرحله در نقشه وجود دارد. ۱۲ مرحلهٔ وب‌اپ تا پذیرش و انتشار کنترل‌شده هنوز باز یا در حال اجرا هستند؛ ۱۳ اندروید بومی و ۱۴ توسعه‌های بعدی نیز به پیش‌نیازهای خود وابسته‌اند. گام اول تکمیل استاندارد نگارش آزمون‌ها و بررسی جداگانهٔ هشدارهای پایگاه‌داده است. انتشار و تغییر دادهٔ تولید انجام نشد.

### تکمیل مرحلهٔ ۰۱ و شروع مرحلهٔ ۰۲ — ۲۰۲۶-۱۲-۱۷

**مرحلهٔ ۰۱: پذیرفته از نظر معیارهای فنی و مبنای خودکار.**

- [پیش‌نمایش مستقل فرمت آزمون‌ها](https://github.com/kamandbeauty/Ideal/actions/runs/49915714836) و [کامیت بازبینی اولیه](https://github.com/kamandbeauty/Ideal/commit/b07f52a90268b0a394e947f1ec82a0db7b78fcbb) موارد اصلاح مکانیکی را بدون تغییر قواعد عمومی اعمال کردند. دسترسی مستقیم به جداول اختصاصی، قفل‌ها، تراکنش‌ها و ارتقای طرح پایگاه‌داده موردی بررسی شد؛ توضیح و استثنای PHPCS فقط روی فراخوانی مربوط ثبت شد تا کش به ماندهٔ مالی، قفل یا مجوز جاری لطمه نزند. عملیات SQL و منطق مالی تغییر نکردند. در آزمون‌های مستقل، استثناهای محدود برای شبیه‌سازهای وردپرس و خروجی CLI مستند شدند.
- [اصلاح نهایی آزمون‌ها و ساختار شبیه‌سازها](https://github.com/kamandbeauty/Ideal/commit/184981d581cefeca23f311315ede9e132523f0e0)، [کنترل سراسری PHP](https://github.com/kamandbeauty/Ideal/actions/runs/49917565276)، [کنترل واقعی وردپرس](https://github.com/kamandbeauty/Ideal/actions/runs/49917565709) و [مبنای تصویری چهار عرض](https://github.com/kamandbeauty/Ideal/actions/runs/49917565187) همگی موفق‌اند. PHPCS افزونه صفر خطا و صفر هشدار و PHPCS سراسری نیز موفق است. تحلیل PHPStan کد و ۲۱ آزمون مستقل موفق؛ ۱۱۲ تست رابط، جداسازی داده، تاریخ شمسی، دمو، ارتقا، بازیابی، پیوست خصوصی و حریم خصوصی موفق. قواعد عمومی غیرفعال نشده‌اند. نسخه یا دادهٔ تولید تغییر نکرد.
- معیار تصویری مبنا با ثبت صفحه‌های ورود، ساختمان، داشبورد و کارت حساب در چهار عرض تکمیل شد. پذیرش دستی طراحی، دستگاه واقعی و کارایی دادهٔ حجیم همچنان در مراحل ۰۲ و ۱۲ بررسی می‌شود.

**مرحلهٔ ۰۲: در این نقطه در حال اجرا بود (پذیرش بعدی در گزارش پایین).**

- [فیلتر بلوک و طبقهٔ کارت حساب](https://github.com/kamandbeauty/Ideal/commit/e7051ae65085a67e7765d3364fe691833c57f1c4) فقط طبقات دارای واحد در دسترس را ارائه می‌دهد. جست‌وجو با ارقام فارسی و نام، فیلترها را هنگام انتخاب واحد حفظ می‌کند و تعویض ساختمان آن‌ها را بازنشانی می‌کند. عنوان نام فعلی و تاریخ پایان دوره‌های قبلی روشن‌تر شدند. منطق حسابداری، API، مجوزها و ثبت دستی رسید بدون تغییر باقی ماندند.
- [۱۱۳ تست رابط و کیفیت وردپرس](https://github.com/kamandbeauty/Ideal/actions/runs/49918305948) و [تصاویر مرحلهٔ ۰۲ در چهار عرض](https://github.com/kamandbeauty/Ideal/actions/runs/49918305875) موفق‌اند. آزمون تازه واحدهای هم‌شماره، پیش‌پرداخت مصرف‌شده، برگشت دریافت، دورهٔ قدیمی و جدید، رسید معلق بدون کاهش بدهی، تعویض ساختمان و پاک‌شدن حساب قبلی را پوشش داد. PHPCS همچنان صفر خطا و صفر هشدار است.
- در این نقطه پذیرش دستی بصری، صفحه‌کلید و صحت PDF/Excel باز بودند؛ نتیجهٔ جدید در گزارش بعدی درج شده است.

### کنترل‌های تحویل و انتشار

| کنترل | مدرک لازم برای بستن کار |
| --- | --- |
| تغییر کد | شناسهٔ کامیت، تست مرتبط، نتیجهٔ CI، ایرادهای باز و مسیر بازتولید |
| رابط و گرافیک | تصویر موبایل و دسکتاپ، حالت‌های خالی و خطا، بدون بریدگی متن، آزمون صفحه‌کلید و دستگاه واقعی برای پذیرش نهایی |
| مالی و دسترسی | آزمون مجاز و غیرمجاز از UI و REST، مبلغ و تعداد سند قبل و بعد، هم‌زمانی و تکرار، تفکیک نقش و ساختمان |
| کیفیت و سرعت | بررسی PHP و JavaScript، PHPStan، PHPCS، ساخت PWA، سلامت ZIP، ثبت زمان بارگذاری و واکنش در دادهٔ حجیم و مقایسه با مبنا |
| انتشار | کنترل نسخهٔ واقعاً نصب‌شده، بکاپ کامل، آزمون بازیابی مستقل شامل پیوست، برنامهٔ بازگشت، تأیید نسخه و کنترل سلامت پس از انتشار |

**ثبت پیشرفت** — برای هر مرحله تاریخ، وضعیت «باز / در حال اجرا / مسدود / آزموده / پذیرفته»، لینک کامیت، گزارش آزمون و مانع بعدی درج شود. پذیرش و انتشار دو وضعیت جدا هستند. اگر سر شاخه تغییر کرد، آزمون مربوط روی نسخهٔ جدید تکرار شود.

## سابقهٔ تصمیم‌ها و آزمون‌ها

[جزئیات دامنهٔ اولیه](https://github.com/kamandbeauty/Ideal/blob/3ffaecef0bf76ac4226da5e54e2fc34a3dfa11d8/ROADMAP.md)

### تکمیل پذیرش فنی مرحلهٔ ۰۲ و شروع مرحلهٔ ۰۳ — ۲۰۲۶-۱۲-۱۷

- [اصلاح کارت حساب](https://github.com/kamandbeauty/Ideal/commit/fa8522b390fb765d435a8c134c0e4e2e271ecdd1): جلوگیری از نمایش ردیف‌های خارج از بازه در چیدمان کارت موبایل، فوکوس متضاد روی انتخاب‌گر سبز، گرید فشردهٔ دسکتاپ، عنوان خروجی از حساب واقعی بازشده و علامت نمونهٔ فاقد اعتبار مالی. خروجی موازی یا خارج از دورهٔ پنهان اجرا نمی‌شود.
- [آزمون مرورگر و فایل‌های واقعی](https://github.com/kamandbeauty/Ideal/actions/runs/49920185442) در عرض‌های ۳۲۰، ۳۹۰، ۷۶۸ و ۱۴۴۰ قبول شد؛ ۳۶ تصویر، ۴ PDF و ۴ XLSX ذخیره شدند. با ورود شمسی و صفحه‌کلید، دورهٔ قدیمی و اسناد خارج از بازه مخفی ماندند. ماندهٔ ابتدا ۱۲۰٬۰۰۰، دریافت ۳۰٬۰۰۰ و ماندهٔ انتها ۹۰٬۰۰۰ تومان در چاپ، Excel و دادهٔ ترسیم PDF برابر بود. همهٔ XLSXها مستقلاً با openpyxl باز شدند و سلول‌های مبلغ عددی بودند؛ PDF نمونه با PyMuPDF باز و صفحهٔ A4 دستی بررسی شد.
- [کیفیت وردپرس مرحلهٔ ۰۲](https://github.com/kamandbeauty/Ideal/actions/runs/49920185427) موفق: ۱۱۳ تست، PHPCS صفر خطا و هشدار، PHPStan، وردپرس ایزوله، رسید معلق بدون کاهش مانده و دریافت تاییدشدهٔ ۳۰٬۰۰۰، تفکیک ساختمان‌ها و نقش‌ها، ارتقا و بازیابی بدون اختلاف. در مرور تصاویر قبلی و جدید، سرریز افقی سند در چهار عرض مشاهده نشد. آزمون دستگاه لمسی واقعی و پذیرش نهایی رابط، کارایی فهرست حجیم و PDF جدولی کامل‌تر در مراحل ۰۹ و ۱۲ باقی است.
- **مرحلهٔ ۰۳ — در حال اجرا:** [اصلاح زمینهٔ کاربر و ساختمان](https://github.com/kamandbeauty/Ideal/commit/085d4641eaa2e190e6c9fbd31eaa123a0283660d) با اولویت پاک‌کردن دادهٔ قبلی: در بازخوانی، اگر ساختمان حذف/دسترسی لغو شود صفحه به ساختمان دیگری خودکار منتقل نمی‌شود؛ کاربر ساختمان مجاز را خودش انتخاب می‌کند. در تغییر نقش به خانه برمی‌گردد؛ خطای دسترسی ۴۰۱/۴۰۳ زمینهٔ قبلی را پاک می‌کند. ورود/خروج دمو نیز پیش‌نویس و زمینهٔ قبلی را پاک می‌کند؛ ذخیره در دمو همچنان ممنوع است. [آزمون بصری مرحلهٔ ۰۳](https://github.com/kamandbeauty/Ideal/actions/runs/49920354738) موفق.
- [کامیت تکمیل بازخوانی](https://github.com/kamandbeauty/Ideal/commit/d6d40f4606bbc633839e28082d3be4658c237046)، [CI کیفیت وردپرس](https://github.com/kamandbeauty/Ideal/actions/runs/49921058859) و [CI تصویری](https://github.com/kamandbeauty/Ideal/actions/runs/49921058807) موفق شدند: ۱۱۴ تست (۳۴ فایل)، PHPStan و PHPCS صفر خطا/هشدار، آزمون تازهٔ تغییر نقش، حذف دسترسی ساختمان، پاسخ ۴۰۱ و ورود مهمان بدون POST، جداسازی واقعی REST، ارتقا و بازیابی. دو اجرای اولیهٔ آزمون مرحلهٔ ۰۳ به‌ترتیب برای انتظار رندر و آزادسازی وضعیت busy شکست خوردند و در کامیت بالا رفع شدند.
- مرحلهٔ بعد: تکمیل چرخهٔ ورود و خروج/انقضای OTP، دعوت و لغو، پروفایل و آزمون جامع نقش‌های مدیر، مالک، ساکن و کارکنان روی وردپرس ایزوله. انتشار و تغییر دادهٔ تولید مجوز جداگانه می‌خواهند؛ پرداخت آنلاین شارژ همچنان خارج از دامنهٔ این نسخه است.

### پیشرفت مرحلهٔ ۰۳ — آزمون یکپارچهٔ واقعی ورود و دعوت — ۲۰۲۶-۱۲-۱۷

- [آزمون HTTP وردپرس](https://github.com/kamandbeauty/Ideal/commit/cf19bcd84991a1487ed1a2d26137384207366ee7) در CI بر روی وردپرس و پایگاه دادهٔ مجزا، پس از ارتقا و بازیابی، اجرا شد. مسیرهای واقعی REST برای درخواست کد، تأیید، workspace و خروج استفاده شدند. فقط انتقال پیام به بله توسط فایل MU آزمایشی جایگزین شد؛ هیچ سرویس بیرونی فراخوانی نشد. فایل MU و دادهٔ کد خارج از بستهٔ افزونه و فایل عمومی‌اند و پس از تست پاک می‌شوند؛ کدها/نشست‌ها در گزارش چاپ نمی‌شوند.
- پذیرش: ثبت‌نام مدیر، منع درخواست از origin دیگر، کد شش‌رقمی، محدودیت ارسال مجدد، رد کد اشتباه و استفادهٔ مجدد، کوکی Secure/HttpOnly/SameSite=Strict، جداسازی ساختمان جدید، دعوت ساکن، رد شمارهٔ غیرمجاز، پذیرش و رد دعوت مصرف‌شده، محدود شدن ساختمان/واحد عضو و حذف دسترسی نشست قبلی بعد از لغو عضویت. انقضای کد و نشست با جلو بردن وضعیت انقضا در محیط آزمایشی کنترل شدند؛ پنج خطای کد، هر دو مسیر درخواست و تأیید را مسدود کرد. ورود مجدد توکن قبلی را باطل کرد و خروج، کوکی و دسترسی نشست را منقضی کرد.
- [کیفیت وردپرس و چرخهٔ واقعی OTP](https://github.com/kamandbeauty/Ideal/actions/runs/49985399053) و [تحلیل PHP در همهٔ زمینه‌ها](https://github.com/kamandbeauty/Ideal/actions/runs/49985399088) موفق: ۱۱۴/۱۱۴ تست رابط، صفر خطا و هشدار PHPCS، PHPStan بدون خطا، تفکیک ساختمان‌ها و نقش‌ها، ارتقا و بازیابی موفق. نخستین تحلیل PHP به علت دسته‌بندی اشتباه فایل MU در زمینهٔ مستقل شکست خورد؛ با نام‌گذاری درست در مجموعهٔ وردپرس و رعایت قالب WPCS اصلاح شد.
- A2/A3 همچنان کامل نیستند: ارسال واقعی سفیر بله و تجربهٔ گوشی واقعی، دعوت منقضی یا لغوشده پیش از پذیرش، هم‌مدیران و کارکنان، پروفایل و تعویض نقش نیاز به پذیرش تکمیلی دارند. مرحلهٔ ۰۳ در حال اجرا می‌ماند. گام بعد: پروفایل حساب و خروج ایمن رابط با آزمون چندنقشی، سپس باقی‌ماندهٔ پذیرش دعوت. هیچ انتشار یا تغییر دادهٔ تولید انجام نشد.

### پیشرفت مرحلهٔ ۰۳ — تکمیل پروفایل حساب و خروج ایمن — ۲۰۲۶-۱۲-۱۷

- [پیاده‌سازی پروفایل](https://github.com/kamandbeauty/Ideal/commit/eddb1c5ad692c6acd3316da5a952816ab585b341) و [اصلاح استاندارد WPCS](https://github.com/kamandbeauty/Ideal/commit/36636b51b00d5d59da3ab7ae6f8051cd04ae3f49): صفحهٔ مستقل حساب در انتخابگر ساختمان و پنل نقش‌ها در دسترس است. نام قابل ویرایش فقط برای صاحب نشست؛ شمارهٔ ورود تاییدشده فقط خواندنی است. مسیر REST فقط نام را می‌پذیرد، درخواست‌های خارج از origin را رد می‌کند و نقش، ساختمان و اطلاعات مالی را تغییر نمی‌دهد. دمو از دادهٔ ساختگی استفاده می‌کند و هیچ درخواست ذخیره نمی‌فرستد. خروج موفق، نشست سرور و داده‌های خصوصی رابط را پاک می‌کند؛ در خطای سرور نتیجهٔ جعلی موفقیت گزارش نمی‌شود و تلاش مجدد ممکن است.
- [کیفیت وردپرس](https://github.com/kamandbeauty/Ideal/actions/runs/49995511301)، [کیفیت PHP](https://github.com/kamandbeauty/Ideal/actions/runs/49995511316) و [آزمون تصویری](https://github.com/kamandbeauty/Ideal/actions/runs/49995511318) همگی روی کامیت آخر موفق‌اند. ۱۱۶/۱۱۶ تست رابط در ۳۴ فایل، WPCS صفر خطا و هشدار، PHPStan بدون خطا. آزمون واقعی HTTP مالکیت پروفایل، رد درخواست غیرمجاز، ثابت ماندن ساختمان و نقش و شماره، ماندگاری نام پس از ورود و عدم دسترسی پس از خروج را تأیید کرد؛ ارسال OTP همچنان شبیه‌سازی شده است. جداسازی دو ساختمان و نقش‌ها، تاریخ شمسی، ارتقا و بازیابی دادهٔ مالی و پیوست خصوصی بدون اختلاف موفق‌اند. هر چهار عرض ۳۲۰، ۳۹۰، ۷۶۸ و ۱۴۴۰ پیکسل کنترل خودکار بدون سرریز افقی و کنترل تعاملی کوتاه‌تر از حد آزمون را گذراندند. خطای اولیهٔ WPCS مربوط به ترتیب مقایسه بود و در کامیت بالا رفع شد.
- **مرحلهٔ ۰۳ همچنان در حال اجرا:** اولویت بعد پذیرش دعوت منقضی یا لغوشده پیش از پذیرش، سپس کنترل تعویض نقش، هم‌مدیران و کارکنان است. ارسال واقعی OTP و آزمون دستگاه واقعی، پذیرش دستی طراحی و دروازهٔ انتشار (بکاپ/بازگشت واقعی و مجوز همان نسخه) هنوز باز هستند. هیچ انتشار یا تغییر دادهٔ تولید، منطق حسابداری یا پرداخت آنلاین شارژ انجام نشد.

### پیشرفت مرحلهٔ ۰۳ — پذیرش انقضا، لغو و صدور مجدد دعوت — ۲۰۲۶-۱۲-۱۷

- [کامیت آزمون HTTP دعوت‌نامه](https://github.com/kamandbeauty/Ideal/commit/a7de7a7fbbe03d46ca5e1d2dad0b020dfab9bdc6) روی نسخهٔ فعلی، رفتار موجود سرور را با سه حساب ساختگی جدید بررسی می‌کند. دعوت مالک پس از دریافت کد ورود منقضی شد و دعوت ساکن پس از دریافت کد لغو شد؛ در هر دو حالت تأیید با پاسخ ۴۰۳ رد شد، نشست و حساب ایجاد نشد، کد دوباره قابل استفاده نبود و درخواست مجدد برای شمارهٔ ثبت‌نام‌نشده هیچ OTP ارسال نکرد. ثبت‌نام مستقل بعدی نیز هیچ ساختمان یا واحدی را فعال نکرد. صدور دوبارهٔ دعوت، توکن قبلی را باطل کرد و فقط دعوت جدید دسترسی محدود ساکن را فعال کرد. زمان انقضا صرفاً در دادهٔ آزمایشی تغییر داده شد.
- [اجرای موفق کیفیت وردپرس](https://github.com/kamandbeauty/Ideal/actions/runs/49996286961): تمام سناریوهای جدید از مسیر واقعی REST در وردپرس ایزوله موفق، ۱۱۶/۱۱۶ تست رابط در ۳۴ فایل، WPCS صفر خطا و هشدار، بستهٔ نسخهٔ آزمایشی، جداسازی ساختمان و نقش، کنترل‌های شمسی، ارتقا و بازیابی دادهٔ مالی و پیوست بدون اختلاف. سرویس انتقال OTP شبیه‌سازی شد؛ هیچ سرویس بیرونی فراخوانی نشد. تغییر صرفاً در آزمون است و نیازی به تغییر کد افزونه یا دادهٔ تولید نبود.
- **مرحلهٔ ۰۳ در حال اجرا:** اولویت بعد آزمون تعویض نقش و بررسی هم‌مدیران و کارکنان روی وردپرس ایزوله است؛ پذیرش دستگاه واقعی، ارسال واقعی OTP و دروازهٔ انتشار و مجوز نسخه همچنان بازند. پرداخت آنلاین شارژ خارج از محدودهٔ این نسخه است.

### پیشرفت مرحلهٔ ۰۳ — انتخاب نقش و ساختمان مجاز — ۲۰۲۶-۱۲-۱۷

- [پیاده‌سازی انتخابگر](https://github.com/kamandbeauty/Ideal/commit/e1200da9739865788dfc3de134c222659a10a2b2): در انتخاب ساختمان و هدر حساب دارای چند نقش، فیلتر نقش از دادهٔ مجاز workspace ساخته می‌شود (مدیر، مالک، ساکن، حسابدار، نگهبان و تعمیرکار). حساب عضو با چند ساختمان نیز باید صریحاً ساختمان را انتخاب کند. انتخاب نقش و ورود از مسیر آن با GET تازه و حذف زمینهٔ قبلی انجام می‌شود؛ نقش/ساختمان لغوشده باز نمی‌شود و کاربر باید دوباره انتخاب کند. در بازخوانی، تغییر شناسهٔ واحد، دورهٔ سکونت یا نوع نقش کارکنان، حتی اگر برچسب کلی نقش ثابت باشد، موجب بازنشانی به صفحهٔ اصلی می‌شود. هیچ مجوز یا دادهٔ مالی از روی فیلتر محلی ساخته نمی‌شود. در ساختمان چندنقشی، فیلتر نقش فعلاً فقط مسیر ورود به ساختمان را تعیین می‌کند و همهٔ نماهای مجاز همان ساختمان مشترک می‌مانند؛ تفکیک نماهای هم‌زمان در یک ساختمان و مدیر بلوک هنوز نیاز به کار مستقل و آزمون سمت سرور دارد.
- [آزمون تصویری](https://github.com/kamandbeauty/Ideal/actions/runs/50002208162): انتخابگر، فیلتر و رد نقش لغوشده در چهار عرض ۳۲۰، ۳۹۰، ۷۶۸ و ۱۴۴۰ پیکسل؛ ۱۲ تصویر جدید، بدون سرریز افقی یا کنترل کوتاه گزارش‌شده، حفظ فوکوس و فقط GET. آزمون واقعی REST یک حساب با نقش مدیر در ساختمان خودش و نقش ساکن در ساختمان دیگر را بررسی کرد: ثبت طبقه در ساختمان خود مجاز، همان عملیات در ساختمان دیگر ۴۰۳ و workspace بدون تغییر باقی ماند.
- [اصلاح انتظار آزمون رابط](https://github.com/kamandbeauty/Ideal/commit/df5e7d97ce08469ce5611e9fe575b3745bd96b96) و [اجرای نهایی کیفیت وردپرس](https://github.com/kamandbeauty/Ideal/actions/runs/50002533314) موفق: ۱۱۸/۱۱۸ تست در ۳۴ فایل، WPCS صفر خطا و هشدار، PHPStan صفر خطا، تاریخ شمسی، مهمان بدون نوشتن، ساخت PWA، سلامت بسته، چرخهٔ ورود و دعوت، جداسازی نقش/ساختمان، ارتقا و بازیابی دادهٔ مالی و پیوست بدون اختلاف. اجرای اول ۱۱۷/۱۱۸ موفق بود؛ یک تست قبل از رندر دکمهٔ بازخوانی اعلان کلیک می‌کرد، انتظار آن اصلاح شد. کد اصلی بین آزمون تصویری موفق و اجرای نهایی تغییر نکرد.
- **مرحلهٔ ۰۳ در حال اجرا:** اولویت بعد پذیرش هم‌مدیران و کارکنان و طراحی/آزمون نمای اختصاصی نقش‌های هم‌زمان در ساختمان مشترک؛ مدیر بلوک بدون مجوز مستقل فعال نمی‌شود. آزمون دستگاه واقعی، ارسال واقعی OTP (اکنون شبیه‌سازی‌شده) و دروازهٔ انتشار بازند. API، منطق مالی و ثبت دستی رسید دست نخورده و هیچ انتشار یا تغییر دادهٔ تولید انجام نشد.

### پیشرفت مرحلهٔ ۰۳ — پذیرش هم‌مدیر و نقش‌های کارکنان — ۲۰۲۶-۱۲-۱۷

- [کامیت آزمون یکپارچه](https://github.com/kamandbeauty/Ideal/commit/2984d73fcc84f0fbfaeb91058c5c82cb3ddfd2df) روی وردپرس آزمایشی: افزودن هم‌مدیر فقط از مسیر REST پنل مرکزی با nonce معتبر (با احراز کاربر وردپرس در WP-CLI)، رد درخواست بدون nonce و رد افزودن مدیر یا انتقال مدیریت از نشست عادی اپ. هم‌مدیر مجاز توانست طبقه‌ای در همان ساختمان ثبت کند، در ساختمان دیگر نتوانست بنویسد و پس از لغو دسترسی در نشست قبلی نیز هیچ ساختمان/عملیات مجاز دریافت نکرد. دسترسی مدیر اصلی حفظ شد.
- دعوت و پذیرش OTP حسابدار، نگهبان و تعمیرکار با سه حساب ساختگی جدید؛ وضعیت دعوتِ منتظر پذیرش و فعال در فهرست مدیر و نبود فهرست کارکنان در پاسخ کارکنان. حسابدار ماندهٔ صندوق ۳۰٬۰۰۰ و صورتحساب ۱۲۰٬۰۰۰ تومان را فقط‌خواندنی دید؛ رهگیری بانکی، درخواست رسید و تصویر خصوصی حذف شده بودند. همهٔ کارکنان از ثبت دریافت مالی، دسترسی به پیوست رسید و نوشتن در ساختمان دیگر منع شدند.
- تعمیرکار فقط تعمیر واگذارشده و تصویر خصوصی WebP همان تعمیر را دریافت کرد. تعمیر واگذارنشده و ثبت تکمیل غیرمجاز رد شدند. پس از واگذاری مجدد، تصویر و کار از نشست تعمیرکار قبلی حذف شد؛ تعمیرکار جدید یک‌بار تکمیل را ثبت کرد و تکرار پاسخ ۴۰۹ گرفت. نگهبان فقط اطلاعات حداقلی رزرو تأییدشده را دریافت کرد؛ تأیید رزرو توسط نگهبان، ورود رزرو معلق یا روز آینده و ثبت ورود توسط حسابدار رد شدند. برای آزمون ورود امروز، فقط تاریخ یک رزرو ساختگی در دیتابیس ایزوله تنظیم شد؛ ورود مجاز و منع تکرار تأیید شد. لغو هر سه نقش و نقش تعمیرکار دوم در نشست‌های فعال موفق بود.
- [اجرای نهایی کیفیت وردپرس](https://github.com/kamandbeauty/Ideal/actions/runs/50004593456) موفق: ۱۱۸/۱۱۸ تست در ۳۴ فایل، WPCS صفر خطا و هشدار، PHPStan صفر خطا، تاریخ شمسی و مهمان بدون نوشتن، ساخت PWA و سلامت بسته، چرخهٔ ورود و دعوت، جداسازی ساختمان و نقش، ارتقا و بازیابی دادهٔ مالی و پیوست خصوصی بدون اختلاف. در این اجرا فقط آزمون اضافه شد و نیازی به تغییر کد افزونه نبود. OTP با انتقال شبیه‌سازی‌شده و داده‌ها و تصاویر کاملاً ساختگی اجرا شدند.
- **مرحلهٔ ۰۳ در حال اجرا:** اولویت بعد تفکیک و پذیرش نماهای نقش‌های هم‌زمان در یک ساختمان و کنترل مجوز مستقل مدیر بلوک است. پذیرش واقعی OTP، دستگاه فیزیکی، دروازهٔ انتشار و مجوز همان نسخه هنوز بازند. هیچ تغییر دادهٔ تولید، پرداخت آنلاین شارژ یا انتشار انجام نشد.

### پیشرفت مرحلهٔ ۰۳ — تفکیک نماهای نقش در یک ساختمان — ۲۰۲۶-۱۲-۱۷

- [پیاده‌سازی نمای نقش](https://github.com/kamandbeauty/Ideal/commit/4e86a3c1682bc1b8f84cf59563f900dd5edb93e2) و [اصلاح پذیرش و WPCS](https://github.com/kamandbeauty/Ideal/commit/e3368cf16840cf476fc57706634be6c314591956): ساختمان چندنقشی ابتدا انتخاب صریح نقش می‌خواهد. درخواست GET با شناسهٔ ساختمان و نقش و POST با نقش انتخابی از سمت سرور اعتبارسنجی می‌شوند؛ مالک و ساکن گردش صورتحساب، پیام و رسید مربوط را می‌بینند. کارمند تنها نمای متناسب با نقشش را دریافت می‌کند. مدیر در نمای ساکن نمی‌تواند عملیات مدیریتی اجرا کند. لغو نقش انتخاب‌شده حتی در حضور سایر نقش‌ها با ۴۰۳ رد می‌شود؛ رابط زمینهٔ قبلی را حذف می‌کند. نمای محدود موقتی هرگز به‌عنوان دادهٔ اصلی ذخیره نمی‌شود. API‌های بدون انتخاب نقش برای سازگاری موجود همچنان نمای مجاز قبلی را برمی‌گردانند؛ امور مشترک مانند رأی هر واحد و تعمیرات ثبت‌شده به نام حساب/واحد مستقل از تغییر نما حفظ شده‌اند.
- [کیفیت وردپرس](https://github.com/kamandbeauty/Ideal/actions/runs/50007447004)، [PHP](https://github.com/kamandbeauty/Ideal/actions/runs/50007446908) و [Chrome](https://github.com/kamandbeauty/Ideal/actions/runs/50007446909) موفق: ۱۱۹/۱۱۹ تست رابط، صفر خطا/هشدار WPCS، PHPStan بدون خطا، ارتقا و بازیابی بدون اختلاف، و آزمون REST واقعی شامل صورتحساب، پیام، رسید خصوصی، رأی تکراری، کارکنان، مدیر/ساکن و لغو نقش. در چهار عرض ۳۲۰، ۳۹۰، ۷۶۸ و ۱۴۴۰ پیکسل سه تصویر جدید برای هر عرض ثبت شدند. اجرای اولیه به دلیل قالب WPCS، انتظار ناهم‌زمان رابط و فیلد شمارهٔ سند غایب در دادهٔ مصنوعی ناموفق بود؛ این سه مورد در کامیت اصلاحیه رفع شدند. سرویس OTP شبیه‌سازی شد؛ دادهٔ تولید تغییر نکرد.
- مرحلهٔ ۰۳ در انتظار طراحی/پذیرش مدیر بلوک، دستگاه واقعی و ارسال واقعی OTP است. مدیر بلوک نباید بدون مدل مستقل محدودیت بلوک فعال شود.
- **مانع انتشارِ تازه احرازشده:** استعلام احرازشدهٔ فهرست افزونه‌های apartano.ir در ۲۰۲۶-۱۲-۱۷ نشان داد `ideal-core` فعال و نسخهٔ ۰٫۱۶٫۱۱ است، درحالی‌که این شاخه و آزمون بسته هنوز ۰٫۱۶٫۹ را اعلام می‌کنند. نصب مستقیم کاندید ممنوع است: ابتدا باید کد نسخهٔ زنده با شاخه تطبیق داده شود، نسخهٔ بالاتر از ۰٫۱۶٫۱۱ با بستهٔ مشخص و آزمون ارتقا از مبنای واقعی تولید ساخته شود، و پس از بکاپ قابل بازیابی و مجوز همان نسخه نصب صورت گیرد.

### درخواست کاربر — جست‌وجوی واحد و شرح اختیاری فرم دریافت شارژ — ۲۰۲۶-۱۲-۱۷

- [کامیت فرم دریافت صورتحساب](https://github.com/kamandbeauty/Ideal/commit/0786dafcdd18b482b19983c94115e55665fd3712): جست‌وجوی شمارهٔ واحد با ارقام فارسی/عربی/لاتین، بلوک، طبقه و نام مالک یا مستأجر فقط در ساختمان جاری. فهرست صورتحساب‌های باز بر اساس عبارت محدود می‌شود؛ انتخاب نامنطبق پاک می‌شود و بدون صورتحساب باز ثبت انجام نمی‌گیرد. فیلد توضیحات اختیاری («مثلاً بابت شارژ آذرماه») به عنوان سند موجود متصل و در رسید نمایش داده می‌شود. در بازخوانی پاسخ نامشخص، شرح نیز با سند ثبت‌شده تطبیق داده می‌شود. ثبت بدون شرح مجاز است. محاسبهٔ مانده، مجوز، بانک/نقدی و ثبت دستی رسید قبلی تغییر نکردند.
- [کیفیت وردپرس](https://github.com/kamandbeauty/Ideal/actions/runs/50007920570) موفق: ۱۲۰/۱۲۰ تست رابط، صفر خطا و هشدار WPCS، PHPStan، آزمون REST واقعی ماندگاری شرح در دریافت، تفکیک نقش‌ها و ساختمان، تاریخ شمسی، مهمان و ارتقا و بازیابی بدون اختلاف. [نمایش در چهار عرض](https://github.com/kamandbeauty/Ideal/actions/runs/50007920581) موفق؛ تصاویر فرم جدید در هر عرض بدون سرریز یا کنترل کوتاه گزارش‌شده.
- بررسی شاخهٔ توسعهٔ وردپرس `feat/apartano-wordpress-parity-20261214` نشان داد سر آن نسخهٔ ۰٫۱۶٫۴۰ و کامیت `2004e410` است و نسبت به سر شاخهٔ طراحی در زمان مقایسه ۶۲ کامیت جلو و ۸۶ کامیت عقب (تبار مشترک `aa070449`) است. مسیر ثبت مستقل دریافت بدون فاکتور در آن شاخه وجود دارد، نه در همین شاخه؛ ادغام کور یا تنزل نسخهٔ زنده انجام نشد. فرم مستقل در کامیت جداگانهٔ [64d2152](https://github.com/kamandbeauty/Ideal/commit/64d2152db009ed4b62dddc7209e2197b79b14344) اصلاح شد؛ وضعیت پذیرش آن جداگانه در همان شاخه ثبت می‌شود. شاخهٔ توسعه در نقطهٔ مبنای مقایسه CI قرمز (۱۲ خطا و ۱۳۸ هشدار WPCS و خطاهای PHPStan) داشت. این مانع و اختلاف نسخهٔ زنده باید پیش از بستهٔ انتشار رفع شوند.

### همگرایی شاخه‌ها — دریافت مستقل از واحد (مرحلهٔ ۰۶) — ۲۰۲۶-۱۲-۱۷

- شاخهٔ بازطراحی از شاخهٔ توسعهٔ قابلیت‌ها جدا شده است؛ این تغییر فقط ثبت دریافت مستقل را با حفظ مسیر قبلی دریافت متصل به صورتحساب منتقل می‌کند. مبلغ، واحد و نقش، صندوق و روش بانکی/نقدی/کارت‌خوان مشخص می‌شوند؛ شرح، رهگیری و تصویر اختیاری‌اند. وجه به اعتبار حساب همان دوره و صندوق اضافه می‌شود و بدهی صورتحساب تا تخصیص پیش‌پرداخت دست نمی‌خورد.
- نمایش در دریافت و پرداخت، گردش صندوق، کارت حساب و خروجی فیلترشده؛ مجوز ثبت صرفاً مدیر، تصویر خصوصی صرفاً مدیر. شناسهٔ ثبت و رهگیری غیرخالی یکتا هستند. جست‌وجو در ساختمان فعال انجام می‌شود و حالت مهمان بدون ثبت سمت سرور حفظ شده است.
- [کامیت پیاده‌سازی](https://github.com/kamandbeauty/Ideal/commit/1a7106d5b5583ddff3b0e9cdb40b435ad23d10a0)؛ [CI وردپرس](https://github.com/kamandbeauty/Ideal/actions/runs/50010441961) شامل ۱۲۱ تست رابط در ۳۴ فایل، ۲۳ آزمون تاریخ شمسی و بازگردانی دادهٔ واقعی ایزوله موفق شد. سناریوی تازهٔ HTTP ثبت مستقل، منع تکرار، تفکیک نقش و تصویر خصوصی نیز موفق شد. [CI تصویری](https://github.com/kamandbeauty/Ideal/actions/runs/50010442008) در چهار عرض موفق بود. [تحلیل PHP](https://github.com/kamandbeauty/Ideal/actions/runs/50010441877) تمامی آزمون‌های اجرایی و PHPStan را با موفقیت گذراند اما یک هشدار قالب‌بندی PHPCS در آزمون تازه داشت؛ قالب‌بندی بدون تغییر منطق در [ae91d79](https://github.com/kamandbeauty/Ideal/commit/ae91d797bfd47e41b570ecc2b34781b157aaf003) اصلاح شد. [CI نهایی PHP](https://github.com/kamandbeauty/Ideal/actions/runs/50010845389) با PHPCS و PHPStan بدون خطا/هشدار و [CI نهایی وردپرس](https://github.com/kamandbeauty/Ideal/actions/runs/50010845391) با ۱۲۱ از ۱۲۱ تست رابط، ارتقا، بازگردانی و سناریوی HTTP موفق شدند. آزمون بصری مربوط به کامیت کد رابط است؛ در کامیت اصلاح فقط آزمون PHP و مستند تغییر کردند. هیچ فعال‌سازی درگاه، انتشار زنده یا تغییر دادهٔ تولید انجام نشده است. همگرایی باقی قابلیت‌ها، پذیرش دستگاه واقعی، مدیر بلوک، OTP واقعی و دروازهٔ انتشار همچنان بازند. گام بعد: گردش تاریخ‌دار و خروجی کامل پیش‌دریافت‌های مستقل در کارت حساب بدون صورتحساب، سپس دریافت گروهی Excel و پرداخت مستقل بر اساس مرحلهٔ ۰۷. نمایش تاریخچهٔ پیش‌دریافت در کارت حساب در این اجرا برقرار شد؛ خروجی گردش کامل بدون صورتحساب هنوز تأیید نشده است.

### درخواست کاربر — حفظ فرم ثبت هزینه هنگام قطع اینترنت — ۲۰۲۶-۱۲-۱۷

- در فرم هزینه، کلیک هنگام آفلاین بودن به هیچ درخواست ثبت یا خواندن سرور منجر نمی‌شود؛ پیام عادی و قابل دسترس «اینترنت قطع است. هزینه هنوز ثبت نشده است ... لطفاً دوباره سعی کنید» در همان فرم نمایش داده می‌شود. مبلغ، عنوان/شرح، صندوق، دسته و پیوست انتخابی در فرم باز حفظ می‌شوند؛ پس از اتصال، ثبت خودکار انجام نمی‌شود.
- اگر ارتباط حین ارسال قطع شود، ممکن است سرور ثبت کرده باشد. وضعیت تا تأیید نامشخص می‌ماند؛ تلاش مجدد دستی همان شناسه را استفاده می‌کند و پیشگیری از ثبت دوباره و کنترل دسترسی سمت سرور حفظ شده‌اند. خطای واقعی اعتبارسنجی/مجوز با پیام اتصال اشتباه گرفته نمی‌شود. اطلاعات مالی در ذخیره‌گاه دائمی مرورگر نوشته نمی‌شوند؛ محدودهٔ این درخواست فرم باز است، نه بستن یا بازخوانی کامل صفحه.
- تست‌های محلی رابط و بازیابی ثبت (۳۸ از ۳۸) موفق بودند. سناریوی مرورگر با آفلاین واقعی Chrome در چهار عرض و دروازهٔ CI در حال بررسی است. انتشار یا تغییر دادهٔ تولید انجام نشد.

### درخواست کاربر — تجربهٔ پویا و سبک فرم‌ها روی اینترنت ضعیف — ۲۰۲۶-۱۲-۱۷

- الگوی مشترک فرم‌های ثبت و عملیات: پیام وضعیت دقیقاً بعد از دکمه، بدون رفرش و بدون پاک‌شدن مبلغ/شرح/فیلدها هنگام آفلاین بودن. قبل از ارسال در حالت آفلاین هیچ درخواست سرور انجام نمی‌شود؛ اتصال مجدد باعث POST خودکار نمی‌شود. بازخورد در جریان ثبت، خطای اتصال و موفقیت سبز با متن غیرمبهم، اعلان دسترس‌پذیر و حرکت سبک CSS (با احترام به reduced-motion) پیاده شده است.
- ثبت قطعی پس از تأیید سرور با وضعیت سبز همراه می‌شود و مسیر اصلی صفحه حفظ می‌شود. اگر خواندن اطلاعات بعد از ثبت قطعی قطع شود، فرم و مقادیر حفظ و دکمهٔ «ادامه» فقط خواندن را تکرار می‌کند؛ نوشتن دوباره ممنوع است. در قطع وسط ارسال، نتیجهٔ نامشخص اعلام می‌شود؛ محافظت شناسهٔ ثبت اسناد مالی به قوت خود باقی است. اطلاعات فرم در حافظهٔ همان صفحه‌اند، نه حافظهٔ دائمی مرورگر؛ خروج/بازخوانی کامل صفحه مستقل است.
- فرم و بازخورد با JavaScript/CSS موجود، بدون کتابخانه و دارایی خارجی جدید و بدون درخواست اضافهٔ دوره‌ای ساخته شده‌اند. کندی پاسخ باعث ثبت مجدد یا جابه‌جایی فرم نمی‌شود؛ خواندن بعد از ثبت هم‌زمان با نمایش پیام سبز آغاز می‌شود، نه بعد از تأخیر نمایشی. مسیر پیش‌نمایش و OTP موفقیت متناسب دارند و هیچ پرداخت آنلاین شارژ فعال نشده است.
- پذیرش نسخهٔ پیشین فقط فرم هزینه: [CI تصویری](https://github.com/kamandbeauty/Ideal/actions/runs/50012254551)، [CI وردپرس](https://github.com/kamandbeauty/Ideal/actions/runs/50012254445) موفق.
- تست محلی ۴۴ از ۴۴ در ۵ فایل (ورود، مبلغ، QR، فرم‌های عمومی و بازیابی) و آزمون مستقل ورود موفق بودند. تست رسید با پاسخ معوق، جلوگیری از ثبت دوم، پیام زیر دکمه و ادامه پس از قطع خواندن تأیید شد. [CI اول](https://github.com/kamandbeauty/Ideal/actions/runs/50041975813) با ۱۲۵ تست رابط، PHPCS/PHPStan و ارتقا و بازیابی موفق بود اما آزمون مستقل QR که تابع را بیرون از برنامه اجرا می‌کند، به‌دلیل نبود سه تابع بازخورد در شبیه‌ساز شکست خورد. آزمون مستقل با کنترل شروع/پاک‌شدن وضعیت در [کامیت اصلاح](https://github.com/kamandbeauty/Ideal/commit/da43a3e91d306e55a8edc55b83a3d8108ee53a85) اصلاح و محلی موفق شد. [CI نهایی وردپرس](https://github.com/kamandbeauty/Ideal/actions/runs/50042300964) موفق شد: ۱۲۵ تست رابط، آزمون QR، تحلیل PHP، ارتقا و بازیابی، جداسازی ساختمان و نقش‌ها. فایل رابط و آزمون تصویری از [کامیت پیاده‌سازی](https://github.com/kamandbeauty/Ideal/commit/5c6114b0f27d713801ab85d377eefe445b4c2b0b) تغییر نکرده‌اند. [CI مرورگر](https://github.com/kamandbeauty/Ideal/actions/runs/50041975734) در هر چهار عرض موفق شد. اندازهٔ فشردهٔ JS/CSS حدود ۱٫۷ کیلوبایت افزایش یافت؛ سرعت انتقال واقعی سایت هنوز اندازه‌گیری نشده است.
- **دروازهٔ عملکرد (باز):** بررسی مستقل حجم انتقال اولیه و زمان تعامل در شبکهٔ کند (هدف آزمایشی ۴۰۰ kbps/۴۰۰ ms RTT)، بارگذاری تنبل دارایی‌های غیرضروری، فشرده‌سازی تصویر و کش فقط دارایی عمومی، صفحه‌بندی خواندن دفترهای بزرگ و محدودیت پاسخ API با حفظ تفکیک نقش و ساختمان. تست روی گوشی واقعی و شبکهٔ ضعیف هنوز لازم است. هیچ دادهٔ مالی/خصوصی در کش آفلاین جدید ذخیره نشود.

## بررسی دروازهٔ انتشار ۰٫۱۶٫۹ · ۲۰۲۶-۱۲-۱۶

- مبنای محلی `683ab02` شامل نمایش تاریخ مالی شمسی (`9933e4f`) و انتخاب ساختمان (`f8166b4`) است. فایل اصلی افزونه روی شاخهٔ گیت‌هاب در زمان بررسی همچنان نسخهٔ ۰٫۱۶٫۸ را نشان می‌داد.
- روی مبنای محلی، ساخت PWA، ۱۰۸ تست رابط و ۹ مجموعهٔ جاوااسکریپت وردپرس موفق بودند. پوشش شامل دمو بدون نوشتن، انتخاب ساختمان، تبدیل شمسی و محدودیت‌های رابط است.
- A1 و A3 باز می‌مانند. این محیط PHP CLI، PHPCS، PHPStan و نصب آزمایشی وردپرس ندارد. آزمون ارتقا و بازیابی با دادهٔ نمونهٔ مالی و پیوست و آزمون REST تفکیک ساختمان‌ها و نقش‌ها باید روی همان کاندید و در پایگاه دادهٔ آزمایشی اجرا شوند. تطبیق بصری موبایل نیز باز است.

- همگام‌سازی محلی ۰٫۱۶٫۹: کارت‌های تعمیرات از `954f3a0` و بررسی‌کنندهٔ بسته از `9cc2f32` روی کاندید محلی اعمال شدند. ۱۰۸ تست رابط گذشت. بستهٔ تازه با ۲۹ فایل و چهار نسخهٔ دارایی با منبع تطبیق داشت و بررسی ZIP بستهٔ قبلی را به‌دلیل تفاوت `ideal.js` رد کرد. آزمون ارتقای وردپرس و بازیابی همچنان باز است.

- تقویم شمسی در عرض حداکثر ۴۸۰ پیکسل: عنوان ماه بالای دو دکمهٔ جابه‌جایی قرار گرفت و نام روزها می‌تواند در ستون خود بشکند. چهار تست ناوبری موبایل و ساخت PWA موفق بودند. تطبیق بصری و آزمون‌های وردپرس باز هستند.

- آزمون وردپرس و MySQL روی کامیت `1118cc9` موفق بود. رسید نمونه از مسیر REST ثبت شد، تصویر به WebP تبدیل شد و مدیر ساختمان دیگر اجازهٔ مشاهده نداشت. رکوردهای ساختمان، رویدادهای مالی و محتوای تصاویر خصوصی پس از ارتقای ۰٫۱۶٫۸ به ۰٫۱۶٫۹ و بازیابی در پایگاه جداگانه با نسخهٔ اولیه مطابقت داشتند. هر ۱۰۹ تست رابط گذشت. بکاپ واقعی و کنترل‌های باقی‌ماندهٔ A1/A3 باز هستند. در کامیت `e909b7e`، پس از ارتقا و پس از بازیابی، مالک و مدیر مجاز همان تصویر را از REST گرفتند و مدیر ساختمان دیگر رد شد. [آزمون REST پس از بازیابی](https://github.com/kamandbeauty/Ideal/actions/runs/49817486110) PHPCS صفر خطا و ۱۱۹ هشدار گزارش کرد. [گزارش آزمون](https://github.com/kamandbeauty/Ideal/actions/runs/49786832241)

- صفحهٔ گردش صندوق مدیر در `1acf6ef`: جدول اسناد با فیلتر صندوق و ماه شمسی و مسیرهای ثبت دریافت، ثبت هزینه و بررسی رسید. در `6280960`، هر ۱۱۰ تست رابط و آزمون ارتقا و بازیابی موفق بودند. تطبیق بصری و خروجی فیلترشدهٔ خود جدول هنوز باز است. [گزارش اجرا](https://github.com/kamandbeauty/Ideal/actions/runs/49829966638)

### اجرای اولویت ۱ و ۲ — کارایی و گردش اعتبار کارت حساب — ۲۰۲۶-۱۲-۱۷

- اولویت ۱: نمای دفتر مالی شاخص رویدادهای وابسته به صورتحساب و سند برگشتی و نمای صندوق را یک بار برای هر پاسخ workspace محاسبه می‌کند. بازخوانی/نوشتن، آرایهٔ جدید داده می‌گیرد؛ شاخص‌ها با WeakMap به همان پاسخ محدود می‌مانند، نه ذخیرهٔ محلی یا کش مشترک بین ساختمان‌ها. در fixture صد واحد و ۳۰۰ رویداد، تعداد خواندن نوع رویداد در نمای ۱۰۰ دریافت، با ماندهٔ صحیح ۸۰٬۰۰۰ تومان، از ۷۷۴٬۳۰۰ در سر شاخهٔ قبلی به ۱٬۷۰۰ کاهش یافت؛ این اندازه‌گیری تعداد عملیات است، نه تضمین سرعت واقعی شبکه.
- در حالت Save-Data یا اتصال با نوع مؤثر 3g/2g/slow-2g، تصاویر تزئینی ساختمان و گاوصندوق به گرادیان سبک تبدیل می‌شوند و تغییر اتصال بدون بازسازی فرم اعمال می‌شود. آزمون مرورگر با HTTP محلی واقعی، فشرده‌سازی نمونه و پروفایل ۴۰۰ kbps / ۶۰۰ ms در [اجرای Chrome](https://github.com/kamandbeauty/Ideal/actions/runs/50050375350) موفق بود: داشبورد دمو در ۵٫۱۳ ثانیه و ۱۵۳٬۸۱۹ بایت محتوای انتقال‌یافته بالا آمد؛ دو تصویر تزئینی درخواست نشدند. این نتیجه برای سرور آزمایش است، نه سایت تولید. هویت مالی، دادهٔ خصوصی و ثبت دستی دست‌نخورده‌اند. درخواست scoped فقط ردیف همان ساختمان را از DB می‌خواند و بررسی مجوز نقش همچنان تکرار می‌شود؛ آزمون REST روی ارتقا/بازگردانی شامل مدیر مجاز، مدیر خارجی، مالک، نقش غیرمجاز، لغو عضویت و ساختمان ناموجود است.
- اولویت ۲: گردش اعتبار مستقل برای حساب دارای پیش‌پرداخت حتی بدون صورتحساب، با تفکیک دوره/مالک و ساکن، فیلتر شمسی، ماندهٔ ابتدا و پایان، دریافت، مصرف و برگشت سند. اعتبار جدا از ماندهٔ بدهی صورتحساب است تا مصرف پیش‌پرداخت دوبار محاسبه نشود. چاپ و PDF هر دو بخش، Excel با شیت‌های مستقل (یا فقط شیت اعتبار برای حساب بدون صورتحساب) را پوشش می‌دهند. قرارداد API و قواعد ثبت مالی تغییر نکرده‌اند.
- [کامیت 4290796](https://github.com/kamandbeauty/Ideal/commit/4290796cb3d5d21a278c908c10d0fbfb513c2aa7): آزمون Chrome، فایل‌های واقعی گردش، ارتقا و بازگردانی وردپرس/MySQL، مجوز scoped و PHPCS موفق بودند. CI دو مانع پیدا کرد: محیط VM قدیمی بدون navigator و سه هشدار تحلیل PHPStan ناشی از محدودسازی غیرضروری last_error. هر دو علت با حفظ کنترل خطای اصلی در [988a273](https://github.com/kamandbeauty/Ideal/commit/988a273b814f1089a9b3b8c6383f1d2a501f2498) اصلاح شدند و [آزمون PHP](https://github.com/kamandbeauty/Ideal/actions/runs/50051068127)، [آزمون کامل وردپرس](https://github.com/kamandbeauty/Ideal/actions/runs/50051068155) و [آزمون Chrome](https://github.com/kamandbeauty/Ideal/actions/runs/50051068326) همگی موفق شدند: ۱۲۹/۱۲۹ تست رابط، PHPCS و PHPStan بدون خطا، ارتقا/بازگردانی MySQL با رکوردهای مالی و تصویر خصوصی یکسان، و آزمون تفکیک نقش‌ها.
- صفحه‌بندی واقعی سند: فقط ۵۰ ردیف در DOM نگه داشته می‌شود، فیلتر روی تمام رکوردهای مجاز اعمال می‌شود و PDF/XLSX تمام نتایج (نه فقط صفحهٔ جاری) را صادر می‌کنند. آزمون محلی ۳۶ از ۳۶ تست رابط، ۱۵ آزمون گزارش و ۲۸ assertion داشبورد به همراه smoke ورود موفق؛ آزمون Chrome برای Excel ۶۰ نتیجه در حالی که صفحه دوم ده ردیف دارد موفق شد. گزارش شبکهٔ همان اجرا: ۵٫۱۳ ثانیه و ۱۵۴٬۵۳۷ بایت بدون دو تصویر تزئینی. تعداد خواندن type نمای اولیه در همان fixture قبل/بعد از صفحه‌بندی ۱٬۷۰۰ / ۱٬۳۵۰ است. این صفحه‌بندی سمت رابط است، نه صفحه‌بندی API.
- کش PWA ایستا: فقط ۹ دارایی ضروری در زمان نصب و سه تصویر عمومی اختیاری به درخواست واقعی بارگیری و کش می‌شوند. آزمون worker روی build محلی موفق بود و [کامیت 40de65a](https://github.com/kamandbeauty/Ideal/commit/40de65a073814f6163c337979162ba6802adaf86) در [CI کامل](https://github.com/kamandbeauty/Ideal/actions/runs/50051439851) نیز ۹ دارایی ضروری و ۳ دارایی اختیاری، عدم کش API/دادهٔ خصوصی/navigation، ۱۲۹/۱۲۹ تست رابط، ۲۳ آزمون تقویم، تحلیل PHP بدون خطا و ارتقا/بازگردانی MySQL را تأیید کرد. این تغییر برای launcher ایستا است؛ کش و فشرده‌سازی میزبان واقعی WordPress همچنان نیاز به بررسی مجاز دارند.
- موارد باز: حجم پاسخ اولیه همهٔ ساختمان‌ها و صفحه‌بندی API، کش فقط دارایی عمومی روی میزبان مقصد و آزمون گوشی واقعی، دریافت گروهی Excel، پرداخت مستقل به اهالی، یادآوری روزانهٔ چک و «دیگر نپرس»، تطبیق تمام گزارش‌های صندوق و بانک، مدیر بلوک، OTP واقعی و دروازهٔ انتشار. هیچ انتشار یا تغییر تولید انجام نشده؛ پرداخت آنلاین شارژ همچنان برای نسخهٔ بعد است.

### مرحلهٔ ۰۷ — دریافت گروهی شارژ از Excel — ۲۰۲۶-۱۲-۱۷

- قالب حقیقی XLSX از صورتحساب‌های باز ساختمان انتخاب‌شده در بسته‌های حداکثر ۱۰۰ ردیف ساخته می‌شود. شناسهٔ پایدار صورتحساب (نه فقط شمارهٔ واحد)، شماره/بلوک/طبقه، حساب، عنوان، دوره و مانده مشخص‌اند. مدیر مبلغ، روش نقدی یا بانکی، شناسه یکتای رسید و توضیح اختیاری را تکمیل می‌کند. دریافت مستقل و کارت‌خوان طبق گردش قبلی مستقل باقی می‌مانند. فایل XLSX/TSV یا کپی ردیف Excel روی دستگاه خوانده می‌شود، فرمول و حجم/تعداد خارج از حد رد می‌شوند. ردیف‌های خالی نادیده گرفته می‌شوند؛ شمارهٔ واحد تکراری بین بلوک‌ها موجب انتخاب اشتباه نمی‌شود.
- REST پیش‌نمایش فقط‌خواندنی و ثبت نهایی در همان مسیر احراز مدیر/ساختمان، مجوز عضویت و قفل تراکنش قبلی. از اعتبارسنجی پرداخت دستی و ماندهٔ صورتحساب استفاده می‌شود. شناسهٔ یکتای رسید حتی برای نقدی لازم است تا ورود دوباره فایل رد شود. توکن پیش‌نمایش به صندوق، ردیف‌ها و ماندهٔ فعلی وابسته است؛ تغییر مانده مانع ثبت می‌شود. تمام ردیف‌ها یا با هم ثبت می‌شوند یا هیچ‌کدام؛ بازپخش شناسهٔ همان بسته با محتوای یکسان فقط پاسخ موفق می‌دهد. شناسهٔ بسته به عضو غیرمدیر نمایش داده نمی‌شود. هیچ تغییر طرح DB، درگاه، دادهٔ تولید یا منطق ثبت دستی پیشین انجام نشده است.
- پیش‌نمایش واحد/حساب، صورتحساب، ماندهٔ قبل و بعد، دریافت، روش و جمع کل را نشان می‌دهد؛ در بازگشت فایل/متن باقی می‌ماند. هنگام آفلاین ثبت انجام نمی‌شود، پیام زیر دکمه می‌آید، تلاش مجدد خودکار نیست و پس از ثبت تأییدشده صفحهٔ دریافت و پرداخت باز می‌شود. حالت مهمان پیش‌نمایش محلی و صفر ثبت دارد.
- [کامیت پیاده‌سازی](https://github.com/kamandbeauty/Ideal/commit/e8bc204f445df428ba4e923c7c66d80c14220e76): [CI وردپرس](https://github.com/kamandbeauty/Ideal/actions/runs/50086976799) با ۱۳۱ تست رابط در ۳۴ فایل، ارتقا و بازیابی، تفکیک نقش و ساختمان، پیش‌نمایش/ثبت، تغییر مانده، تکرار، تطبیق صندوق و rollback واقعی دومین INSERT در MySQL آزمایشی موفق بود؛ گردش کامل فقط به علت ۲ خطای Yoda و ۹ هشدار چیدمان PHPCS مردود شد. [CI تصویری](https://github.com/kamandbeauty/Ideal/actions/runs/50086976668) فایل XLSX فشرده واقعی را در Chrome با عرض‌های ۳۹۰ و ۱۴۴۰ آزمود؛ سرریز افقی و کنترل کوتاه گزارش نشد. [تحلیل PHP](https://github.com/kamandbeauty/Ideal/actions/runs/50086976876) PHPStan را موفق گذراند؛ همان ایرادهای PHPCS مانع پایان بودند. در [کامیت اصلاح](https://github.com/kamandbeauty/Ideal/commit/e80708d9386fe821c24953bf1b09ad55b3c1d0fb) موارد قالب‌بندی رفع و تست اختصاصی پیش‌نمایش مهمان بدون ارسال درخواست افزوده شد. [CI نهایی وردپرس](https://github.com/kamandbeauty/Ideal/actions/runs/50087525972): ۱۳۲/۱۳۲ تست رابط در ۳۴ فایل، ۲۳ آزمون تقویم شمسی، ارتقا/بازگردانی و تمام سناریوهای واقعی دریافت گروهی موفق، WPCS صفر خطا و صفر هشدار و PHPStan صفر خطا. [CI نهایی PHP](https://github.com/kamandbeauty/Ideal/actions/runs/50087526043) و [CI نهایی مرورگر](https://github.com/kamandbeauty/Ideal/actions/runs/50087526177) نیز سبز شدند. بخش دریافت گروهی مرحلهٔ ۰۷ از نظر فنی پذیرفته است؛ آزمون فیزیکی دستگاه و پذیرش انتشار بازند.
- ادامهٔ مرحلهٔ ۰۷: پرداخت مستقل به اهالی با قرارداد حسابداری روشن و آزمون جدا. سپس یادآوری چک، تطبیق کامل صندوق/بانک، آزمون گوشی واقعی و دروازهٔ انتشار. سقف فعلی هر بسته ۱۰۰ دریافت روی صورتحساب‌های موجود است؛ چند دریافت برای یک صورتحساب در یک بسته مجاز نیست. پرداخت آنلاین شارژ خارج از محدودهٔ نسخه است.

## Migration checkpoint · 2026-12-14

Branch `feat/apartano-wordpress-parity-20261214` starts from `7f03b3c`; newer local-only work was not available for inspection. Do not merge until the newer development history is reconciled. No production deployment or database migration was performed.

- R18 / D2: resident repair request form, sanitized descriptions, server-side building and unit membership checks, private requester-only history and manager-only completion. Source commits `1b7b027` and `56487da`. Assignment, recurring maintenance and other facilities still open.
- R13 / D4: guest can open existing manager setup, edit, invoice, repair and poll forms; save actions return to home with a read-only notice and no data mutation or API call. Source `cf1136a`. Regression tests updated in `307b0f0`; not executed yet.
- Online unit charge checkout is deferred to version two: disabled in app configuration and payment-start API (`06fa041`). Existing callback handling, manual receipts and SMS top-ups preserved.
- No legacy sample records need to be imported. Preserve live data, existing financial history and backups. Full migration, PHP/JS tests, live WordPress permissions testing and release approval remain open.

### مرحلهٔ ۰۷ — ثبت مستقل پرداخت به اهالی

- ثبت پرداخت دستی که قبلاً واقعاً انجام شده (بازپرداخت هزینه به مالک/ساکن یا سایر پرداخت‌های هزینه‌ای) با جست‌وجوی واحد، نقش، دریافت‌کننده، نوع و دسته، صندوق، مبلغ صحیح تومان، تاریخ شمسی، شناسه یکتای سند، شرح و پیوست خصوصی اختیاری. تأیید صریح پرداخت لازم است؛ هیچ انتقال بانکی انجام نمی‌شود.
- رویداد سازگار با expense با نشان payout_kind، حساب و دوره ثبت می‌شود تا مانده صندوق و گزارش هزینه دقیقاً یک‌بار تغییر کنند؛ بدهی صورتحساب و اعتبار پیش‌پرداخت تغییر نمی‌کنند. استرداد پیش‌پرداخت، تسویه اعتبار یا مطالبات دیگر در این مسیر مجاز نیست. موجودی ناکافی، تاریخ آینده، تغییر دوره، واحد خارج از ساختمان، مجوز نامعتبر و شناسه تکراری رد می‌شوند. ثبت و پیوست در تراکنش قفل‌شده قبلی؛ سند معکوس با حفظ واحد، نقش، دوره و شناسه سند اولیه.
- دریافت و پرداخت، فیلتر و خروجی، کارت حساب و گردش جداگانه خالص پرداخت/برگشت، نمایش فقط حساب مجاز برای عضو؛ حفظ فرم در قطع شبکه و تطبیق سند پس از پاسخ ازدست‌رفته. حالت مهمان بدون ثبت.
- آزمون محلی ۴۰ تست رابط و syntax جاوااسکریپت/Python موفق. [کامیت اولیه](https://github.com/kamandbeauty/Ideal/commit/01856218e71e553c5205e8ee259f0b23eb266617): [CI وردپرس](https://github.com/kamandbeauty/Ideal/actions/runs/50095774364) با ۱۳۳ تست رابط موفق، اما یک هشدار قالب‌بندی PHP و شکست آزمون HTTP: اعتبارسنج عمومی REST فیلد بولی confirmed را رد کرد. [PHP](https://github.com/kamandbeauty/Ideal/actions/runs/50095774256) صفر خطای PHPStan و یک هشدار PHPCS؛ [Chrome](https://github.com/kamandbeauty/Ideal/actions/runs/50095774267) موفق، صفر سرریز در چهار عرض و یک ورودی تأیید کوتاه. [کامیت اصلاح](https://github.com/kamandbeauty/Ideal/commit/2ef2a78776d20b20606e105f566a994ee999bef5) اعتبارسنجی بولی، قالب‌بندی و اندازه هدف لمسی را رفع کرد. [CI نهایی وردپرس](https://github.com/kamandbeauty/Ideal/actions/runs/50096087054): ۱۳۳/۱۳۳ تست رابط، ۲۳ آزمون تقویم شمسی، ارتقا و بازگردانی، و آزمون HTTP واقعی پرداخت مستقل، تصویر خصوصی، منع تکرار، تفکیک مالک/ساکن و ساختمان، دوره نامعتبر، کفایت موجودی و سند معکوس موفق. PHPCS صفر خطا/هشدار، PHPStan صفر خطا و [CI مستقل PHP](https://github.com/kamandbeauty/Ideal/actions/runs/50096086918) موفق. [CI تصویری نهایی](https://github.com/kamandbeauty/Ideal/actions/runs/50096086968) در عرض‌های ۳۲۰، ۳۹۰، ۷۶۸، ۱۴۴۰ با صفر سرریز و صفر کنترل کوتاه‌تر از ۴۴ پیکسل در فرم جدید، و مهمان بدون ثبت موفق. مرحله ۰۷ در دامنه دریافت و پرداخت دستی هزینه‌ای از نظر فنی پذیرفته شد؛ پرداخت استردادی از اعتبار پیش‌پرداخت و سایر تسویه‌ها گردش جداگانه دارند؛ آزمون گوشی واقعی و پذیرش انتشار بازند. گام بعد مرحله ۰۸: یادآوری چک روزانه و گزینه «دیگر نپرس». انتشار انجام نشده.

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

## تطبیق امکانات آپارتمانا با آپارتانو

مبنای این فهرست، سه سند مرجع `Apartemana-reference-screens-fa.pdf`، `Apartano-reference-layout-fa.pdf` و `Apartano-reference-controls-fa.pdf` مربوط به پنل مدیر در ۲۵ آذر ۱۴۰۵ است. اسناد ۳۴ مقصد منو و کنترل‌های در دسترس را ثبت کرده‌اند. حساب مرجع دادهٔ کامل نداشت و برخی مسیرها پشت سطح دسترسی یا اشتراک بودند. رفتار این بخش‌ها باید با حساب آزمایشی مجاز تأیید شود. شناسه‌های A تا F و R در این فایل، معیارهای قبلی پذیرش را حفظ می‌کنند.

### اولویت ۱ — پنل مدیر و گردش مالی

- [ ] **ورود، نقش و ساختمان** — ورود با موبایل و رمز یک‌بارمصرف، خروج و مدیریت نشست، انتخاب مدیر ساختمان / مدیر بلوک / اهالی، انتخاب یا افزودن ساختمان و برگشت به انتخاب نقش. در هدر، ساختمان جاری، تعویض نقش و ساختمان، حساب کاربر و نشان اعلان. در «ساختمان‌های من»، ویرایش، ایجاد، انتقال مدیریت و چاپ اطلاعیه. ورود با رمز عبور و USSD مرجع برای بررسی جداگانه ثبت شوند. آزمون A2/A3 و محدودکردن اختیارات مدیر بلوک به همان بلوک.
- [ ] **داشبورد و قاب مشترک** — مانده صندوق، اعتبار پیامک، واحدهای بدهکار و آخرین شارژهای اعلام‌شده. بازه‌های یک، سه، شش و دوازده ماه و همهٔ دوره برای توزیع هزینه‌ها. منوی گروهی راست در دسکتاپ، منوی جمع‌شونده در موبایل، راهنما و پشتیبانی. فهرست‌ها بر حسب نیاز جست‌وجو، تازه‌سازی، شمارش و صفحه‌بندی داشته باشند. هویت سبز و RTL آپارتانو حفظ شود.
- [ ] **بلوک‌ها و مدیران ساختمان** — ایجاد، فهرست، ویرایش، تعداد واحد، شارژ و بدهی، تعیین مدیر و سطح دسترسی. دعوت، لغو دسترسی و واگذاری مدیریت با تاریخچه و آزمون جداسازی ساختمان، بلوک، واحد و نقش.
- [ ] **واحدها و اهالی** — تعریف تکی، گروهی و Excel با قالب نمونه، پیش‌نمایش، کنترل تکرار و پیام خطای هر ردیف. بلوک، طبقه، متراژ، نفرات، وضعیت خالی، پارکینگ و انباری. اطلاعات مالک و ساکن، مانده و شارژ پیش‌فرض جدا، تاریخچهٔ تغییر سکونت، خروجی PDF و Excel و دعوت پیامکی. برای فیلدهای هویتی و شناسه‌های اختیاری ابتدا نیاز، مجوز و نگهداری داده مشخص شود.
- [ ] **حساب‌های مالی** — ایجاد حساب/صندوق، تاریخچه، بانک، صاحب حساب، شبا، نوع و وضعیت، تخصیص به ساختمان یا بلوک و گزارش مانده و انتقال. صندوق‌ها و چک‌های فعلی مبنا باشند. جمع گردش و ماندهٔ پس از هر ثبت، با دفتر مالی تطبیق داده شود.
- [ ] **دریافت و پرداخت** — جدول اسناد، ثبت دستی دریافت شارژ یا پیش‌دریافت، ثبت هزینه، بررسی رسید و ثبت مستقل پرداخت به اهالی با گیرنده، نوع، صندوق، مبلغ، تاریخ شمسی، شرح، پیوست و سند معکوس. ثبت روش بانکی، نقدی یا کارت‌خوان دستی، و اتصال اختیاری دریافت به صورتحساب. جست‌وجو با واحد، شخص، تاریخ، روش و رهگیری. فیلترهای پیشرفته و تولید PDF/Excel در `a07627c` ثبت شده‌اند. بازکردن فایل خروجی و تطبیق سطرها و مبلغ در آزمون پذیرش باقی مانده است.
- [ ] **ورود دریافت‌ها از Excel** — دانلود قالب شامل شناسهٔ پایدار واحد و حساب، خواندن فایل، پیش‌نمایش فقط‌خواندنی، نمایش ردیف نامعتبر و تکراری، جمع مبلغ، تأیید مدیر و ثبت گروهی قابل‌ردیابی. آزمون مبلغ نامعتبر، واحد متعلق به ساختمان دیگر، ارسال مجدد، قطع ارتباط و ثبت ناقص.
- [ ] **دریافتی‌های نیاز به تأیید** — صف رسیدها با واحد، نقش، کد رهگیری، مبلغ، صورتحساب، تصویر خصوصی، وضعیت، شرح مدیر و عملیات تأیید/رد. خروجی و فیلتر وضعیت؛ تأیید تکراری و تطبیق اثر مالی. ثبت و بازیابی پیوست و جداسازی REST قبلاً تأیید شده‌اند.
- [ ] **اعلام شارژ** — آغاز از تنظیمات همان ساختمان، انتخاب واحد/نقش، روش محاسبه و مهلت، پیش‌نمایش قابل ویرایش، حذف مبلغ صفر، تأیید و تاریخچهٔ صدور. بدهی اول دوره و روش‌های شارژ طبق R30. مسیر کارمزد و مراحل بعد از اعلام شارژ در مرجع نیازمند دسترسی آزمایشی است.
- [ ] **یادداشت هزینه و درآمد** — ثبت موضوع، مبلغ، تاریخ، توضیح و وضعیت تسویه. برای هزینه، مبنای تقسیم و واحدهای مشمول. هزینهٔ تسویه‌نشده تا زمان ثبت سند، موجودی صندوق را تغییر ندهد.

### اولویت ۲ — ده گزارش مستقل مدیر

| گزارش | معیار پذیرش |
| --- | --- |
| شارژهای اعلامی | یک ردیف برای هر دوره، نوع، مهلت، تعداد تسویه و جزئیات واحدها |
| گردش صندوق | صندوق، بازهٔ شمسی، جست‌وجو، مبلغ، کارمزد، شرح، مانده بعد از تراکنش و PDF/Excel فیلترشده |
| موجودی فعلی بانک | انتخاب حساب، مانده و تاریخ گزارش بدون ایجاد تراکنش |
| گردش اشخاص | شخص، نقش و بازه، بدهکار، بستانکار، ماندهٔ هر ردیف و PDF/Excel |
| پرداخت به اهالی | واحد، نقش، مبلغ، منشأ، مانده، شمارهٔ سند معکوس و خروجی |
| بیلان ساختمان | بازهٔ شمسی، درآمد و هزینه، اقلام تسویه‌نشده، جزئیات و PDF |
| واحدهای بدهکار | بازهٔ مبلغ، بدهی مالک و ساکن جدا، جمع کل، PDF/Excel و یادآوری با رضایت |
| تراکنش‌های اهالی | صندوق، بازه، شمارهٔ صورتحساب، نوع، مرجع داخلی یا بانکی و Excel |
| وضعیت حساب اهالی | تاریخ برش، وضعیت و ماهیت حساب، ماندهٔ مالک و ساکن، چاپ صورتحساب و PDF/Excel |
| لیست اشتراک‌ها | نوع، شروع و پایان، تعداد واحد، تخفیف و مبلغ، جدا از حساب شارژ |

- [ ] **تأیید گزارش‌ها** — نتیجهٔ فیلتر، صفحه‌بندی و صادرات با دفتر مالی و سطح دسترسی تطبیق داشته باشد. خروجی‌های PDF و Excel در برنامهٔ مقصد باز شوند. چاپ و گردش گزارش روی گوشی و دسکتاپ آزمایش شود.

### اولویت ۳ — امکانات، مشاعات و ارتباطات

- [ ] **کنتورخوانی و قبوض** — کنتور، دوره، قرائت، سهم واحد و تاریخچه، فهرست قبوض با جست‌وجو، و ثبت/گزارش وضعیت پرداخت. عملیات پرداخت قبض به اتصال مجاز ارائه‌دهنده وابسته است. فرم کنتورخوانی مرجع در حساب نمونه محدود بود.
- [ ] **ثبت اموال** — ثبت و ویرایش کالا/دارایی، محل یا بلوک، وضعیت، تاریخچه، جست‌وجو و PDF/Excel. عملیات ذخیرهٔ مرجع نیازمند دسترسی بیشتر است.
- [ ] **اطلاعیه‌ها، قوانین و نظرسنجی** — تفکیک اطلاعیه‌های ساختمان و پشتیبانی، ایجاد، جست‌وجو و صفحه‌بندی. نظرسنجی با مخاطب واحدها، مهلت، وضعیت و نتایج، یک رأی محرمانه برای هر واحد و کنترل زمان انتشار نتیجه.
- [ ] **مشاعات** — چهار مقصد مستقل: فهرست مشاعات، فهرست سانس‌ها، گزارش سانس/رزرو و گزارش پرداخت مشاعات. ایجاد، مخاطب، سقف رزرو، سیاست بدهکاران، تداخل، لغو، صدور هزینه و PDF/Excel. سامانهٔ رزرو فعلی مبناست و جزئیات پشت سطح دسترسی مرجع باید بررسی شود.
- [ ] **پیامک‌ها** — صفحهٔ ارسال سفارشی با انتخاب گیرنده و پیش‌نمایش هزینه و صفحهٔ گزارش ارسال با گیرنده، وضعیت تحویل، هزینه و اعتبار. مدیریت موافقت گیرندگان، جلوگیری از ارسال دوباره، گزارش خطا، اعتبار کیف پیامک و آزمون ارائه‌دهنده.
- [ ] **پیام داخلی** — پیام جدید، صندوق ارسالی و دریافتی، نمای نقش مدیر سطح دوم و جست‌وجو. «همه پیام‌های ساختمان» فقط در محدودهٔ مدیر اصلی همان ساختمان با سیاست حریم خصوصی مشخص و آزمون دسترسی.
- [ ] **آگهی و راهنما** — جایگاه اختیاری آگهی محلی، راهنمای قابل‌دسترسی و پشتیبانی. همکاری یا پیوند سرویس آگهی مرجع به ارائه‌دهندهٔ مجاز وابسته است.

### اولویت ۴ — سرویس‌های بیرونی و انتشار

- [ ] **ابزارهای هوشمند** — بررسی اتصال به حسابداری محک، اکسس‌کنترل ماناهور و دستگاه POS. برای هر اتصال، مستندات ارائه‌دهنده، محیط آزمایشی، مجوز، ثبت رخداد و تطبیق تراکنش لازم است. ثبت دستی روش کارت‌خوان در اولویت ۱، اتصال دستگاه محسوب نمی‌شود.
- [ ] **اشتراک و پرداخت** — خرید و تمدید اشتراک اپ با پولکی بازار طبق R24، جداسازی هزینهٔ اشتراک و پیامک از پول ساختمان. پرداخت آنلاین شارژ ساختمان، پرداخت با لینک، تسویهٔ بانکی و رسیدگی به خطا/بازگشت وجه در دامنهٔ نسخهٔ بعد باقی می‌مانند.
- [ ] **دروازهٔ پذیرش و انتشار** — اجرای گردش‌های کامل مدیر اصلی، مدیر بلوک و اهالی روی دادهٔ مصنوعی، کنترل تقویم شمسی، دمو، خروجی، دسترس‌پذیری، نمایش گوشی/دسکتاپ، قطع اتصال، بکاپ و بازیابی. برای مسیرهای محدود مرجع، رفتار مشاهده‌نشده جداگانه تأیید شود. انتشار زنده براساس مجوز مشخص نسخه انجام شود.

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
- Next priority: Persian period selection and reporting for monthly/annual finance, budgets and dashboard, then recurring and rental billing periods. Keep existing issued records and legacy boundaries intact; label historical intervals by their exact Persian start/end rather than relabeling Gregorian months as Persian months. Test Farvardin/year rollover, leap Esfand, Tehran midnight, export totals, and duplicate prevention before changing billing period calculation.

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

Reserve, clearance certificates, scheduled report delivery, minutes, insurance, contracts, moving workflows, visitors, parcels, public microsites, complaints, emergency contacts, calendar, cleaning, lost property and service directory. Retain the earlier specifications in Git history. Bazaar membership is tracked under R24.

### 0.16.4 candidate: unit labels on issued invoices

New invoices keep the unit number, block and floor label captured at issuance. The print and PDF views use those labels even when a manager later renumbers the unit or renames the floor. Before this release, invoices do not contain a historical unit label; their print view continues to use the current label. No personal data is copied into the new field. This change addresses the document-snapshot portion of R30, not the entire release checklist.

### 0.16.5 candidate: recover an interrupted financial save

If an invoice, manual receipt or expense save loses its response, the app reads the authorized workspace for that same building and matches the request ID and document fields before saying that it saved. It does not send an automatic second write. A manual retry from the same form retains its ID. If the read is also unavailable, the form stays open and explicitly says the result is unknown. This does not add cross-device or cross-reload reconciliation, and does not change gateway or bulk issuance behavior.

### 0.16.6 candidate: privacy request and keyboard access

- App users can request a privacy review from their own signed-in account; the WordPress administrator can review one pending request per account. Guest writes are not permitted and nothing is erased automatically.
- Login and account views link to the public WordPress privacy policy when configured. Signup and OTP reset restore focus to the phone field; input borders and keyboard focus are more visible.
- See [the trust checklist](docs/trust/release-checklist.md) for conditional items and the separate readiness gates for provider checks, data retention and paid membership.
