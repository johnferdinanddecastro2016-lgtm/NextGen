# API documentation

## Session contract

Base path: `/api/v1`. These same-origin JSON endpoints use the Laravel `web` middleware, database sessions, and CSRF protection. They do not accept API keys or bearer tokens. Send `Accept: application/json`, retain session cookies, and send `X-CSRF-TOKEN` on POST/PUT/PATCH/DELETE.

1. Load the application and call `GET /session` with cookies enabled.
2. Retain the returned `csrf` value.
3. Call `POST /login` with `login` (username/email) and `password`.
4. Replace the CSRF value with the returned value after session regeneration.
5. Use the authenticated session for allowed operations; `POST /logout` invalidates it.

The first-party client is `resources/js/resort-api.js`. Session responses contain the public policy settings and a safe user serialization; password hashes and remember tokens are hidden.

Management list endpoints use Laravel pagination: `data`, `current_page`, `last_page`, `total`, and links. `page` selects a page. `q` searches supported names/references. Lists are ordered deterministically. Public inventory uses pages of 12; bookings/customers/payments/users use 15; audits/deliveries use 20.

## Public endpoints

| Method | Path | Input and behavior |
| --- | --- | --- |
| GET | `/session` | Current safe user, public policies, CSRF token. |
| POST | `/login` | `login`, `password`; throttled to 6 requests/minute. Returns safe session data. |
| POST | `/logout` | Authenticated session required. Returns replacement CSRF token. |
| GET | `/resources` | Optional `check_in`, `check_out` (paired YYYY-MM-DD), `guests`, `type`, `min_price`, `max_price`, `q`, `page`. Returns active public listings with amenities/gallery paths. |
| POST | `/reservations` | Guest reservation fields below. Returns 201 with reference, one-time secret, pending status and total. 10/minute. |
| POST | `/lookup` | `reference`, `secret`. Returns limited reservation/payment-balance summary. Invalid pair returns 404. 10/minute. |
| POST | `/reservation-change` | `reference`, `secret`, `action=cancel` or `reschedule`; reschedule requires dates. Enforces self-service policy deadline and availability. 10/minute. |

Guest reservation JSON:

```json
{
  "resource_id": 1,
  "guest_name": "Sample Guest",
  "guest_email": "guest@example.test",
  "guest_phone": "09171234567",
  "guest_address": "Optional address",
  "check_in": "2030-12-01",
  "check_out": "2030-12-03",
  "guests": 2,
  "payment_method": "gcash",
  "notes": "Optional special requests",
  "privacy_consent": true
}
```

`payment_method` is required for public reservation requests and accepts `cash`, `gcash`, or `bank_transfer`. The selected value is stored as the booking's payment preference; it does not create a payment or mark the booking paid.

The client cannot choose status, total, creator, or lookup hash. Total is server rate multiplied by billable days, minimum one day. Dates cannot begin in the past. Guest count cannot exceed capacity. Pending requests block dates, so repeated overlapping POSTs return validation errors rather than a second booking. Save the secret securely; lookup does not accept email alone. Never put the private secret in a URL or shared screenshot.

## Staff, manager, owner endpoints

All endpoints in this table require an active management account.

| Method | Path | Contract |
| --- | --- | --- |
| GET | `/dashboard` | Database metrics, booking activity, recent/upcoming records. Revenue omitted for staff. |
| GET | `/customers` | Search/paginated contact directory and booking counts. |
| POST | `/customers` | `name`, `email`, `phone`, optional `address`; returns saved record (200). |
| PUT | `/customers/{customer}` | Same fields; directory updates retain historical booking snapshots. |
| GET | `/bookings` | `q`, optional `status`, `customer_id`, `page`; includes resource and paid sum. |
| GET | `/bookings/{booking}` | Full authorized booking with resource, customer, payments; lookup hash hidden. |
| POST | `/bookings` | Guest reservation fields; server records walk-in source. Returns 201. |
| PATCH | `/bookings/{booking}` | Validated status, paired dates, guest name/email/phone, guests, notes, cancellation reason. |
| GET | `/payments` | Search/paginated history; optional `booking_id`. |
| POST | `/payments` | `booking_id`, positive amount with at most 2 decimal places, `method`, `paid_at`, transaction `reference` unless cash. Returns 201. |
| PATCH | `/payments/{payment}` | `status=paid/failed`, required `review_notes`. Only pending payments may be reviewed. Owner may change paid to refunded. |

Booking status path: pending → confirmed → checked-in → checked-out → completed. Pending/confirmed may be cancelled. Compatibility management operations also allow confirmed → completed. Cancelled/completed bookings cannot be revived or rescheduled. Cancellation requires a reason for management users. Rescheduling rechecks overlap and prevents reducing the price below paid plus pending payment amounts.

Payment methods: `cash`, `gcash`, `bank_transfer`, `card`. Cash records become paid when received by staff. Manual external transfers remain pending until reviewed; configured hosted checkout is recorded as paid only after a verified provider webhook. Pending amounts reserve balance. Refunds are recorded only after an external refund is completed. Never submit PAN/CVV or other sensitive card data.

## PayMongo hosted checkout

Customers choose Cash, GCash, or Bank Transfer when submitting a public reservation. The selection is saved as the booking's payment preference. After staff confirms a GCash or Bank Transfer reservation, an authenticated-by-reference-and-secret `POST /api/v1/lookup` starts or resumes the configured PayMongo hosted checkout. GCash uses the GCash channel; Bank Transfer uses QR Ph. The provider secret key is used only server-side. Checkout creates a pending payment row with a provider session ID; it is marked paid only after a valid `checkout_session.payment.paid` webhook matches the stored session, expected amount, and PHP currency. The success/cancel return URL does not change payment status. Staff cannot manually mark provider checkout rows as paid. Without gateway credentials, the confirmation email sends the resort's configured transfer details, and staff records GCash/bank payments only after verifying the real transfer. Cash is recorded by staff after it is received. The authenticated staff `POST /payments` management endpoint accepts the booking's selected method, amount, date, and (for GCash/bank) transaction reference.

