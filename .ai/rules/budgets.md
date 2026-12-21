---
paths:
    - 'app/Actions/Budgets/**'
---

# Budgets

## Exact IDR totals include every Expense

Budget is an individual Wedding budget item. Serialize all money, including aggregates and negative remaining, as exact integer strings; do not use floating-point arithmetic. Wedding summary must count each Budget estimate once, independently of its Expense rows, and include all Expense amounts regardless of nullable or legacy payment_status. Over-budget expenses are allowed; per-category summaries, search/filter/sort, and multi-currency remain deferred.

Payment history is protected monotonically: NULL is unclassified and treated as protected, TRUE never returns to FALSE, and only a known-zero unprotected Manual Expense may be deleted. Automatic Vendor Expenses are canonical for their Vendor and cannot be deleted directly; Historical obligations require a fresh full-termination confirmation with durable evidence. Budget deletion is refused for any Expense or Vendor reference, including zero price and Cancelled Vendors. The `wedding_planner_testing` schema shares the development server and volume and is not a disposable scratch target.

## Preserve omitted Budget fields from locked current state

Parent discovery may read a Budget before the Wedding row lock is acquired. After locking the persisted Wedding, re-read and lock the scoped Budget before deriving an omitted category selection. Never reassociate a category from the pre-lock snapshot during a name-only or other partial update; preserve explicit category validation and contextual authorization.
