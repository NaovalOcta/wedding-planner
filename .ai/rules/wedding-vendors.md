---
paths:
  - 'app/Actions/WeddingVendors/**'
---

# Wedding Vendors

## Persisted Vendor scope snapshots and dependency deletion
Discover a persisted parent before opening the write transaction, then lock the current Wedding before ordinary authority reads; an earlier MySQL repeatable-read snapshot can retain revoked membership. Reload Vendor and omitted PATCH fields under that lock. Shared categories belong to global/current Wedding; inline creation is atomic with Vendor persistence.

For an enabled, non-Cancelled Vendor, a positive agreed price with a same-Wedding Budget synchronizes exactly one canonical Vendor Expense; zero or NULL never creates one, and category only orders selectors. Cancelled Vendors lock agreed price and Budget while an authorized payment correction through the Expense contract stays available. Confirmed Vendor deletion rechecks all current dependencies, rejects foreign references, and in one transaction preserves financial history: automatic Vendor Expenses become Historical with both Vendor links cleared unless a known-zero, unprotected obligation was resolved with fresh confirmation and durable evidence; Manual Expense links detach while name, money and payment remain. Appointment FK is RESTRICT and linked Appointments are hard-deleted on Vendor deletion.
