# NextGen verified feature inventory and requirements-to-code mapping

Inspection date: 14 November 2026. Scope: first-party application, routes, configuration, migrations, factories, views, JavaScript/Vue assets, and automated tests. Implementation evidence establishes that code exists; runtime results are reported separately in the testing documents. Historical reports were not used as evidence of a new test execution. No application source changes were authorized or made.

## Technology and communication

| Component | Verified implementation | Evidence |
|---|---|---|
| Backend | PHP CLI 8.3.33; installed Laravel 13.40.0; Eloquent ORM; session authentication | `composer show --direct`; `composer.lock`; `bootstrap/app.php`; `config/auth.php` |
| Database | Local `.env` selects SQLite and `database/database.sqlite`; SQLite is also the default in configuration. MySQL/PostgreSQL configuration does not prove deployment on those engines. | `config/database.php`; `.env` inspected for database driver/path only; `database/migrations/*` |
| Active web frontend | Server-rendered Blade with JavaScript, CSS, Vite, and Tailwind tooling | `routes/web.php`; `resources/views/layouts/app.blade.php`; `resources/js/app.js`; `resources/css/app.css` |
| Additional frontend assets | Installed Vue 3.5.45, Chart.js 4.6.1, Vite 8.3.5, Tailwind CSS 4.3.4. Vue entry point exists, but no inspected web route renders its `resort-app` mount. Vue component tests do not establish that the routed Blade interface works in a browser. | `package-lock.json`; `node_modules/*/package.json`; `resources/js/resort.js`; `resources/js/ResortApp.vue`; `routes/web.php`; `vite.config.js` |
| Automated testing | PHPUnit 12.5.43; Vitest 5.1.0; Vue Test Utils 2.4.11; jsdom 31.0.0 | `composer show --direct`; `phpunit.xml`; `vitest.config.js`; `tests/Frontend/*` |
| Data flow | Browser requests named web routes; controllers validate and authorize; shared BookingWorkflow and Eloquent read/write relational data. Blade receives controller view data. `/api/v1` exposes JSON through web/session middleware, not a separate token-authenticated backend. Fetch clients send same-origin cookies and CSRF headers. | `routes/web.php`; `routes/resort.php`; `app/Http/Controllers/ResortApiController.php`; `resources/js/resort-api.js`; `bootstrap/app.php` |
| External integrations | Conditional PayMongo checkout/webhook; email OTP and booking notices; optional Twilio SMS. Configuration-dependent implementations are not evidence of live service readiness. | `app/Services/PayMongoCheckoutService.php`; `app/Services/LoginOtp.php`; `app/Jobs/DeliverBookingNotification.php`; `app/SmsGateway.php`; `config/services.php`; `config/sms.php` |

## Roles and permission boundaries

| Role stored in database | Verified access | Important limits / sources |
|---|---|---|
| `owner` | Operational modules, reports, accounts, resort/payment settings, activity log, delivery management, manual refund recording | `routes/web.php`; `routes/resort.php`; `app/Policies/UserPolicy.php`; `app/Services/RecordPaymentRefund.php` |
| `manager` | Operational modules, reports, staff/customer account administration | Cannot administer protected owner/manager accounts; no owner settings, delivery console, activity console, or refund recording. `app/Policies/UserPolicy.php`; `app/Http/Controllers/UserController.php`; routes |
| `staff` | Staff dashboard, resources, guest directory, bookings, payment recording/review | No reports or user administration. `routes/web.php`; `app/Policies/ResourcePolicy.php`; `app/Http/Middleware/RoleMiddleware.php` |
| `user` (customer) | Registration, password plus email OTP sign-in, own profile, resource browsing, Book now, own reservations/payments, confirmation notices | Cross-customer booking and receipt access rejected. No operational management. `app/Http/Controllers/AuthController.php`; `CustomerController.php`; `BookingController.php`; `PaymentController.php` |
| Unauthenticated visitor (not an account role) | Sign-up, login/recovery, limited public resource endpoints, reference/contact reservation lookup and policy-controlled changes | Lookup credentials required; throttling applies. `PublicBookingController.php`; `CustomerController.php`; routes |

## Verified requirements-to-code mapping

These are observed requirements derived from implementation, not a claim that an external SRS was supplied.

