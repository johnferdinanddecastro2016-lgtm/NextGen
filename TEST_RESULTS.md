# Actual test results

## Latest email/SMS preparation - 6 November 2026, 09:34 Asia/Manila

The user requested email and SMS delivery. Inspection found local `MAIL_MAILER=log`, missing SMTP username/password, and missing Twilio credentials/sender. No live messages were sent. A request for configured provider accounts and an approved test email/mobile recipient remains pending. Secrets were checked only for presence and were not printed.

Implemented an owner-only Notifications page with filtered delivery history, configuration-state explanations, existing API-backed retry and SMS provider-status controls. Added conservative handling for composite email transports so local fallback cannot be mistaken for external acceptance. SMS status-check timeouts now return a sanitized 502 while preserving the last known state.

| Verification | Actual result |
| --- | --- |
| Full normal backend suite | **240/240 passed**, 1,213 assertions, 23.073 seconds. |
| Notification-focused backend suites | **20/20 passed**, 62 assertions, 1.727 seconds. These cases overlap the full run. |
| Frontend | **19/19 passed**, four files, 3.94 seconds. Includes CSRF/session delivery actions and visible validation errors. |
| Production build | Passed, 1.31 seconds. |
| PHP formatting / Blade compilation | Changed-path Pint and view cache/clear passed. |
| Real PHP SMS HTTP transport against Postman simulation | **2/2 passed**, 7 assertions, 0.950 seconds; 3 mocked requests, 0 passed through. Provider acceptance, status lookup and rejection verified against fixture; no live SMS. |

Normal combined pass rate: **259/259 = 100%**; the two simulated HTTP integration tests are reported separately. Existing `tests/Fixtures/twilio.sim.yaml` was reused. Postman initially lacked permission to write its temporary proxy certificates; the approved escalated run completed and shut down its proxy. Simulation provides transport evidence, not external delivery. Full-run artifact: `storage/framework/testing/notification-complete-results.json` and `latest-backend-results.xml`.

FR-08 remains partial and the requirements score remains **81/100** until actual supported-provider acceptance/delivery is verified. No application data reset, real recipient test or queue drain was performed. Setup and worker instructions are in INSTALLATION_GUIDE.md. The old results below retain their original scope.

## Latest requirements implementation verification - 6 November 2026, 08:54 Asia/Manila

The user authorized applying the original DOCX findings. The implementation now allows staff listing create/update/delete in web and API, gives managers protected staff/customer administration with active create/edit forms, restores customer/staff date inputs, displays configured policies/privacy in active views, and refreshes idle Blade inventory every two seconds. Owners/peer managers are protected from manager modifications and privilege creation/escalation. No actual resort policies, payment account numbers or external-delivery credentials were invented.

| Check | Observed outcome |
| --- | --- |
| Full unfiltered backend | **231/231 passed**, 1,185 assertions, runner duration 27.025 seconds; JUnit time 26.922 seconds. |
| Original DOCX acceptance cases | All seven pass in the full suite; their acceptance assertions were unchanged. |
| Frontend | **18/18 passed**, three files, 6.60 seconds; includes a new actual public-page script test for two-second filtered availability refresh and DOM update. |
| Production build | Passed; 1.44 seconds. Optional `fontaine` warning remains. |
| Changed PHP formatting | Explicit-path Pint passed after applying formatting. |
| Blade compilation | View cache and clear passed. |
| Live public smoke check | `/resort` returned HTTP 200; both date inputs and Privacy notice were present. |
| Combined test pass rate | **249/249 = 100%**, not a code-coverage or requirements-completion claim. |
| Requirements evidence score | **81/100** under the existing weighted rubric. |

Evidence: `storage/framework/testing/latest-backend-results.xml` and `requirement-complete-results.json`. New `RequirementIntegrationTest` exercises manager protected-target/role denial through web and API, manager subordinate success/list privacy, staff category CRUD, account forms and safely escaped public/booking policy display. Existing role tests were changed only where the user explicitly authorized changing the underlying role behavior; blocked customer/staff account administration and manager escalation checks are preserved. No tests were skipped to obtain the result. The isolated SQLite configuration and disposable concurrency database were used; the application database was not reset.

