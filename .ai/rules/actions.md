---
paths:
  - 'app/Actions/Budget*/**'
---

# Actions

## Budget category ownership and transactional writes
Global categories have NULL wedding_id and cannot be mutated; custom categories belong to one Wedding. Create custom categories only inside Budget create/update transactions, never through a standalone endpoint. Lock the persisted Wedding before category/Budget writes and reauthorize via WeddingPolicy; compare names case-sensitively across globals plus current-Wedding customs. Before custom-category deletion, reject foreign-Wedding Budget references; delete its scoped Budgets then category, retaining Category-to-Budget RESTRICT and relying on Budget-to-Expense CASCADE. Global catalog seeding is a controlled deployment operation, not a concurrent runtime mutation.