| ID | Verified feature / observed business rule | Primary source references | Questionnaire coverage |
|---|---|---|---|
| R01 | Active accounts authenticate; customers complete session-bound email OTP; staff roles sign in without customer OTP | `app/Http/Controllers/AuthController.php:register,login,verifyOtp,completeLogin`; `app/Services/LoginOtp.php`; `app/Models/User.php`; `EnsureAccountIsActive.php` | 6.1–6.2 |
| R02 | Room, Cottage, Function Hall, Pool listing creation/editing; rates, capacity, cottage quantity, status, images and galleries | `app/Http/Controllers/ResourceController.php:store,update,saveGallery`; `ResortApiController.php:saveResource`; `app/Models/Resource.php` | 1.2, 8.2 |
| R03 | Search/filter resources by dates, text/type/status; API additionally supports guests, prices and units; paginated results | `ResourceController.php:index`; `ResortApiController.php:resources`; `resources/views/resources/index.blade.php` | 2.1, 4.2, 8.4 |
| R04 | Verified customers submit online requests; operational users create bookings; required guest details and consent; customer email bound to account; initial pending status | `CustomerController.php:requestBooking`; `PublicBookingController.php:rules`; `BookingController.php:store`; `app/BookingWorkflow.php:create,createForCustomer,createBooking` | 1.1, 4.3, 9.1 |
| R05 | Required ISO calendar dates; arrival not before today; departure not before arrival; same-day use is accepted and priced for at least one day | `BookingController.php:store,reschedule`; `PublicBookingController.php:rules`; `BookingWorkflow.php:total`; `app/Models/Booking.php:scopeOverlapping` | 5.4, 8.4, 9.1 |
| R06 | Availability excludes inactive/maintenance/archived resources and subtracts overlapping pending/confirmed/checked-in bookings; requested units checked before write | `app/Models/Resource.php:scopeAvailableBetween,availableUnits`; `BookingWorkflow.php:assertAvailable,lockResource` | 1.2, 2.3, 5.3, 9.2 |
| R07 | Creation/update runs in database transactions with resource locking/retries; activity and notification metadata associated with booking | `BookingWorkflow.php:createBooking,update,record,notify`; `tests/Feature/BookingConcurrencyTest.php` | 3.3, 5.2–5.3, 6.5, 9.2 |
| R08 | Controlled status transitions: pending→confirmed/cancelled; confirmed→checked-in/cancelled/completed; checked-in→checked-out; checked-out→completed. Full paid balance and no pending payments required for arrival/departure/completion | `BookingWorkflow.php:update`; `BookingController.php:update`; `ResortApiController.php:updateBooking` | 1.3, 9.3–9.4 |
| R09 | Cancellation/reschedule notice windows; operational cancellation reason; owner override audited; closed bookings cannot reopen; rescheduling updates rate/deposit and rejects conflicts | `BookingWorkflow.php:update`; `BookingController.php:cancel,reschedule,destroy`; `CustomerController.php:change`; `PublicBookingController.php:change` | 1.4, 5.3, 6.4 |
| R10 | Customer-linked reservation list/details and reference-plus-phone lookup; API also accepts an existing stored lookup secret hash | `app/Models/Booking.php:scopeForCustomer,belongsToCustomer`; `BookingController.php:index,show`; `CustomerController.php:verifyBooking`; `PublicBookingController.php:authenticate,summary` | 4.4, 5.2, 6.3–6.4 |
| R11 | Staff cash payments immediately paid; noncash records pending verification; pending transfers reserve balance; amount/duplicate-reference guards; private receipt storage | `PaymentController.php:store,submit,review,receipt`; `ResortApiController.php:storePayment,reviewPayment`; payment migrations | 1.5, 4.4, 6.3, 9.3 |
| R12 | Customer transfer uses saved method and exact remaining full balance; staff confirmation required first; pending proof blocks another proof | `PaymentController.php:submit`; `resources/views/bookings/show.blade.php`; `tests/Feature/FullTransferPaymentTest.php` | 1.5, 4.4, 9.3–9.4 |
| R13 | PayMongo checkout conditional on configuration; PHP centavo amounts; idempotency header; signed webhook matches session, amount, currency and provider payment ID; browser redirect alone does not verify payment | `PayMongoCheckoutService.php:createSession,hasValidSignature`; `PayMongoWebhookController.php:__invoke`; `tests/Feature/PaymentProviderContractTest.php` | 5.4, 9.5 |
| R14 | Owner records a full refund already performed externally for verified manual payments; this does not initiate a bank/provider refund | `app/Services/RecordPaymentRefund.php`; `PaymentController.php:refund`; `tests/Feature/RefundRecordingTest.php` | Supplemental tests |
| R15 | Owner/manager booking, availability and paid-revenue reports with periods/date filters and CSV; API occupancy reporting | `DashboardController.php:reports`; `ResortApiController.php:reports`; `resources/views/dashboard/reports.blade.php` | 1.6 |
| R16 | Guest/customer directory and booking linkage; account CRUD/deactivation with protected owner/manager restrictions; customer profile/password/photo | `GuestController.php`; `UserController.php`; `ProfileController.php`; `app/Policies/UserPolicy.php` | 6.2–6.4, 8.2 |
| R17 | Booking confirmation creates customer in-app notice; queued email/status delivery records, retries and outcomes; optional SMS provider status lookup | `BookingWorkflow.php:update,notify`; `CustomerNotificationController.php`; `DeliverBookingNotification.php`; `BookingStatusNotification.php`; `SmsGateway.php`; `ResortApiController.php:retryNotification,refreshNotification` | 5.4, 7.2, 9.5 |
| R18 | Activity records for booking/payment/account/resource actions; owner activity date filters and pagination | `BookingWorkflow.php:record`; `PaymentController.php`; `UserController.php`; `DashboardController.php:activityLog`; `ResortApiController.php:activity` | 6.5, 7.2 |
| R19 | Resource list refresh and payment badge polling; duplicate-submit feedback and error display; responsive CSS and sidebar controls | `resources/js/app.js`; `resources/css/app.css`; `resources/views/layouts/app.blade.php`; `tests/Frontend/*` | 2.3–2.4, 4.1–4.5, 8.1 |
| R20 | Owner-configurable resort contact details, policies, notice hours, GCash/bank receiving accounts | `ResortSettingsController.php`; `PaymentSettingsController.php`; `app/Models/ResortSetting.php`; `resources/views/settings/*` | 8.3 |
| R21 | Encrypted SQLite backup, manifest verification, separate restore copy, unsafe-path/key checks; scheduler and production readiness indicators | `app/Services/ResortBackup.php`; `app/Console/Commands/BackupResort.php`; `RestoreResort.php`; `IntegrationReadiness.php`; `routes/console.php` | 3.2, 5.5, 7.2 |
| R22 | Automated backend and component regression tests; in-memory database guard and isolated configuration-cache paths | `phpunit.xml`; `tests/bootstrap.php`; `tests/TestCase.php`; `tests/Feature/*`; `tests/Frontend/*`; `vitest.config.js` | 7.4 |