Remaining external acceptance: MySQL, actual email/SMS delivery, real payment receiving-account configuration, resort hardware/network, staff usability, representative load, cross-client latency and approved operational/privacy procedures. Two-second polling is near-real-time refresh, not an instant server-push guarantee. The earlier failing audit below is historical; the current implementation resolves its four failures.

## Latest source-document audit — 6 November 2026, 08:29 Asia/Manila

The user supplied the actual DOCX path. Activity 2.1 text (all 26 IDs) was extracted and Activity 2.2's embedded diagram was visually inspected. This audit supersedes earlier assumptions that staff add/edit and manager user administration were obsolete expectations: they are explicitly in FR-01 and FR-12. The current application follows the more restrictive initial chat role matrix. No application permissions were changed during this audit.

Added `tests/Feature/DocumentRequirementsTest.php`: seven direct HTTP acceptance cases covering source-authorized listing CRUD, account creation/update/deactivation/role assignment, and date-search form accessibility. Owner/manager listing CRUD and owner account administration pass. Staff listing CRUD, manager account administration and customer/staff date-search controls fail. Existing tests remain present, including current-behavior security tests; their disagreement is now an explicit specification conflict, not a hidden regression.

| Check | Observed result |
| --- | --- |
| Document acceptance tests | **7 cases: 3 passed, 4 failed, 0 errors; 37 assertions.** |
| Complete unfiltered backend suite | **218 cases: 214 passed, 4 failed, 0 errors; 1,056 assertions; JUnit duration 22.039 seconds.** |
| Frontend (`npm.cmd test`) | **17/17 passed**, 2 files; 2.66 seconds. |
| Production build (`npm.cmd run build`) | Passed; 1.17 seconds. Optional `fontaine` optimization warning remains. |
| Combined test pass rate | **231/235 = 98.30%**; this is not requirements completion. |
| Source-based weighted requirement score | **72/100**, with 12 locally met IDs, 13 partial and 1 externally unverified. See scorecard/checklist. |

Commands: `php artisan test --compact tests/Feature/DocumentRequirementsTest.php --log-junit storage/framework/testing/document-acceptance-results.xml`; `php artisan test --compact --log-junit storage/framework/testing/latest-backend-results.xml`; `npm.cmd test`; `npm.cmd run build`. Exit code 1 is expected for both backend audit runs because real acceptance gaps remain. No failing test was skipped or weakened. Explicit-path Pint for the new PHP test passed. Database tests use isolated SQLite; no application data reset or booking/payment mutation was performed.

Failure details:

1. FR-01 staff case: POST listing returns 403 instead of the required successful creation; staff add/update are forbidden by current route/policy rules.
2. FR-12 manager case: POST account returns 403 instead of successful administration; current routes are owner-only.
3. FR-02 customer: active public search lacks `name="check_in"` and `name="check_out"` controls.
4. FR-02 staff: active staff inventory search lacks those date controls. Backend date-query tests still pass.

Evidence: `storage/framework/testing/document-acceptance-results.xml`, `latest-backend-results.xml`, `document-performance-results.json`, and `requirements-source/source.json` plus `requirements-source/image1.png`. Frontend unit tests mostly exercise the retained Vue component/client; their passing result does not certify feature completeness of the restored default Blade interface.

### Fresh local HTTP performance probe

Conditions: actual Herd site `http://nextgen.test`, developer Windows machine, small current SQLite dataset, six sequential requests per endpoint and 16 public listing requests with eight concurrent Python workers. Time includes complete HTML/JSON response bytes, excludes browser rendering/assets, actual resort network, authenticated workflows and live integrations. All 34 requests returned HTTP 200.

| Endpoint/check | Mean | Maximum |
| --- | ---: | ---: |
| Login HTML `/` (6 requests) | 137.03 ms | 422.15 ms |
| Public HTML `/resort` (6 requests) | 60.09 ms | 84.61 ms |
| Public listing API (6 requests) | 56.95 ms | 92.68 ms |
| Listing API, 8 workers/16 requests | 179.69 ms | 242.36 ms |

