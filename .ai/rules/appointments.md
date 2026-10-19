---
paths:
  - 'app/Actions/{Appointments/**,Auth/PermanentlyDeleteAccount.php}'
---

# Appointments

## Serialize Appointment writes with current membership and account lock ordering
Appointment scheduling and deletion hold the persisted Wedding root lock through validation and checked writes. Reuse WeddingPolicy with ResolveAppointmentMembership locking reads so nested repeatable-read snapshots cannot retain revoked authority. Account cleanup keeps its User lock, then locks sorted candidate owned Weddings before reloading/locking memberships; refuse a changed owned-Wedding set before deletion. This avoids the Wedding/membership inversion proven by independent-process tests. Keep recurrence child-first deletion, affected-only empty-group cleanup, and all existing account/photo/session safeguards.