## Interpretation and verification limits

- No production/customer reservation data was queried or used as test fixtures. Database relationships were inspected in migrations/models; the live schema and deployment configuration were not certified.
- `Resource::availableUnits()` uses peak concurrent units, whereas `scopeAvailableBetween()` sums all reservations overlapping the requested interval. A request spanning nonoverlapping existing cottage stays can therefore receive a more restrictive result than the displayed peak calculation. This is a code-review risk requiring a targeted reproduction; it is not labelled an executed failure.
- No supported-browser or device certification matrix, numerical response-time SLA, real-browser refresh evidence, or load benchmark was supplied. These require controlled manual/browser/performance validation.
- Availability polling is periodic; it is not a verified WebSocket push mechanism. A `booked` label can reflect a future reservation; date-range availability must be evaluated separately.
- Code permits same-day dates for all resource types; this report does not impose an unimplemented overnight-only room rule. Card is a staff/manual recording option; PayMongo mapping supports GCash/QR Ph and does not prove direct card checkout.
- Notification transport acceptance is not proof of inbox/SMS delivery. Live payments, provider refunds, external message delivery, power-loss recovery, and deployment health were not verified.
- Maintainability and extensibility require expert review; passing regression tests alone cannot establish ease of modification.
- The reference was found at `C:/Users/johnf/Downloads/G7-Questionnaire.docx`. Its structure and formatting are reused; all system-specific wording is replaced.

Evidence directory: `storage/framework/testing/nextgen-evaluation-20261114/`. `source-manifest.json` records inspected first-party file hashes; `routes.json` records the observed route table. Exact executed results and item mappings follow in `NextGen_System_Test_Cases.docx` and `NextGen_Testing_Summary.docx`.
