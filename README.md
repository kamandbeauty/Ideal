# Apartano — Apartment Management

**Apartano** is a Persian-first building management and accounting platform by Studio Javid, designed for building managers, owners, tenants and residents.

[Website](https://apartano.ir/) · [Development roadmap](ROADMAP.md) · [GitHub Actions](https://github.com/kamandbeauty/Ideal/actions)

![Apartano logo](wordpress/ideal-core/apartano-logo.svg)

## Project status

- WordPress plugin version: **0.16.9**
- Development branch: `feat/apartano-emerald-redesign`
- Documentation updated: December 20, 2026
- Status: active development; not a declaration of production readiness.

Apartano has moved from its original Supabase-based architecture to a dedicated WordPress plugin with custom database tables and REST endpoints. The repository retains the earlier React, Supabase and Android projects for historical and development purposes. Supabase is not required by the WordPress plugin.

## Capabilities

The development branch contains the following capabilities, with acceptance coverage varying by module:

| Area | Capabilities |
| --- | --- |
| Building administration | Multiple buildings, blocks, floors, units, occupancy filters, bulk unit import with validation and preview |
| Accounts and access | Role-based access, phone authentication flows, building selection, resident invitations and isolated guest mode |
| Resident management | Owner and tenant details, occupancy periods, recent contact-change history and optional suggested monthly charges |
| Accounting | Individual and group charges, unit statements, separate owner and resident balances, receipts, expenses, cash and bank accounts, checks and reversals |
| Financial operations | Bulk receipt entry, manual payment reporting, bank reconciliation preview, budgets and meter readings |
| Community | Maintenance requests, shared facilities, reservations, announcements, polls and messages |
| Reporting | PDF, XLSX, unit and resident lists, account statements, A4 and thermal print layouts |
| Localization | Persian RTL interface, Vazirmatn typography, Solar Hijri dates, Tehran time and toman amounts |

Online building-charge payment is not enabled. Live OTP delivery, native Android distribution and subscription purchase integration require separate acceptance.

## Design and printing

The responsive emerald-green interface is designed for mobile and desktop use. Shared print templates include branded headers, readable RTL tables, repeated table headings, financial summaries, balance emphasis and signature/stamp placeholders. The 80 mm thermal layout uses monochrome styling.

PDF exports currently use rendered images and do not provide selectable text. XLSX exports provide editable data. The latest graphical print redesign has passed local checks; final browser acceptance must be verified before release.

## Architecture

| Layer | Current WordPress implementation |
| --- | --- |
| Application | Dedicated WordPress plugin, PHP, JavaScript and CSS |
| Persistence | Custom WordPress database tables |
| API | WordPress REST endpoints with server-side authorization |
| Quality | PHPCS/WPCS, PHPStan, JavaScript tests, browser tests and WordPress integration checks |
| Automation | GitHub Actions |

The retained React/TypeScript/Vite, Supabase and Capacitor projects are separate from the current WordPress deployment path.

## WordPress installation (development or staging)

Requirements declared by the plugin:

- WordPress 6.2 or newer
- PHP 8.0 or newer

1. Check out the Apartano development branch.
2. Copy the complete `wordpress/ideal-core/` directory into `wp-content/plugins/`, or package that directory as an installable ZIP.
3. Activate **آپارتانو | مدیریت آپارتمان** from the WordPress Plugins screen.
4. Configure and test the application in an isolated staging environment using fictional records.
5. Verify permissions, authentication, database upgrades and backup restoration before deploying to production.

Never commit production credentials, SMS provider secrets, private resident data or Android signing keys. Back up the database before upgrading an existing installation.

## Development and quality checks

Use Node.js 22 for the retained JavaScript development tooling:

```sh
npm ci
npm run test:ui
```

The root project also retains `npm run dev`, `npm run build` and `npm test` for the earlier shared web application and its tests. These commands are not a substitute for WordPress plugin integration testing.

Run the WordPress, PHP and visual quality workflows in GitHub Actions for changes to the current plugin. Check actual workflow conclusions rather than assuming a queued run has passed.

The latest documented completed baseline includes **143 passing UI tests**, zero WPCS errors and warnings, successful WordPress upgrade and restoration checks, and browser downloads of PDF and XLSX files. See the [roadmap](ROADMAP.md) for evidence, newer changes and unresolved acceptance criteria.

## Security and reliability

- Scope access to the authorized building, role and unit.
- Keep guest records isolated and prevent guest writes to real accounts.
- Validate financial operations on the server and prevent duplicate submissions.
- Preserve open form inputs during recoverable connection failures; show success only after server confirmation.
- Keep private attachments and resident contact details restricted to authorized users.
- Verify dependency security, real-device behavior and backup recovery before release.

These are implementation and acceptance requirements, not a guarantee that every workflow is fully verified.

## Roadmap

| Stage | Scope | Documented status |
| --- | --- | --- |
| 1–2 | Quality baseline, shared UI and unit statements | Technical acceptance recorded |
| 3–6 | Authentication, dashboards, buildings and billing | In progress |
| 7 | Bulk receipts and independent resident payouts | Technical acceptance recorded |
| 8–9 | Treasury, reconciliation, reporting and printing | In progress |
| 10–11 | Community workflows, subscriptions and administration | Further acceptance required |
| 12 | Security, performance and controlled web release | Pending final acceptance |
| 13 | Native Android and Poolakey membership purchases | Pending final acceptance |
| 14 | Online charge payments and external integrations | Future scope |

Technical acceptance of a stage does not imply production release approval. The detailed [roadmap](ROADMAP.md) is the source of truth for remaining work and test evidence.

## Repository layout

- `wordpress/ideal-core/` — current Apartano WordPress plugin
- `ROADMAP.md` — detailed implementation and acceptance history
- `tests/`, `tools/`, `scripts/` — test and development tooling
- `.github/workflows/` — continuous integration
- `docs/` — project documentation
- `src/`, `public/` — retained shared web application
- `android/`, `android-native/` — retained Android projects
- `supabase/` — retained database migrations and edge functions

## License

See the repository [LICENSE](LICENSE) and the [WordPress plugin license](wordpress/ideal-core/LICENSE) for applicable terms.

---

**Studio Javid · Apartano · [apartano.ir](https://apartano.ir/)**