Concurrent wall time was 437.32 ms. This proves only a small local read workload; it does not fully satisfy PR-01 or PR-02 under normal resort conditions. PR-03 has synchronous database changes but delayed polling (5 seconds on Blade resource pages, 10 seconds on Vue); Blade public inventory has no shared polling. Real-time cross-client visibility is not verified.

### Historical results below

Earlier green suites predate the new document acceptance tests. They remain historical test results, not claims of source compliance.

## Latest full verification — 6 November 2026, 08:20 Asia/Manila

The user requested correction of the five failing permission expectations. They conflicted with the specified owner-only account administration and staff listing restrictions. The tests now verify allowed staff browsing/deletion, denied staff creation/editing, and denied manager account administration with unchanged database records. The successful listing-creation matrix covers owner and manager. Two additional owner account-creation/edit cases preserve success-path coverage for both staff and manager accounts. Assertions were strengthened rather than removed; no tests were skipped. Application permissions and business logic were unchanged.

| Check | Actual result |
| --- | --- |
| Full unfiltered backend suite | **211/211 passed**, 1,019 assertions, 18.770 seconds. |
| Frontend suite | **17/17 passed**, 2 files, 3.10 seconds. |
| Combined automated pass rate | **228/228 = 100%**. This does not measure code coverage or requirements completion. |
| Changed PHP formatting | Explicit-path Pint passed after formatting one test file's line endings. |
| Production build | Most recent run at 08:16 passed (1.80 seconds); no frontend implementation changed afterward. |

Latest backend evidence: `storage/framework/testing/latest-backend-results.xml`. Tests use isolated in-memory SQLite and a disposable concurrency database. Application data was not reset. Real GCash/bank receiving accounts, MySQL, live notification delivery, and original DOCX mappings remain unverified. The earlier failed assessment is preserved below for transparency; its JUnit artifact has been superseded by the successful run.

## Earlier full verification — 6 November 2026, 08:16 Asia/Manila

This run used the existing unfiltered backend suite and both frontend test files. No application code, permissions, or tests were changed for this assessment. Backend tests use the isolated SQLite configuration in `phpunit.xml`; concurrency uses a disposable test database. The application database was not reset.

| Check | Actual result |
| --- | --- |
| `php artisan test --compact --log-junit storage/framework/testing/latest-backend-results.xml` | 209 tests: 204 passed, 4 failures, 1 error; 955 assertions; runner duration 20.477 seconds. |
| `npm.cmd test` | 17/17 tests passed across 2 files; 4.58 seconds. |
| `npm.cmd run build` | Passed; Vite build 1.80 seconds. Optional `fontaine` warning remains. |
| Combined automated pass rate | 221/226 = **97.79%**. This is a test pass rate, not a requirements-completion rating or code-coverage measurement. |

Outstanding backend cases:

- `ResourceManagementTest::test_authorized_roles_can_open_the_room_form_and_save_a_room` (staff dataset): expects staff creation access, receives 403.
- `ResourceManagementTest::test_staff_can_browse_and_manage_rooms_as_required_by_the_srs`: expects staff creation/edit controls.
- `ResourceManagementTest::test_empty_room_list_gives_staff_a_useful_empty_state`: expects a staff creation link.
- `StaffDashboardTest::test_active_staff_can_open_the_staff_dashboard`: expects an Add rooms action for staff.
- `AccountLifecycleTest::test_manager_can_create_and_edit_staff_but_cannot_escalate_privileges`: expects manager account creation; current owner-only authorization prevents creation, then the test cannot find the account.

Staff deletion is allowed and its new deletion tests pass; creation/edit permissions remain separate. No tests were skipped, removed, or changed to improve this result. The five cases require reconciliation with the intended role rules. Live GCash/bank accounts, actual email/SMS delivery, MySQL, fresh browser workflows and load measurements were not verified in this run. Historical results below retain their original scope and dates.

Recorded during implementation on 6 November 2026 (Asia/Manila). These are observed results, not target or estimated results.

## Environment

