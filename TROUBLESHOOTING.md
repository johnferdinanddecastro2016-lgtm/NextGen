# Troubleshooting

## npm.ps1 is blocked

Use `npm.cmd` instead of changing the machine's PowerShell execution policy. Run `npm.cmd ci`, `npm.cmd test`, and `npm.cmd run build`.

## New page is blank / Vite manifest entry missing

Run `npm.cmd run build`, or keep `npm.cmd run dev` running during development. The Vite inputs include both the retained Blade assets and `resources/js/resort.js` / `resources/css/resort.css`. Check browser errors and network requests. The main HTML provides a basic server fallback, but charts and interactive management require JavaScript.

## Database connection refused / missing tables

Start MySQL and verify host, port, database and credentials in `.env`. Create the database first, run `php artisan config:clear --no-interaction`, then `php artisan migrate --no-interaction`. The current checkout was originally configured for SQLite; installing frontend dependencies does not switch an existing database to MySQL or copy its data. Back up data before migration between database engines.

## Booking dates unexpectedly unavailable

Pending, confirmed and checked-in bookings block overlaps. Checkout is exclusive, except same-day visits reserve one day. Inspect the actual requested range and management booking history, not only the listing's operational status. Cancel an obsolete pending request through the supported workflow. Do not delete operational bookings directly in SQL.

## Listing disappears after removal

If booking history exists, removal safely archives the listing. Owners/managers can use the full management listing to edit/reactivate it. Public guests never see archived listings.

## 401 / 403 / 419

401 means sign-in is required or the account is inactive. 403 means the current role cannot perform the action. Managers cannot administer accounts; staff cannot edit listings or view revenue reports. 419 means the CSRF token/session expired or the request omitted it. Refresh the page and sign in again. Do not disable CSRF to fix a client error.

## Password recovery sends no message

The reset broker needs a working mail transport. The default log mailer writes locally. Confirm sender and SMTP settings, application URL, restricted log access, and queue configuration. Generic reset responses intentionally do not reveal whether an email is registered. Links expire and cannot be reused after a successful reset.

## Email is queued, failed, or not configured

Run `php artisan queue:work --tries=3 --timeout=60`. Inspect owner delivery history and protected failed-job/server logs. `accepted_by_transport` means the transport accepted the message, not that it arrived in an inbox. After changing credentials, clear configuration and restart workers. Retry only eligible failed/unconfigured records. A local log message is not email delivery.

## SMS status / ambiguous send

Check Twilio credentials, approved sender, destination permissions, funds and E.164 phone formatting. Local Philippine `09...` numbers are normalized to `+63...`. Provider acceptance is distinct from delivered. Owners can check provider status for a known message reference. `outcome_unknown` after a connection failure may mean the provider received it; check the provider console before resending. Never report a delivery solely because a POST was attempted.

## Payment rejected / balance appears reserved

Pending records reserve the outstanding balance until staff verifies or rejects them. A transaction reference cannot be reused for the same method. Check decimal precision, amount, dates and booking state. Verify non-cash payments outside the system before marking paid. Refund operations only record externally completed refunds; they do not transfer funds. Do not enter full card details.

## Photos are missing

Run `php artisan storage:link --no-interaction`. Confirm the existing `public/storage` link points to `storage/app/public`, and that the stored file exists. Upload JPG/PNG/WebP files no larger than 2 MB each. Gallery uploads allow 8 files per request. A missing resort photo is displayed honestly rather than substituted with an unrelated image.

## Tests are not all green

Read TEST_RESULTS.md. Several retained tests assert earlier staff room-editing or manager account-creation permissions. The current role matrix is deliberately stricter. Do not change authorization, skip tests, or fabricate a green run to conceal the mismatch. The original DOCX is needed to reconcile the authoritative requirements. New code failures, such as date-range or payment-calculation defects, must be fixed and rerun normally.

## Pint --dirty fails

This checkout has no `.git` directory, so Pint refuses `--dirty`. Run `php vendor/bin/pint <changed paths> --format agent`. Formatting was run on the modified application/schema/routes/new tests using explicit paths.

## Postman simulation fails

Use CLI 1.80.0 or a compatible version. Port 7012 must be free. The proxy creates temporary certificates in the user's Postman directory; filesystem permission is needed there. Run the documented `--lift` command so PHP receives the proxy settings. The integration test explicitly checks the local proxy and uses a disposable test database. This simulation does not need a signed-in Postman account and must never be substituted with live provider credentials.

## npm security warnings

After switching to Vue Test Utils 2.4.11 and running compatible non-force fixes, the last audit still reports four moderate transitive development dependency issues in the formatting dependency chain. Runtime installation initially reported no advisories. The detailed audit is in TEST_RESULTS.md. Review compatible fixes and rerun tests/build; do not force a broad upgrade or downgrade without checking behavior.
