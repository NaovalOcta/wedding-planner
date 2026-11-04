<?php

use App\Actions\Budgets\CalculateBudgetFinancials;

test('exact financial ratios use final half up rounding and distinct remaining values', function () {
    $result = (new CalculateBudgetFinancials)->handle('100000000', '40000000', '10000000', 0);
    expect($result['budget_utilization_percentage'])->toBe('40.00');
    expect($result['payment_progress_percentage'])->toBe('25.00');
    expect($result['remaining_budget'])->toBe('60000000');
    expect($result['remaining_payment'])->toBe('30000000');
    expect((new CalculateBudgetFinancials)->handle('3000', '1500', '700', 0)['payment_progress_percentage'])->toBe('46.67');
    expect((new CalculateBudgetFinancials)->handle('20000', '1', '0', 0)['budget_utilization_percentage'])->toBe('0.01');
});

test('unknown and zero denominators never fabricate progress and large signed values stay exact', function () {
    $calculator = new CalculateBudgetFinancials;
    $unknown = $calculator->handle('100', '150', '50', 1);
    expect($unknown['payment_progress_percentage'])->toBeNull();
    expect($unknown['total_paid_amount'])->toBeNull();
    expect($unknown['remaining_payment'])->toBeNull();
    expect($unknown['budget_utilization_percentage'])->toBe('150.00');
    expect($unknown['remaining_budget'])->toBe('-50');
    expect($calculator->handle('0', '0', '0', 0)['budget_utilization_percentage'])->toBeNull();
    expect($calculator->handle('0', '0', '0', 0)['payment_progress_percentage'])->toBeNull();
    expect($calculator->handle('9999999999999990', '10999999999999989', '0', 0)['remaining_budget'])->toBe('-999999999999999');
});
