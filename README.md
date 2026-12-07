# ApartmentYar

ApartmentYar is a Persian, right-to-left building and apartment management application for building managers, owners, tenants, and residents. The project includes a responsive web application and an Android application built from the same web assets.

## Features

- Multi-building management for authorized managers, including units, occupants, and staff.
- Separate owner and resident accounting, monthly charges, invoices, balances, expenses, cash accounts, checks, and financial reports.
- Manual bank transfer reporting with receipt images, manager approval, and server-side accounting entries. Online charge payment is not enabled.
- Maintenance requests, shared facilities, reservations, building rules, announcements, polls, and private messages.
- Phone authentication, role-based access, resident invitations, and protected receipt storage.
- An isolated guest experience with fictional records; guest access does not grant access to operating buildings.
- Persian calendar, Vazirmatn typography, responsive emerald-green interface, and PWA installation support.

## Technology

| Layer | Technology |
| --- | --- |
| Web application | React, TypeScript, Vite |
| Data and authentication | Supabase and PostgreSQL |
| Android application | Capacitor |
| Android updates | Cafe Bazaar BazaarUpdater SDK |
| UI tests | Vitest and Testing Library |
| Database tests | PGlite and Node.js |
| Continuous integration | GitHub Actions |

The existing native Android source is retained under `android-native/`. The shared web application is packaged through the Capacitor project in `android/`.

## Development

Use Node.js 22 and npm. Install the dependencies:

```sh
npm ci
```

Create a local environment file from `.env.example` and configure the public Supabase URL and publishable client key. Never place service-role credentials or signing keys in frontend code.

```sh
npm run dev
npm run build
npm run test:ui
npm test
```

The backend schema and access policies are maintained in `supabase/migrations/`. Review and apply migrations to the intended environment before testing authenticated workflows. Notification and SMS edge functions are stored in `supabase/functions/`.

## Android

Build the web assets and synchronize the Capacitor project:

```sh
npm run android:sync
npm run android:open
```

The Android workflow builds a debug APK and release AAB using GitHub Actions. Release signing requires the original application signing credentials configured as repository secrets. Preserve the published application ID and signing identity, and increment the version code when preparing an update.

BazaarUpdater integration is implemented in the Capacitor Android project. Verify dependency resolution, compilation, and update behavior against an installed compatible Bazaar client before releasing.

## Access and accounting

Manager access is scoped to authorized buildings. Resident access must be limited to the resident's assigned units and permitted building records, and owner and resident ledgers must remain independent. Receipt approval should be performed only after verifying the transfer externally; duplicate posting must be prevented by server-side transaction rules.

Guest records are separate from operating data. Guest sessions must never be permitted to modify real accounts, upload private documents, or access real resident records.

## Project status

The repository contains implementation code and test suites. A source change or a queued CI run does not establish that a release has passed testing. Verify the current workflow results, real-device behavior, production access policies, and backup restoration before distribution.

The application currently uses Supabase. Migration to a dedicated WordPress plugin with custom database tables and REST endpoints is a planned future architecture change, not the current production backend.

## Repository layout

- `src/`: shared web interface and application logic
- `android/`: Capacitor Android project
- `android-native/`: retained native Android project
- `public/`: public assets and PWA resources
- `supabase/`: database migrations and edge functions
- `tests/`: application and database tests
- `.github/workflows/`: build and backup automation
