# User roles

| Action | Owner/admin | Manager | Staff | Public guest |
| --- | --- | --- | --- | --- |
| View public inventory and policies | Yes | Yes | Yes | Yes |
| Date/capacity/price search | Yes | Yes | Yes | Yes |
| Create a public request | Yes | Yes | Yes | Yes, with notice/terms acceptance |
| Look up/change public reservation | Private reference + key | Private reference + key | Private reference + key | Private reference + key |
| Management dashboard | Full | Operational + revenue | Operational; revenue omitted | No |
| Create/edit listings and galleries | Yes | Yes | Yes | No |
| Delete listings; archive when booking history exists | Yes | Yes | Yes | No |
| View inventory / check dates | Yes | Yes | Yes | Public active listings only |
| Customer directory and history | Yes | Yes | Yes | No |
| Create/edit/confirm/cancel/reschedule bookings | Yes | Yes | Yes | Only own keyed reservation; policy window enforced |
| Check in/out and complete booking | Yes | Yes | Yes | No |
| Record/review payments | Yes | Yes | Yes | No |
| Record refund | Yes | No | No | No |
| Reports / revenue charts | Yes | Yes | No | No |
| Create/update/disable/reset accounts | Yes | Staff/customer accounts only | No | No |
| Assign roles | Yes | Staff/customer roles only | No | No |
| Settings / policies | Yes | No | No | Read published policies only |
| Audit log / delivery management / retry | Yes | No | No | No |

The role is stored on `users.role`. `RoleMiddleware`, active-account middleware, route access rules, and `ResourcePolicy` enforce restrictions. The Vue navigation is only a usability layer; hidden buttons do not replace authorization.

The last active owner cannot be deactivated or demoted through the API. Existing web administration is more conservative and disallows deletion/deactivation of owner accounts. User changes revoke database sessions and rotate remember tokens. Public registration in the retained legacy interface can create only customer role `user`; submitting an owner role does not grant it. Existing customer accounts may access their own legacy bookings/payments, not management APIs.

Staff/managers must follow owner/environment-configured notice deadlines. Reviewable default notice windows apply to public self-service; they are not silently treated as approved staff operating rules before owner configuration. Owners may override deadlines and the audit records an owner policy override. Management cancellation requires a reason. Separate per-user permission grants are not implemented. Managers are explicitly authorized for staff/customer administration after the user approved the source requirements. They cannot create owner/manager accounts, change protected administrators or alter their own account.

This matrix now implements source-authorized staff CRUD and protected manager administration. ResourcePolicy and UserPolicy are enforced by controllers and routes; manager lists omit owner/manager records, and UI role options match backend restrictions. Customers cannot create/edit/delete listings; staff cannot administer users. Regression tests verify successful operations, blocked escalation, unchanged denied-write records and session revocation.
