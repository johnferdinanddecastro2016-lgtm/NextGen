# Requirements checklist ? source-based audit

Source: `C:\Users\johnf\Downloads\Activity_2_1_2_2_Requirements_and_UseCase_coded-3.docx`, Activity 2.1 and Activity 2.2. Read on 6 November 2026. SHA-256: `6EF2E0BCD2CE4958227A3F0DC9834AD60D345C2E358E527455B2C870D97C64F1`. All 26 coded requirements were extracted; the embedded diagram was visually inspected. Source text/hash and diagram extraction are in `storage/framework/testing/requirements-source`.

This supersedes earlier statements that the source was unavailable. Met = direct implementation and meaningful local verification; partial = an implementation or acceptance gap remains; unverified = required external evidence is absent. Met locally does not certify deployment, privacy compliance, or MySQL. Wording below is condensed from the source.

## Activity 2.1 ? functional requirements

| ID | Source requirement | Result | Implementation and evidence / gap |
| --- | --- | --- | --- |
| FR-01 | Authorized staff and owner/manager add, update, remove room/facility name, type, rate, description, capacity and photo. | Met locally | Owner, manager and staff can add/update/remove rooms and facilities through web routes and API policies. DocumentRequirementsTest and staff category API checks pass; booking-history retention remains enforced. |
| FR-02 | Customers and staff search/view available rooms/facilities by date. | Met locally | Active customer and staff inventory pages now expose paired date inputs connected to existing availableBetween queries. Both unchanged DOCX UI acceptance checks pass, together with overlap/adjacency tests. |
| FR-03 | Show name, rate, description, availability status and photo to customers/staff. | Met locally | `customer/show`, `resources/show`, resource image upload/storage. `ResourceManagementTest`, `ResourceGalleryTest` and prior desktop/mobile screenshots verify rendered fields, escaping and photos. This requirement does not require a gallery. |
| FR-04 | Staff record full name, contact number, address and email. | Met locally | `BookingController`, `BookingWorkflow`, `Customer`, API customer methods. `SrsRequirementsTest::test_guest_details_are_recorded_and_invalid_dates_are_rejected` and `ResortApiTest` customer/history case. |
| FR-05 | Staff and owner/manager create, record and manage reservations. | Met locally | `BookingWorkflow`, web/API booking controllers, booking views. `RoomBookingTest`, `SrsRequirementsTest`, `ResortApiTest`, plus two-process `BookingConcurrencyTest`. MySQL remains an integration gap, not proof against the local workflow. |
| FR-06 | Staff confirmation automatically updates availability. | Met locally | `BookingWorkflow::update/syncAvailability`, resource date scope. Confirmation/cancellation, future/adjacent stays and scheduled refresh cases in `SrsRequirementsTest` pass. |
| FR-07 | Staff record payments using cash, GCash, bank transfer and card. | Met locally | `PaymentController`, API payment methods, payment models/views. All four methods in `SrsRequirementsTest`/`ResortPaymentTest` pass. Manual recording/verification satisfies recording; no gateway is claimed. Customer GCash/bank proof submission additionally needs real receiving-account configuration. |
| FR-08 | Send confirmation/status notifications via SMS or email. | Partial | `BookingStatusNotification`, `DeliverBookingNotification`, `NotificationDelivery`, `SmsGateway`. Queue/worker/local mail, retry and provider-contract tests pass. No verified real SMTP/SMS customer delivery; local log/array mail is not delivery. |
| FR-09 | Owner/manager daily/weekly/monthly booking, available/booked rooms and revenue reports. | Met locally | `DashboardController::reports`, API report methods, report view/CSV. `SrsRequirementsTest` periods/CSV and `ResortApiTest` report/refund calculations pass. |
| FR-10 | Owner, manager and staff log in before management access. | Met locally | Auth/session controllers, role/active middleware. `RoomBookingTest`, `PasswordRecoveryTest`, `ResortSecurityTest`; guest API 401 and CSRF checks. |
| FR-11 | Customers and staff cancel/reschedule existing bookings. | Met locally | `BookingController`, `PublicBookingController`, `BookingWorkflow`. Ownership, policy-window, cancellation release, conflict preservation and reschedule totals tests pass. Public detail-page booking/lookup navigation still needs broader UX work; authenticated customer workflow is tested. |
| FR-12 | Owner/manager create, update, deactivate users and assign roles. | Met locally, protected administration | Manager and owner account creation/update/deactivation/role-assignment cases pass. Active Users navigation and create/edit forms are connected. Managers administer staff/customer accounts only; owner/manager targets and privilege escalation are refused by shared UserPolicy and both APIs. |

## Activity 2.1 ? non-functional requirements

