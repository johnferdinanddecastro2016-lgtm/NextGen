# Database documentation

The schema is relational and MySQL-oriented. This environment currently runs the existing SQLite local database. A fresh MySQL migration and the MySQL test suite have not been executed.

| Table | Purpose and important relationships |
| --- | --- |
| users | Authentication, username/email, password hash, owner/manager/staff role, active flag, soft deletion. Historical customer accounts use role user. |
| customers | Contact records: name, email, phone, address. A customer has many bookings. Email is indexed, not unique; shared contacts and separate guest records are permitted. |
| resources | Unified room/facility inventory: Room, Cottage, Function Hall, Pool. Description, decimal rate, capacity, amenities JSON, image, active flag and operational status. |
| resource_images | Gallery photos; foreign key to resource. Images are public listing assets. |
| bookings | Customer and resource foreign keys, unique public reference, hidden SHA-256 lookup hash, guest snapshots, dates, count, status, total/deposit, requests, creator. |
| payments | Booking foreign key; amount, method, paid/pending/failed/refunded status, date, reference, reviewer/submission fields. Private legacy proof path. |
| notification_deliveries | Booking foreign key; event, channel, attempts, status, sanitized failure reason, provider message reference. |
| notifications | Existing legacy notification data; separate from the new delivery history. |
| activities | Audit actor, action/type, subject type/ID, description and selected change details, timestamps. |
| resort_settings | Unique setting key and owner-configured string value. Defaults are provided when absent. |
| sessions | Laravel database sessions. Enable SESSION_ENCRYPT for encrypted payloads. |
| password_reset_tokens | Laravel password reset broker tokens. |
| jobs / failed_jobs / job_batches | Database queue processing and failure records. |
| cache / cache_locks | Laravel cache and lock infrastructure. |

## Reservation rules

A booking belongs to one space. Multi-room reservations use separate booking records; no multi-item cart is implemented. Guest contact snapshots preserve the booking's historical contact information even if a customer directory record is edited. Editing a directory contact does not silently rewrite historical bookings.

Stays use half-open intervals: arrival is included, checkout is excluded. Same-day visits reserve one day and are billed for one day. The scope handles same-day reservations specially. Pending, confirmed, and checked-in bookings block overlapping requests. Cancelled bookings release dates. Completed/checked-out records remain for history and reports.

`BookingWorkflow` locks/writes the parent resource before checking overlaps and saving. Existing-booking changes also lock the booking row, coordinating with payment recording so rescheduling cannot race a new payment and leave a price below committed payments. A simple unique constraint cannot enforce arbitrary date overlaps, so transactions and parent-row locking are essential. Relevant composite index: `(resource_id, status, check_in, check_out)`. MySQL comparisons use date columns directly; SQLite uses date extraction to handle Eloquent's SQLite serialization consistently. API dates serialize as YYYY-MM-DD; the application defaults to Asia/Manila.

References are random and unique. New public reservations also store a lookup hash; the secret is supplied to the guest once. Backfilled historical bookings receive references and customer relationships but no public lookup secret. Management can still access those bookings after authentication.

## Retention and money

Application deletion of any listing with booking history archives it. Booking deletion in the legacy interface means cancellation, retaining payment/audit history. New APIs do not hard-delete bookings or customers. Access to contact data is restricted to management roles. Production retention, anonymization, backup deletion, and access-request procedures require owner/legal review.

Payment references have a database unique constraint on `(method, reference)` in addition to validation. Amounts/rates/totals use decimal columns. Payment mutations lock the booking and check paid plus pending balances. Full refunded records no longer contribute to paid revenue. Original legacy foreign-key delete behavior remains in the schema; direct database deletion bypassing application controls is not an authorized retention workflow.

## Migrations and sample data

Run `php artisan migrate --no-interaction`. New migrations extend the original schema and backfill references/customers in bounded batches. The backfill rollback intentionally retains identifiers and customer records. Reversing schema migrations that drop tables/columns is destructive; use backups and forward fixes for operational data.

Run sample seeding only for local/testing. `DatabaseSeeder` refuses other environments. Factories exist for users, resources, bookings, and customers. Seeded sample records are not evidence of actual revenue or real reservations.
