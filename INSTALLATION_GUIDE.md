# Installation guide

## Requirements

- PHP 8.3 and Composer; this checkout uses Laravel 13.40.0, not Laravel 12.
- Node 22.12 or newer supported by the installed Vite/Vitest versions, and npm. Verified Node: 22.23.4.
- MySQL 8 or a compatible supported MySQL server, with an empty application database and a separate empty testing database.
- Laravel Herd, or the Laravel development server.
- PHP extensions including PDO MySQL, mbstring, openssl, fileinfo, XML, and GD for image testing. PDO SQLite is used by the default isolated test suite.

## First installation

Open a terminal in the project folder. On PowerShell use `npm.cmd` if the script execution policy blocks `npm.ps1`.

```powershell
composer install
npm.cmd ci
Copy-Item .env.example .env
php artisan key:generate --no-interaction
```

Copy `.env.example` only on a new installation. Do not overwrite an existing `.env` or change an existing application key: encrypted sessions and queued notifications depend on it.

Create the two MySQL databases using your local database administration tool, then configure `.env`:

```dotenv
APP_ENV=local
APP_DEBUG=true
APP_TIMEZONE=Asia/Manila
APP_NAME="NEXTGEN PASCUAL RESORT BOOKING SYSTEM"
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=nextgen_resort
DB_USERNAME=your_local_database_user
DB_PASSWORD=your_local_database_password
SESSION_DRIVER=database
SESSION_ENCRYPT=true
QUEUE_CONNECTION=database
```

Set `APP_URL` to the address Herd actually assigns this project, including the correct scheme. If using `php artisan serve`, use the address printed by that command. Boost's URL tool was unavailable during this implementation, so a Herd address is not assumed here.

```powershell
php artisan config:clear --no-interaction
php artisan migrate --no-interaction
php artisan db:seed --no-interaction
php artisan storage:link --no-interaction
npm.cmd run build
```

`migrate` adds schema without deleting existing records. Never run `migrate:fresh` against a database containing real data. If the storage link already exists, inspect it; do not delete the storage folder. Public listing images are served through this link. Payment-proof uploads in the legacy interface are private.

## Development account

Local/testing seeding creates only the owner account: username `admin`, email `admin@nextgenpascualresort.com`, with the development password `password123`. Create staff accounts from **User Management** using the staff member's assigned email and password. These development credentials are not displayed on the login page. Seeders refuse production execution.

Sign in as owner, open Team accounts, edit the owner account, and set a unique password of at least 12 characters with confirmation. Change the sample staff password or deactivate that account. Account updates invalidate sessions, so sign in again afterward. Never deploy a development database containing these unchanged accounts. Production owner provisioning requires a trusted operator; there is no public management-account registration.

Sample bookings, rooms, facilities, customers, and payment records are illustrative development data. Do not mix them with operational records.

## Run the application

Herd may serve this folder directly. Alternatively:

```powershell
php artisan serve
```

Run these in separate terminals:

```powershell
npm.cmd run dev
php artisan queue:work --tries=3 --timeout=60
php artisan schedule:work
```

The entry page is login. Use its customer website action to browse listings. Management users are shown the workspace for their role. Public customers do not need an account to submit a request. Save the booking reference and private lookup key immediately; only the hash of the key is retained.

## PayMongo GCash and bank-app checkout

The system uses PayMongo's hosted checkout. Customers are redirected to PayMongo to authorize GCash payments. The Bank Transfer option uses QR Ph checkout, which customers can scan with a supported banking app. The resort app does not save GCash or bank passwords and does not treat the browser return as proof of payment.

To enable this flow, create a PayMongo account, complete the provider's onboarding, and copy its test secret key and webhook endpoint secret into the local `.env` file:

```dotenv
PAYMONGO_SECRET_KEY=sk_test_your_test_secret
PAYMONGO_WEBHOOK_SECRET=whsk_your_endpoint_secret
```

In the PayMongo dashboard's Developer Tools → Webhooks, register `https://your-public-domain/webhooks/paymongo` and subscribe to `checkout_session.payment.paid`. Use a publicly reachable HTTPS URL; a local Herd address alone cannot receive provider webhooks. Register separate test and live webhook endpoints/secrets. Then run `php artisan config:clear --no-interaction`. Replace test values with live credentials only after you have verified test payments and the production domain. Credentials must come from the resort's PayMongo account; they are intentionally blank in this project.

Until both keys are configured, the existing manual transfer account and receipt review remains enabled. Provider checkout availability depends on PayMongo enabling the selected payment channels on that account. The live gateway has not been tested in this environment.

## Email and SMS

Open the owner dashboard's **Notifications** menu to view email/SMS history, filter records, retry failed or unconfigured notifications, and retrieve an SMS message's status from Twilio. Provider secrets are never shown there. Queued/accepted statuses do not mean delivered. An unknown outcome requires provider review before resending.

Live delivery requires your own provider accounts. Set these keys in the local `.env` file using the actual provider values; do not paste passwords/tokens into chat or commit them:

