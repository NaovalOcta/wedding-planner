---
paths:
    - 'app/Actions/Budget*/**'
---

# Actions

## Budget category ownership and transactional writes

Global categories have NULL wedding_id and cannot be mutated; custom categories belong to one Wedding. Create custom categories only inside Budget create/update transactions, never through a standalone endpoint. Lock the persisted Wedding before category/Budget writes and reauthorize via WeddingPolicy; compare names case-sensitively across globals plus current-Wedding customs. Reject custom-category deletion whenever any Budget references it, including corrupt foreign-Wedding references; never delete Budget or Expense as a category-deletion side effect. Preserve Category-to-Budget RESTRICT and Budget-to-Expense CASCADE for explicit Budget deletion. Before enabling a WeddingVendor category association, add the corresponding usage guard; no Vendor association is implemented here. Global catalog seeding is a controlled deployment operation, not a concurrent runtime mutation.

## Shared inline categories also support WeddingVendor
WeddingVendor now shares BudgetCategory. This supersedes the earlier Budget-only creation wording: CreateBudgetCategory runs inside either enclosing Budget or Vendor transaction, with no standalone creation endpoint. Refuse category deletion if ANY Budget OR WeddingVendor references it, including corrupt foreign references; keep both FK RESTRICT constraints and capability checks. Global catalog initialization remains a controlled deployment operation.
