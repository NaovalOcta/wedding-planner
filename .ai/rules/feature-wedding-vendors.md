---
paths:
  - 'tests/{Feature/WeddingVendors/**,Fixtures/WeddingVendorWrite.php}'
---

# Feature Wedding Vendors

## Guard independent MySQL workers and capture early readiness
Concurrency evidence uses independent PHP/MySQL processes against wedding_planner_testing, with Tests\TestCase guarding each worker and committed fixtures outside the test wrapper transaction. Capture readiness from Process::start and poll that buffer: Symfony can consume early stdout during its initial status read before waitUntil installs its callback, delaying lock release until a false 1205 timeout. Keep strict outcome assertions and guaranteed rollback/process/fixture cleanup; do not accept arbitrary QueryException as race success.
