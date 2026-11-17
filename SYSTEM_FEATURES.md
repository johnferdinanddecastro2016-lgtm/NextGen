# System features

## Customer website

Login opens first. Visitors can choose the resort website, read resort information and owner-configured contacts, browse rooms/cottages/function halls, view descriptions, capacity, amenities, primary photos and galleries, and search by dates, guest count, type, and price range.

Guests submit personal information, dates, capacity, requests, a required Cash/GCash/Bank Transfer preference, and acceptance of booking terms/privacy notice. The selected payment preference is saved with the pending reservation; payment is collected after resort confirmation. Prices are recalculated on the server. They receive a random booking reference and a separate private lookup key. Lookup and changes require both values. The raw key is returned once and is not stored. Lookups disclose a limited booking summary, not the full customer directory or payment details.

Cancellation releases dates. Rescheduling checks conflicts, deadlines, and revised price. Local policy defaults require owner review. Active Blade inventory refreshes every two seconds while visible and idle; retained Vue views refresh every ten seconds. These are polling intervals, not guaranteed instant delivery.

## Management

Owner, manager, and staff workspaces have real metrics, recent/upcoming stays, and booking activity. Owners/managers also see revenue and operational reports; staff API responses omit revenue aggregates. The Vue sidebar hides pages unavailable to the role, and backend middleware/policies enforce access separately.

Owners/managers/staff create/edit Room, Cottage, Function Hall and Pool listings, rates, amenities, capacity, photos/galleries, and active/archive status. Listing removal archives records with booking history. Staff can also create/edit/delete listings in the active interface and API, according to the approved DOCX. Legacy sample room categories are normalized to Room. Missing sample photos are not represented as existing assets.

All management roles can maintain customer details/history, create reservations, edit guest details, confirm, reschedule, cancel with reasons, and record arrivals/departures. The lifecycle supports pending, confirmed, checked-in, checked-out, cancelled, completed. Terminal and invalid transitions are rejected. Availability is date-based; a future booking does not permanently block other dates. Pending requests reserve dates until confirmed/cancelled; there is no automatic request expiry.

Booking operations lock the resource inside a database transaction. The local two-process test demonstrates one success and one conflict for overlapping attempts using SQLite. MySQL locking still needs execution evidence.

## Payments and reports

The customer selects Cash, GCash, or Bank Transfer before submitting a reservation request. The preference is saved while the request is pending. Once staff confirms it, Cash is paid at the resort and recorded by staff after receipt. If PayMongo credentials and webhook are configured, a customer with a confirmed GCash/Bank Transfer booking can enter the existing private booking lookup; it opens a hosted GCash or QR Ph checkout for the configured deposit. Only a matching signed provider webhook records that payment as paid. If the gateway is not configured, the confirmation email contains the configured account instructions and the guest sends proof to the resort; staff records it only after verifying the actual transfer. The site does not collect GCash/bank passwords or card numbers, and browser return URLs never mark a payment paid. Cash, GCash, and Bank Transfer are supported booking payment methods; card is not an online gateway method in this flow. Pending payments reserve balance; negative amounts, excess amounts, excessive decimal precision, duplicate provider IDs, and invalid booking states are rejected.

Owners can record a full refund of a paid payment after the real refund is verified externally. Refunded records are excluded from paid revenue. Payment history, remaining balances, printable record receipts, and audit actions are supported. Receipts are system acknowledgments, not provider confirmations or tax invoices. No partial-refund ledger or automated refund processing is implemented. Provider transactions are not live-verified until the resort supplies credentials and completes the provider dashboard/webhook setup.

Reports cover daily/weekly/monthly bookings, available spaces, booked spaces, cancellations, payment transactions, paid revenue, and occupancy. Date filters, search, tables, charts, CSV, and print/save-PDF through the browser are available. No server PDF library is installed. Booking-period reports use check-in dates. Occupancy uses room nights, excludes cancelled/pending stays, includes completed stays, and uses the current active room inventory denominator. Historical inventory snapshots are not available. Reports are limited to 366 days per request.

## Accounts, notifications, audit, policies

Owners create/update accounts, assign roles, activate/deactivate, and reset passwords. Managers can administer staff/customer accounts using connected create/edit forms and APIs; owner/manager targets, privileged role creation and escalation are blocked. The final active owner cannot be demoted or disabled. Changes revoke sessions. Login supports email/username, throttling, hashed passwords, session regeneration, logout, and broker-based password recovery.

Booking events queue Laravel email notifications after commit. Delivery records distinguish queued, local-only/not configured, accepted by transport, and failed. Owner retry is available for failed/unconfigured records in the active Notifications page, alongside filters and authenticated SMS status checks. Composite email transports are conservatively marked outcome_unknown so a local fallback is not claimed as external acceptance. Mail acceptance does not prove inbox delivery. Twilio SMS can be enabled through environment configuration; authenticated provider status lookup is supported. An ambiguous SMS connection timeout is marked outcome_unknown and is not automatically resent. No credentials or real delivery were available during verification.

Audit records contain actor, action, affected record, timestamp, and selected non-secret change details. Owner-only settings hold resort information, booking terms, check-in/out, cancellation/rescheduling rules, and privacy notice. Public customers always follow the published/default self-service windows. Staff/managers also follow notice windows once configured by the owner or environment; unreviewed defaults do not impose an invented staff operating policy. Owners can override and the audit marks the override. Cancellation still requires an explicit reason for management. The application uses Asia/Manila by default and serializes reservation/payment calendar dates without UTC shifting. Granular per-user permission grants are not implemented.

## Known limits

Read TEST_RESULTS.md, REQUIREMENTS_CHECKLIST.md and REQUIREMENTS_SCORECARD.md. The four document acceptance failures are fixed; all seven source tests now pass. MySQL execution, real email/SMS delivery, exhaustive accessibility/mobile workflows, actual resort hardware/network, staff usability, operational privacy/backup procedures and approved actual policies remain unverified. Active customer/detail/booking views display configured policy times, terms and privacy notice; defaults remain clearly labelled. English satisfies CP-01. No complete-system or legal-compliance certification is claimed.