Windows / PowerShell; PHP 8.3.33; Laravel 13.40.0; PHPUnit 12.5.43; Node 22.23.4; Vue 3.5.45; Chart.js 4.6.1; Vite 8.3.5; Vitest 5.1.0; Postman CLI 1.80.0. Normal backend tests use isolated in-memory SQLite. Concurrency uses a disposable SQLite file. The existing application database is SQLite and was not replaced with MySQL. No running MySQL service or verified connection was available.

## Executed checks

| Check | Observed outcome |
| --- | --- |
| Original backend baseline | 78 passed, 442 assertions, 16.129 seconds. |
| New feature suites before concurrency addition | 90 passed, 353 assertions, 15.159 seconds. |
| Two-process booking concurrency test | 1 passed, 7 assertions, 3.616 seconds. Exactly one booking persisted; the other process returned conflict. |
| Latest complete backend suite | **178 tests: 173 passed, 4 failures, 1 error; 817 assertions; 19.687 seconds.** Not a green suite. JUnit evidence: `storage/framework/testing/phpunit-results.xml`. |
| Added backend coverage in that full run | **100 added feature/concurrency cases pass, 398 assertions, zero failures/errors.** Verified by filtering the JUnit artifact to the ten added feature classes. Existing tests were preserved. |
| Vitest | **17 passed across 2 files**, latest run 2.51 seconds. Includes component mounting, login-first rendering, API errors, escaped listing text, permissions, pricing and CSRF client headers. |
| Production Vite build | Passed, latest recorded build 1.08 seconds. Resort JS 322.58 kB / 110.42 kB gzip; resort CSS 35.75 kB / 7.51 kB gzip after removing unused welcome/demo markup. |
| Chrome public responsive checks | **4 checks passed** at 1440×1000 and 390×844: login-first rendering, no horizontal overflow, public navigation and date filters. Screenshots inspected. |
| Chrome isolated end-to-end workflow | **12 checks passed**: guest booking/lookup, owner dashboard/confirmation, cash payment/receipt PDF, reschedule/cancel, customer directory, reports/chart, listing CRUD, owner-created manager, staff restrictions, manager dashboard/restrictions. |
| Postman SMS HTTP transport simulation | **2 tests passed, 7 assertions, 1.820 seconds**; 3 HTTP requests mocked, 0 passed through. POST 201 queued acceptance, GET 200 delivery status, POST 400 rejection. |
| Live local guest dashboard API probe | Actual HTTP 401 without a session. |
| Live local mutation without CSRF probe | Actual HTTP 419. CSRF was not disabled for this check. |
| Schema migration status | All 16 current migrations applied on the existing local SQLite database; fresh isolated browser databases also migrated/seeded successfully. |
| API route discovery | 31 `/api/v1` routes registered. |
| PHP formatting | Required `--dirty` command was attempted and refused because this checkout has no Git repository. Explicit-path Pint formatting completed; follow-up changed-path formatting passed. |

The 100 added feature/concurrency cases are separate from the 78 original tests. The local provider transport suite is explicitly invoked outside the default Feature/Unit directories because it requires a running proxy. It was executed successfully, not silently skipped to produce the normal suite result. Browser scripts use installed Chrome's local debugging protocol and run outside PHPUnit/Vitest; they are not added to the backend test count. The workflow server used a separate SQLite file under `storage/framework/testing`, dummy seed accounts, array mail and disabled SMS. It did not operate on application/production records.

## Preserved legacy test conflicts

The complete backend run remains red. No existing test was removed, skipped or weakened. Remaining failures concern earlier permissions/UI expectations:

- `ResourceManagementTest::test_authorized_roles_can_open_the_room_form_and_save_a_room` — staff dataset expects listing creation access; current owner/manager restriction returns 403.
- `ResourceManagementTest::test_staff_can_browse_and_manage_rooms_as_required_by_the_srs` — expects a staff listing-creation link and edit access; current frontend/backend omit/refuse those actions.
- The resource empty-state test expects a staff listing-creation link, which is now hidden.
- `StaffDashboardTest::test_active_staff_can_open_the_staff_dashboard` — expects an Add rooms action for staff. Staff dashboard itself is accessible; listing creation is restricted.
- `AccountLifecycleTest::test_manager_can_create_and_edit_staff_but_cannot_escalate_privileges` — expects manager account creation. Current owner-only administration rejects the request; the test then raises a model-not-found error when looking for the uncreated account.

