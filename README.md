# NEXTGEN PASCUAL RESORT BOOKING SYSTEM

A Laravel 13 / Vue 3 resort booking and management application. Visitors see login first and can enter the public resort website without a management account. Owner, manager, and staff workspaces use session-protected APIs and real database records.

Start with [INSTALLATION_GUIDE.md](INSTALLATION_GUIDE.md). See [SYSTEM_FEATURES.md](SYSTEM_FEATURES.md), [API_DOCUMENTATION.md](API_DOCUMENTATION.md), and [USER_ROLES.md](USER_ROLES.md).

**Status: not a verified 100/100 delivery. Source-based score: 81/100.** Original DOCX staff CRUD, protected manager account administration and active customer/staff date-search gaps are now fixed. Current tests: 240/240 backend and 19/19 frontend pass; build passes. Privacy/policy display and two-second idle Blade availability refresh are connected. Local storage is SQLite; MySQL, live notification delivery, actual resort conditions and approved operational/privacy policies remain unverified. See [TEST_RESULTS.md](TEST_RESULTS.md), [REQUIREMENTS_SCORECARD.md](REQUIREMENTS_SCORECARD.md), and [REQUIREMENTS_CHECKLIST.md](REQUIREMENTS_CHECKLIST.md).

## Application layout

- `app/BookingWorkflow.php`: transactional booking operations, pricing, policy checks, and availability locking.
- `app/Http/Controllers/ResortApiController.php`: management API; `PublicBookingController.php`: guest reservations and secure lookup.
- `app/Models`: users, customers, spaces, galleries, bookings, payments, settings, audit activity, notification delivery.
- `resources/js/ResortApp.vue`: customer website and management UI; `ResortChart.vue`: Chart.js charts.
- `routes/resort.php`: `/api/v1` endpoints, using Laravel web sessions and CSRF protection.
- `database/migrations`: incremental schema and booking backfill. Sample seeders are local/testing only.
- `tests/Feature`, `tests/Frontend`, `tests/Integration`: backend, Vue, and provider transport tests.

## Development

```powershell
composer install
npm.cmd ci
php artisan migrate --no-interaction
php artisan db:seed --no-interaction
php artisan storage:link --no-interaction
npm.cmd run build
php artisan serve
```

Prepare `.env` and a database first, following the installation guide. Run the queue worker and scheduler in separate terminals. Herd may serve the project instead of `artisan serve`.

PayMongo hosted checkout is implemented for GCash and QR Ph bank-app payments. Add PayMongo test/live credentials and configure the signed `checkout_session.payment.paid` webhook before checkout is enabled. This repository has no provider credentials, so live payment processing has not been verified. Without credentials, the existing manual transfer-proof flow remains available. Mail and SMS also need real credentials. Production needs HTTPS, changed development passwords, owner-approved policies, backups, and the remaining verification in the scorecard.
