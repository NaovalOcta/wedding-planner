---
paths:
    - 'app/Actions/Budgets/**'
---

# Budgets

## Exact IDR totals include every Expense

Budget is an individual Wedding budget item. Serialize all money, including aggregates and negative remaining, as exact integer strings; do not use floating-point arithmetic. Wedding summary must count each Budget estimate once, independently of its Expense rows, and include all Expense amounts regardless of nullable or legacy payment_status. Over-budget expenses are allowed; payment lifecycle, per-category summaries, search/filter/sort, and multi-currency remain deferred.