Webhook: `POST /webhooks/paymongo` (public provider callback, CSRF-exempt only for this route, rate-limited, and protected by the PayMongo `Paymongo-Signature` HMAC). Configure `PAYMONGO_SECRET_KEY` and `PAYMONGO_WEBHOOK_SECRET` in `.env`. The URL must be public HTTPS for the provider to deliver callbacks. If either credential is missing, checkout is disabled and the UI falls back to manual transfer proof and staff review. Bank transfer checkout uses QR Ph, not collection of banking credentials. Live transactions require provider onboarding, enabled channels, valid live keys, and registered production webhooks.

## Management listing and owner/manager report endpoints

| Method | Path | Contract |
| --- | --- | --- |
| POST | `/resources` | Create listing, returns 200. ResourcePolicy permits owner, manager and staff. |
| POST | `/resources/{resource}` | Update listing, multipart-friendly. |
| DELETE | `/resources/{resource}` | Deletes unbooked listing; archives if any booking history exists. |
| DELETE | `/resources/{resource}/images/{image}` | Removes a gallery image only if it belongs to the listing. |
| GET | `/reports` | `type`, `from`, `to`, optional `q`, `format=csv`. Owner/manager only. |

Listing fields: required `name`, `type` (`Room`, `Cottage`, `Function Hall`, `Pool`), `description`, `capacity` (1–10000), decimal `rate`, `status` (`available`, `maintenance`, `archived`); optional `amenities[]`, `image`, `gallery[]`. Files must be JPG/PNG/WebP images, at most 2 MB each; at most 8 gallery files per request. URLs use public storage paths. Management can request `all=1` on listing search to include archived records; public/customer users cannot use this to disclose them.

Report types: `daily`, `weekly`, `monthly`, `available`, `booked`, `cancelled`, `payments`, `revenue`, `occupancy`. Maximum date span: 366 days. JSON includes rows, grouped counts, paid revenue (decimal string), and occupancy metrics when requested. Booking period reports use check-in date. Availability/occupancy end date is checkout (exclusive); a same-day interval represents one day. Payment/revenue dates are inclusive. Revenue excludes pending/failed/refunded rows. CSV formula-like text is escaped. Print/save-PDF is a frontend/browser feature; no server PDF endpoint is advertised.

## Owner/manager account endpoints

Managers may create/update staff/customer accounts and assign staff/customer roles. They cannot create owner/manager accounts, edit themselves or protected administrator accounts. Their list returns only subordinate roles. Shared UserPolicy and controller checks apply to both API and web forms. Owner access retains last-owner protection.

| Method | Path | Contract |
| --- | --- | --- |
| GET | `/users` | Search/paginated safe user data. |
| POST | `/users` | `name`, `username`, `email`, `role`, `is_active`, password and confirmation (min 12). Returns 200. |
| PUT | `/users/{user}` | Same fields; blank password preserves current password. Revokes sessions. Last active owner protected. |

## Owner-only endpoints

| Method | Path | Contract |
| --- | --- | --- |
| PUT | `/settings` | Validated resort/contact, times, numeric notice windows, terms, policies, privacy notice. Read current values from `/session`. |
| GET | `/activity` | Search/paginated audit records. |
| GET | `/notifications` | Search/paginated event/channel/status/attempts history. |
| POST | `/notifications/{delivery}/retry` | Requeues failed/not-configured only. Accepted/delivered/outcome-unknown are not automatically resent. |
| POST | `/notifications/{delivery}/refresh` | SMS only; authenticated provider GET verifies current message status. |

Policy keys: `resort_name`, `introduction`, `contact_email`, `contact_phone`, `address`, `check_in_time`, `check_out_time`, `cancellation_notice_hours`, `reschedule_notice_hours`, `booking_terms`, `cancellation_policy`, `rescheduling_policy`, `privacy_notice`. Times use HH:MM. Notice windows are integers 0–8760.

## Errors and limits

Validation: 422 with `message` and `errors` keyed by field. Unauthenticated JSON: 401. Insufficient role: 403. Missing or inaccessible keyed record: 404. CSRF failure: 419. Throttle: 429. Provider status lookup failure: 502. Do not automatically retry booking/payment POSTs after ambiguous network failures; check recorded state first.

No generic idempotency-key protocol or externally supported token API is implemented. Same-origin browser sessions are the supported integration. Database unique references and locked payment balances prevent ordinary duplicate/excess records; a simultaneous uniqueness-constraint race still needs explicit conflict-response verification. Reports are bounded by dates but exports are not streamed from a database cursor. Use representative volume tests before large deployments.

Password recovery remains in web routes: GET/POST `/forgot-password`, GET `/reset-password/{token}`, POST `/reset-password`. Requests are throttled and responses do not disclose account existence.

Legacy web routes remain for compatibility, under the same role restrictions. `php artisan route:list --except-vendor` is the authoritative route list. Postman CLI was signed out; no external workspace or public documentation was published.

## Delivery management in the active UI

Owner-only `GET /notifications` renders the delivery log with optional `q` and `channel=email|sms` filters. Its actions use the existing owner-only notification APIs with session cookies and CSRF. SMS status lookup connection failures return sanitized HTTP 502 and preserve the previous state. Composite email transport acceptance is recorded as outcome_unknown until externally verified; log/array transports remain not_configured.
