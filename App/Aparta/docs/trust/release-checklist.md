# Apartano trust and launch checklist

Scope: Apartano WordPress/PWA and its public site. These statuses are product checks, not a legal-compliance certification. Native Android, marketing services and paid membership have separate release gates.

| # | Check | Completed or remaining |
|---|---|---|
| 1 | Privacy notice | Drafting source is `privacy.fa.html`; on-site notice is WordPress page 3 for the web app. Verify the legal operator, hosting and the real data/backup retention schedule before a broader or paid rollout. |
| 2 | Service terms | `service-terms.fa.html` describes current guest use, account access, responsibilities and fees. Confirm the final legal operator details and paid subscription rules before the first sale. |
| 3 | Refund | Current guidance distinguishes subscription from building dues, states that the public estimator is not checkout and lists payment support. Publish the exact cancellation, renewal and refund process before selling a subscription; confirm Bazaar handling and applicable rules. |
| 4 | Cookie notice | App session cookie `ideal_session` is named, has a one-day lifetime, and is cleared by logout. Separately inventory the public website's WordPress, theme, WooCommerce and Mailchimp cookies. |
| 5 | Cookie banner | Do not add a blanket banner just for authentication. If optional analytics or marketing storage is actually used, block it until the relevant choice is made and provide a decline/withdraw path. Verify the decision in a clean browser before declaring coverage. |
| 6 | Form notices and choices | Link to the public privacy notice on login. Keep optional SMS separate from operational login. Verify that optional communications are opt-in and off unless chosen; review individual marketing forms if enabled. No blanket checkbox or bundled consent was added. |
| 7 | Minimise data | Guest changes are not persisted. Privacy intake reuses the authenticated phone and does not ask for reason, documents or new contact details. Review necessity/visibility of manager-entered resident contact data, uploads and log retention before launch. |
| 8 | External services and SDKs | Web source has Bale Safir OTP and conditional Aqaye Pardakht integration. Native source has FCM (auto-init and analytics disabled by default). No provider calls or native SDK production behavior certified here; build and record a signed-package data-flow inventory before release. |
| 9 | Manipulative UI | Guest mode presents an alternative to signing in; the public quote does not create an order. Verify paid cancellation, fee disclosures, and equal choice if optional tracking is introduced. |
| 10 | Fees | Show subscription separately from apartment dues. Do not mix in SMS credits or introduce payment until the same amount, recurrence and any extra fees appear immediately before confirmation. |
| 11 | Reviews | Do not create sample customer reviews that could be mistaken for real ones. Only use substantiated customer feedback; review any marketing additions before going live. |
| 12 | Claims | Source coverage, installed version and provider verification are separate. Do not claim working paid subscriptions, native delivery, universal accessibility or verified production backup unless each is tested. |
| 13 | Alternative text | Login branding has a text alternative; an app-specific check does not cover every marketing image or financial attachment. Review public image roles and write useful alt text for meaningful images. |
| 14 | Contrast | App input borders improved to 3.79:1 on white; check all state/background combinations and remaining marketing pages separately. |
| 15 | Keyboard | Login signup/reset restore focus; test the guest, login and deletion-request flows. Full audit with desktop, phone and screen reader remains a release test. |
| 16 | Operator details | Verified Studio Javid public contact link in on-site guides. Confirm formal operator name and required contact/commercial details before accepting a paid order. |
| 17 | Children's data | Not presented as a children's product; do not collect children's names, birth dates or documents just to implement a checkbox. Review any future child-facing flow separately. |
| 18 | Email unsubscribe | No marketing sender in the app plugin; website Mailchimp plugin presence does not prove active campaigns or unsubscribe behavior. Verify opt-in and actual unsubscribe before sending marketing. Do not add unsubscribe to transactional OTP. |
| 19 | Asset licences | Bundled Vazirmatn includes SIL OFL in plugin. Keep rights/attribution for other photos, screenshots and native assets in the release inventory; no claim that all third-party site images have been audited. |
| 20 | Data deletion | 0.16.6 adds authenticated request intake and a WordPress administrator queue. It does not erase the account or shared financial records automatically. Define retention, a verification/response procedure and disposition of approved requests before launch. |

Do not treat this list as approval to deploy the app or turn on payments, marketing, analytics or new trackers.