```dotenv
MAIL_MAILER=smtp
MAIL_SCHEME=provider_required_scheme
MAIL_HOST=provider_smtp_host
MAIL_PORT=provider_smtp_port
MAIL_USERNAME=provider_smtp_username
MAIL_PASSWORD=provider_smtp_password
MAIL_FROM_ADDRESS=verified_sender_email
MAIL_FROM_NAME="NextGen Pascual Resort"

SMS_ENABLED=true
TWILIO_ACCOUNT_SID=your_account_sid
TWILIO_AUTH_TOKEN=your_auth_token
TWILIO_FROM=your_approved_sender
```

The values above are placeholders, not working credentials. Ask your provider for the correct scheme/port and an approved sender. If `MAIL_URL` is already configured, it may override individual SMTP settings; update it consistently. The current local environment uses log-only email and has no configured Twilio account, so live delivery has not been tested.

After configuring and clearing cached configuration, run a dedicated notification worker:

```powershell
php artisan config:clear --no-interaction
php artisan queue:restart --no-interaction
php artisan queue:work database --queue=default --sleep=1 --tries=3 --timeout=60
```

Review queued records before starting the worker: it can send pending notifications to their recorded booking recipients. Use only an approved test recipient/booking when testing. Do not retry old operational notifications in bulk. Email SMTP acceptance verifies handoff, not inbox placement; SMS delivery is shown only after an authenticated provider status check confirms it. Neither has been verified with real credentials in this environment.

Configure `MAIL_MAILER=smtp`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, sender address/name, and the scheme required by your provider. Use TLS as required by that provider. The default `log` mailer writes local messages rather than delivering them. Restrict access to local mail logs, which may contain reset links and contact information.

For SMS, obtain an approved Twilio account/sender and configure `SMS_ENABLED=true`, `TWILIO_ACCOUNT_SID`, `TWILIO_AUTH_TOKEN`, and `TWILIO_FROM`. Verify Philippine destination permissions, sender approval, customer notice/consent, costs, and carrier delivery with your provider. Configuration alone does not establish delivery. Owner notification management can retrieve SMS delivery status from the authenticated provider API.

After configuration changes, run `php artisan config:clear --no-interaction` and restart queue workers with `php artisan queue:restart --no-interaction`.

## Test commands

```powershell
php artisan test --compact
npm.cmd test
npm.cmd run build
```

The normal backend tests use an isolated in-memory SQLite database. The two-process concurrency test creates and deletes a separate SQLite file under `storage/framework/testing`. They do not operate on the configured local application database.

The explicit SMS transport suite requires the installed Postman CLI and its local proxy:

```powershell
postman simulation run tests/Fixtures/twilio.sim.yaml --proxy --proxy-port 7012 --lift "php artisan test --compact tests/Integration/SmsTransportTest.php"
```

This simulation uses dummy credentials and intercepts `api.twilio.com`; it sends no live SMS. Its proxy creates temporary certificates under the user's Postman directory.

MySQL testing has not been run in this environment. Configure an explicitly named, empty testing database and matching dedicated PHPUnit environment before running destructive refresh-based tests on MySQL. Confirm `APP_ENV=testing`, `DB_CONNECTION=mysql`, and `DB_DATABASE=nextgen_resort_test` are actually resolved. Never point tests at the application database. A verified MySQL test configuration and MySQL concurrency run remain outstanding.

### Optional installed-Chrome browser checks

No browser test dependency is required for the supplied CDP scripts. Start installed Chrome headlessly with a separate profile under `storage/framework/testing/browser-profile` and remote debugging bound to loopback port 9223. Never attach these scripts to your normal browser profile. A local application server on port 8012 is used by the read-only layout check:

```powershell
$chromePath = 'C:/Program Files/Google/Chrome/Application/chrome.exe'
$profilePath = Join-Path (Get-Location).Path 'storage/framework/testing/browser-profile'
Start-Process -FilePath $chromePath -ArgumentList @('--headless=new', '--disable-gpu', '--no-first-run', '--remote-debugging-port=9223', ('--user-data-dir="' + $profilePath + '"'), 'about:blank') -WindowStyle Hidden
```

Start `php artisan serve --host=127.0.0.1 --port=8012` in another terminal. Then run the read-only check:

```powershell
node tests/Integration/browser-check.mjs
```

For the complete workflow script, create a fresh empty SQLite file under `storage/framework/testing`, then in a dedicated terminal set `APP_ENV=testing`, `DB_CONNECTION=sqlite`, `DB_DATABASE` to that absolute file, `MAIL_MAILER=array`, `SMS_ENABLED=false`, `QUEUE_CONNECTION=database`, and `SESSION_DRIVER=database`. Run migrations and sample seeding in that terminal, verify the database path, then start `php artisan serve --host=127.0.0.1 --port=8013 --no-reload`. Never use operational data on this port. With the isolated server running:

```powershell
node tests/Integration/e2e-browser-check.mjs
```

The script creates and changes sample bookings, records sample cash payments, creates a manager and edits/removes a sample listing. Use a fresh isolated database for a repeated complete run. It saves screenshots and a receipt PDF under `storage/framework/testing/screenshots`. It uses the seed development accounts, not production credentials. Stop the helper server/browser when finished.

## Before real operations

Set actual resort contacts, prices, check-in/out times, privacy notice, and cancellation/rescheduling terms in owner settings. All supplied policies are reviewable defaults, not verified Pascual Resort policy. Use HTTPS, disable debug in production, enable secure cookies, install backups and monitoring, and finish the legal, MySQL, browser, and test reconciliation items in the scorecard.