| ID | Source requirement | Result | Evidence / remaining verification |
| --- | --- | --- | --- |
| OR-01 | Accessible by desktop/mobile browser. | Met locally | Earlier Chrome review: 34 desktop/mobile page views, no rendering/page-width overflow, mobile menu works; `storage/framework/testing/ui-polish/review.json`. Not an exhaustive browser/device matrix. |
| OR-02 | Compatible with the resort's existing internet/hardware. | Unverified | Actual resort hardware, browsers and internet connection have not been supplied or tested. Local developer hardware cannot establish this. |
| OR-03 | Simple for staff with minimal technical training. | Partial | Consistent forms, feedback and navigation; no actual staff usability session or task-completion evidence. |
| OR-04 | Maintainable; supports updates/features. | Partial | Laravel structure, docs and regression tests support maintenance. Both Blade and retained Vue permissions are synchronized; broader maintainability/change exercise remains unverified. |
| PR-01 | Pages load within 3?5 seconds under normal network conditions. | Partial | Six local requests each for login/public HTML/listing JSON: max 422.15/84.61/92.68 ms. These measure HTTP body completion, not full rendered pages or the resort's normal network. |
| PR-02 | Multiple concurrent users without significant slowdown. | Partial | 16 anonymous listing requests, 8 concurrent workers, all 200, mean 179.69 ms/max 242.36 ms; two-process booking-conflict test passes. Not authenticated mixed-user sessions, production volume or resort-network load. |
| PR-03 | Availability updates in real time. | Partial | Blade customer/staff inventory and staff details now refresh every two seconds while visible and idle. Vitest verifies filtered URL fetch and DOM replacement. Vue remains at ten seconds. This is polling, not server push; actual cross-client latency under resort conditions is unmeasured. |
| SR-01 | Username/password for staff/admin access. | Met locally | Auth controllers, hashed passwords, inactive-account and username/email login tests pass. |
| SR-02 | Restrict management by owner/manager/staff role. | Met locally | Role middleware plus ResourcePolicy/UserPolicy enforce source-authorized staff CRUD and protected manager administration. Customer/staff account administration and manager owner/peer escalation remain blocked; denied writes preserve records. |
| SR-03 | Protect customer contact/payment information. | Partial | Ownership restrictions, private proof files, receipt authorization, safe validation, session/CSRF protection and sanitized logs tested. Production TLS/host controls, retention/access procedures and operational data handling remain unverified. |
| SR-04 | Log user actions such as booking changes/cancellations. | Met locally | `Activity`, workflow/controller audits and owner log endpoint. Booking/payment/user/resource action records and policy overrides verified in feature tests. |
| CP-01 | English and/or Filipino for local users. | Met locally | Default interface is English; rendered UI tests/screenshots confirm English labels. Source says ?and/or?; bilingual switching is not required. |
| CP-02 | Comply with RA 10173 in handling personal information. | Partial, not legally certified | Configured privacy notice is now displayed and safely escaped in active public/detail/booking views. Private receipt/ownership safeguards remain tested. Approved notice, retention procedures, operational responsibilities and legal review remain outstanding. |
| CP-03 | Reflect actual resort policies, including check-in/out and cancellation. | Partial | Configured check-in/out, terms and cancellation/rescheduling text now appear in active customer and booking views. Deadline rules are tested. Actual resort policies still require owner approval; draft defaults are clearly labelled. |

Summary: **16 met locally, 9 partial, 1 unverified** across 26 IDs. Partial is not full acceptance. Weighted score is in `REQUIREMENTS_SCORECARD.md`.

## Activity 2.2 ? use-case diagram

The diagram contains Customer, Staff and Owner/Manager (Admin), with 13 named cases and plain actor associations. No include/extend stereotypes were visible. It groups owner and manager as one actor; the implementation separates their access. Related source conflicts above must be resolved before claiming diagram completion.

| Use case | Result / evidence |
| --- | --- |
| Login | Met locally; login/role/session tests. |
| Search/View Available Rooms by Date | Met locally; working paired date inputs in both active interfaces and date-engine tests. |
| Create & Record Booking | Met locally; authenticated customer/staff and management creation tests. Public guest API exists; default public navigation is less complete than Vue. |
| Record Payment (Multiple Methods) | Met locally; four manual recording methods and verification tests. |
| Cancel/Reschedule Booking | Met locally; ownership, policies and conflict tests. |
| View Room/Facility Details | Met locally; records, prices, status and images. |
| Send Confirmation & Status Notifications | Partial; local transport tested, live delivery absent. |
| Add/Update/Remove Room/Facility Info | Met locally; staff, manager and owner CRUD authorized and tested. |
| Manage Bookings/Reservations | Met locally; role-authorized workflows. |
| Record Customer/Guest Information | Met locally; persistence/validation/history tests. |
| Generate Reports | Met locally; owner/manager periods/CSV/revenue tests. |
| Manage User Accounts | Met locally; owner administration and protected manager staff/customer administration tested. |
| Automatically Update Room Availability | Database updates verified; visible idle Blade pages poll at two seconds. Cross-client real-time acceptance remains partial. |

## Latest implementation and remaining acceptance work

The user authorized implementation of the audited gaps. All seven original document acceptance tests now pass unchanged; 231 backend and 18 frontend tests pass in the complete run. Added manager escalation protection, active account forms, staff category CRUD and policy display tests. No database reset.

1. Completed locally: staff listing CRUD, protected manager administration and active customer/staff date search.
2. Completed locally: active policy/privacy display and two-second idle inventory refresh; real-time server push is not claimed.
3. Owner approval is still needed for actual resort policy/privacy text and receiving-account details; no values were invented.
4. Configure real SMTP/SMS and approved test destinations before claiming actual customer delivery.
5. Verify MySQL, resort hardware/network, staff usability, representative sessions, cross-client update latency and legal/operational privacy procedures.