These conflicts require review against the missing original requirements and the new role matrix. The new authorization tests verify that staff cannot mutate listings and managers cannot administer accounts. Restoring permissions just to satisfy the older tests would invalidate those requirements. The full-suite result is not represented as 100% passing.

Actual implementation defects discovered and fixed during testing included inconsistent report money serialization, missing valid usernames in new test data, SQLite date serialization breaking adjacent stays after an attempted query optimization, a same-day occupancy counting edge case, the local SMS fixture's form-body parsing, UTC-versus-Philippine payment-day validation, UTC shifting of date-only booking JSON, stale booked labels blocking otherwise open dates, missing sample photos, and unsupported legacy seed categories. Browser helper failures from a stale test cookie and a navigation selector were corrected without weakening assertions. Relevant tests were rerun after fixes. The mobile login form was moved above its welcome panel after screenshot review.

Screenshots and the generated receipt PDF are under `storage/framework/testing/screenshots`: login desktop/mobile, public resort desktop/mobile, owner dashboard/reports, staff dashboard, manager dashboard, and `e2e-receipt.pdf`. These show test/sample data. Full keyboard accessibility, every settings/gallery/notification form, mobile management workflows and comprehensive print layout review remain outstanding.

## HTTP performance measurements

Conditions: local Windows PHP development server on loopback port 8012; existing small SQLite dataset; built assets; PowerShell Invoke-WebRequest; 12 sequential requests per endpoint; no concurrency, browser rendering, image download, external mail, or internet transit included.

| Endpoint | Requests | Minimum | Mean | Maximum |
| --- | ---: | ---: | ---: | ---: |
| Login HTML `/` | 12 | 946.21 ms | 1058.14 ms | 1612.29 ms |
| Public resource JSON `?guests=2` | 12 | 991.21 ms | 1065.13 ms | 1189.90 ms |

These responses were below 3 seconds under those narrow conditions. They do not verify full browser page loads, the document's PR IDs, representative-volume MySQL behavior, sustained concurrent users, or production latency. Availability polling is configured for 10-second refresh, but browser-visible refresh timing has not been measured.

## Dependency audit

The first audit reported five moderate development dependency advisories. Vue Test Utils was changed to npm's recommended 2.4.11 and a non-force `npm audit fix --ignore-scripts` was run. **Four moderate transitive development advisories remain** through `js-beautify`, `editorconfig`, `glob` and `minimatch`; the compatible fix command did not resolve them. The report identifies glob post-timeout traversal and minimatch amplification denial of service. Frontend tests and the production build pass after the dependency change. No forced broad upgrade was applied, and these findings remain documented for review.

The Vite build also warns that optional font fallback optimization needs `fontaine`. The build succeeds; that optional optimization package was not added.

## Not verified

- Original DOCX requirements, OR/PR/SR/CP mappings, and use-case diagram.
- MySQL fresh setup, isolated MySQL tests and genuine MySQL concurrency.
- Real SMTP acceptance/inbox delivery, real Twilio credentials/sender approval/carrier delivery.
- Complete focus management/accessibility audit, all management forms/mobile workflows and comprehensive report print output. The browser checks listed above passed; a receipt PDF was generated.
- Representative-load performance, query plans at scale, image re-encoding/optimization, backup restoration and privacy retention procedures.
- Legal/privacy certification or operational readiness. Configurable notice support does not establish legal compliance.

Postman remains signed out and the repository is not bound to a Postman workspace. No owner mock discovery or cloud publication was performed. The local provider simulation is based on the public [Twilio Message resource](https://www.twilio.com/docs/messaging/api/message-resource), with public API discovery assistance. Laravel authentication/password handling followed the installed framework and [Laravel 13 documentation](https://laravel.com/docs/13.x/authentication). Frontend checks use [Vitest](https://vitest.dev/guide/) and [Vue Test Utils](https://test-utils.vuejs.org/guide/).
