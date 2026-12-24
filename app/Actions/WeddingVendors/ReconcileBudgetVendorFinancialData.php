<?php

namespace App\Actions\WeddingVendors;

use App\Enums\ExpenseSource;
use App\Enums\WeddingVendorBookingStatus;
use App\Enums\WeddingVendorFinancialSyncState;
use App\Models\Budget;
use App\Models\Expense;
use App\Models\Wedding;
use App\Models\WeddingVendor;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Internal legacy reconciliation for Vendor agreement obligations.
 *
 * Dry-run is the default and never writes. Apply only accepts an explicit
 * owner-approved mapping, revalidates every entry under the Wedding lock and
 * stops the Wedding unit on any stale, ambiguous, invalid or cross-Wedding data.
 * The absence of a corresponding Expense representation never proves that no
 * financial obligation exists.
 */
class ReconcileBudgetVendorFinancialData
{
    private const CLASSIFICATIONS = [
        'no_positive_price',
        'missing_budget',
        'foreign_budget',
        'cancelled',
        'represented',
        'duplicate_canonical',
        'invalid_linked_expense',
        'pending_mapping',
        'mapped_reuse',
        'mapped_create',
        'conflict',
        'applied',
        'already_applied',
    ];

    /**
     * @param  array<string, mixed>  $mapping
     * @return array<string, mixed>
     */
    public function handle(Wedding $wedding, array $mapping = [], bool $apply = false): array
    {
        if ($apply) {
            return $this->apply($wedding, $mapping);
        }

        return $this->inspect($wedding, $mapping, false);
    }

    /**
     * @param  array<string, mixed>  $mapping
     * @return array<string, mixed>
     */
    private function inspect(Wedding $wedding, array $mapping, bool $locked): array
    {
        $entries = $this->mappingEntries($mapping);
        $vendors = $this->vendors($wedding, $locked);
        $vendorIds = $vendors->modelKeys();
        $expenses = Expense::query()
            ->with('budget')
            ->where(fn ($query) => $query
                ->whereHas('budget', fn ($builder) => $builder->where('wedding_id', $wedding->id))
                ->orWhereIn('wedding_vendor_id', $vendorIds)
                ->orWhereIn('canonical_vendor_id', $vendorIds))
            ->orderBy('id')
            ->get();
        $linked = $expenses->groupBy(fn (Expense $expense): string => (string) ($expense->canonical_vendor_id ?? $expense->wedding_vendor_id));
        $canonical = $expenses->filter(fn (Expense $expense): bool => $expense->canonical_vendor_id !== null)
            ->groupBy(fn (Expense $expense): string => (string) $expense->canonical_vendor_id);

        $rows = [];
        $counts = array_fill_keys(self::CLASSIFICATIONS, 0);
        foreach ($vendors as $vendor) {
            $row = $this->classify($wedding, $vendor, $canonical->get((string) $vendor->id, new Collection), $linked->get((string) $vendor->id, new Collection), $entries[(string) $vendor->id] ?? null);
            $counts[$row['classification']]++;
            $rows[] = $row;
        }

        return [
            'wedding_id' => (string) $wedding->id,
            'mode' => 'dry-run',
            'mapping_entries' => count($entries),
            'counts' => $counts,
            'entries' => $rows,
        ];
    }

    /**
     * @param  array<string, mixed>  $mapping
     * @return array<string, mixed>
     */
    private function apply(Wedding $wedding, array $mapping): array
    {
        if (trim((string) ($mapping['approved_by'] ?? '')) === ''
            || trim((string) ($mapping['approved_at'] ?? '')) === ''
            || (string) ($mapping['wedding_id'] ?? '') !== (string) $wedding->id) {
            throw new RuntimeException('Apply requires an owner-approved mapping for this exact Wedding.');
        }

        return DB::transaction(function () use ($wedding, $mapping): array {
            $locked = Wedding::query()->lockForUpdate()->findOrFail($wedding->id);
            $report = $this->inspect($locked, $mapping, true);
            $entries = $this->mappingEntries($mapping);
            $knownVendorIds = array_column($report['entries'], 'vendor_id');
            foreach (array_keys($entries) as $vendorId) {
                if (! in_array((string) $vendorId, $knownVendorIds, true)) {
                    throw new RuntimeException('Mapping entry '.$vendorId.' does not belong to this Wedding.');
                }
            }
            $applied = 0;
            $already = 0;
            foreach ($report['entries'] as $index => $row) {
                $entry = $entries[$row['vendor_id']] ?? null;
                if ($entry === null) {
                    continue;
                }

                if ($row['classification'] === 'already_applied') {
                    $already++;

                    continue;
                }

                if (! in_array($row['classification'], ['mapped_reuse', 'mapped_create'], true)) {
                    throw new RuntimeException('Mapping entry '.$row['vendor_id'].' is not applicable: '.$row['classification'].'. No changes were saved.');
                }

                if (! hash_equals((string) $row['fingerprint'], (string) ($entry['expected_fingerprint'] ?? ''))) {
                    throw new RuntimeException('Mapping entry '.$row['vendor_id'].' is stale. Re-run the dry-run and approve the current fingerprint.');
                }

                $this->applyEntry($locked, $row, $entry);
                $report['entries'][$index]['classification'] = 'applied';
                $applied++;
            }

            $report['mode'] = 'apply';
            $report['applied'] = $applied;
            $report['already_applied'] = $already;
            $counts = array_fill_keys(self::CLASSIFICATIONS, 0);
            foreach ($report['entries'] as $row) {
                $counts[$row['classification']]++;
            }
            $report['counts'] = $counts;

            return $report;
        });
    }

    /**
     * @param  Collection<int, Expense>  $canonicalRows
     * @param  Collection<int, Expense>  $linkedRows
     * @param  array<string, mixed>|null  $entry
     * @return array{vendor_id: string, classification: string, expense_id: string|null, fingerprint: string, reason: string|null}
     */
    private function classify(
        Wedding $wedding,
        WeddingVendor $vendor,
        Collection $canonicalRows,
        Collection $linkedRows,
        ?array $entry,
    ): array {
        $fingerprint = $this->fingerprint($wedding, $vendor, $canonicalRows, $linkedRows);
        $rows = $linkedRows->merge($canonicalRows)->unique('id')->sortBy('id')->values();
        $classification = 'pending_mapping';
        $reason = null;
        $expenseId = null;

        foreach ($rows as $expense) {
            if ($expense->budget?->wedding_id !== $wedding->id
                || ! $this->validLinkedRow($vendor, $expense)) {
                $classification = 'invalid_linked_expense';
                $reason = 'A linked Expense has inconsistent source, keys or ownership.';

                return $this->row($vendor, $classification, null, $fingerprint, $reason);
            }
        }

        if ($canonicalRows->count() > 1) {
            $classification = 'duplicate_canonical';
            $reason = 'More than one canonical Expense exists for this Vendor.';
        } elseif ($canonicalRows->count() === 1) {
            $canonicalRow = $canonicalRows->first();
            $expenseId = (string) $canonicalRow->id;
            $positivePrice = $vendor->agreed_price !== null
                && BigDecimal::of((string) $vendor->agreed_price)->isGreaterThan('0');
            if ($canonicalRow->budget_id !== $vendor->budget_id
                || $canonicalRow->payment_history_protected === null
                || ($positivePrice && ! BigDecimal::of((string) $canonicalRow->amount)->isEqualTo((string) $vendor->agreed_price))) {
                $classification = 'invalid_linked_expense';
                $reason = 'The canonical Expense does not match the Vendor agreement state.';
            } elseif ($entry !== null && (string) ($entry['expense_id'] ?? '') !== '' && (string) $entry['expense_id'] !== $expenseId) {
                $classification = 'conflict';
                $reason = 'The approved representation differs from the current canonical Expense.';
            } elseif ($vendor->financial_sync_state === WeddingVendorFinancialSyncState::Enabled
                && $canonicalRow->getRawOriginal('source') === ExpenseSource::VendorAgreement->value) {
                $classification = 'already_applied';
            } elseif ($entry !== null && (string) ($entry['expense_id'] ?? '') === $expenseId) {
                $classification = 'mapped_reuse';
            } else {
                $classification = 'represented';
            }
        } elseif ($vendor->agreed_price === null || ! BigDecimal::of((string) $vendor->agreed_price)->isGreaterThan('0')) {
            $classification = 'no_positive_price';
        } elseif ($vendor->booking_status === WeddingVendorBookingStatus::Cancelled) {
            $classification = 'cancelled';
        } elseif ($vendor->budget_id === null) {
            $classification = 'missing_budget';
        } elseif ($vendor->budget?->wedding_id !== $wedding->id) {
            $classification = 'foreign_budget';
        } elseif ($entry !== null) {
            $expenseId = isset($entry['expense_id']) && $entry['expense_id'] !== null ? (string) $entry['expense_id'] : null;
            if ($expenseId === null && $linkedRows->isNotEmpty()) {
                $classification = 'pending_mapping';
                $reason = 'Linked Expenses exist; approve an exact representation or explicitly prove none corresponds.';
            } else {
                $classification = $expenseId === null ? 'mapped_create' : 'mapped_reuse';
            }
        }

        return $this->row($vendor, $classification, $expenseId, $fingerprint, $reason);
    }

    private function validLinkedRow(WeddingVendor $vendor, Expense $expense): bool
    {
        $source = $expense->getRawOriginal('source');

        if ($source === ExpenseSource::Manual->value) {
            return $expense->canonical_vendor_id === null;
        }

        if ($source === ExpenseSource::VendorAgreement->value) {
            return $expense->canonical_vendor_id === $vendor->id
                && $expense->wedding_vendor_id === $vendor->id;
        }

        if ($source === ExpenseSource::HistoricalVendorAgreement->value) {
            return $expense->canonical_vendor_id === null && $expense->wedding_vendor_id === null;
        }

        return false;
    }

    /**
     * Fingerprint immutable identity inputs so an applied retry stays
     * idempotent; mutable sync state is not part of the digest.
     *
     * @param  Collection<int, Expense>  $canonicalRows
     * @param  Collection<int, Expense>  $linkedRows
     */
    private function fingerprint(Wedding $wedding, WeddingVendor $vendor, Collection $canonicalRows, Collection $linkedRows): string
    {
        $state = [
            'version' => 1,
            'wedding_id' => (int) $wedding->id,
            'cycle' => (string) $wedding->getRawOriginal('planning_cycle_version'),
            'vendor_id' => (int) $vendor->id,
            'agreed_price' => $vendor->agreed_price,
            'budget_id' => $vendor->budget_id === null ? null : (int) $vendor->budget_id,
            'booking_status' => $vendor->booking_status->value,
            'canonical_ids' => $canonicalRows->sortBy('id')->map(fn (Expense $expense): int => (int) $expense->id)->values()->all(),
            'linked_ids' => $linkedRows->sortBy('id')->map(fn (Expense $expense): int => (int) $expense->id)->values()->all(),
            'canonical_rows' => $canonicalRows->sortBy('id')->map(fn (Expense $expense): array => $this->expenseState($expense))->values()->all(),
            'linked_rows' => $linkedRows->sortBy('id')->map(fn (Expense $expense): array => $this->expenseState($expense))->values()->all(),
        ];

        return hash('sha256', json_encode($state, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /** @return array<string, mixed> */
    private function expenseState(Expense $expense): array
    {
        return [
            'id' => (int) $expense->id,
            'budget_id' => (int) $expense->budget_id,
            'source' => $expense->getRawOriginal('source'),
            'canonical_vendor_id' => $expense->canonical_vendor_id === null ? null : (int) $expense->canonical_vendor_id,
            'wedding_vendor_id' => $expense->wedding_vendor_id === null ? null : (int) $expense->wedding_vendor_id,
            'amount' => (string) $expense->amount,
            'paid_amount' => $expense->paid_amount === null ? null : (string) $expense->paid_amount,
            'payment_history_protected' => $expense->payment_history_protected,
            'name' => $expense->name,
            'vendor_name' => $expense->vendor_name,
            'expense_date' => $expense->expense_date?->toDateString(),
        ];
    }

    /**
     * @param  array<string, mixed>  $entry
     * @param  array{expense_id: string|null}  $row
     */
    private function applyEntry(Wedding $wedding, array $row, array $entry): void
    {
        $vendor = WeddingVendor::query()->where('wedding_id', $wedding->id)->whereKey($row['vendor_id'])->lockForUpdate()->firstOrFail();
        $approvedBudgetId = $entry['budget_id'] ?? null;
        $budget = $approvedBudgetId === null ? null : Budget::query()->where('wedding_id', $wedding->id)->whereKey($approvedBudgetId)->lockForUpdate()->first();
        if ($budget === null || (string) $vendor->budget_id !== (string) $budget->id) {
            throw new RuntimeException('The approved Budget is unavailable for this Wedding.');
        }

        $provenance = (string) ($entry['payment_provenance'] ?? '');
        $paid = match ($provenance) {
            'unknown' => null,
            'never_paid' => '0',
            'known_paid' => (string) ($entry['paid_amount'] ?? ''),
            default => throw new RuntimeException('Payment provenance must be unknown, never_paid or known_paid.'),
        };
        if ($provenance === 'known_paid' && (! preg_match('/^[0-9]+$/D', $paid) || BigDecimal::of($paid)->isZero())) {
            throw new RuntimeException('A known paid classification requires a positive paid amount.');
        }
        $obligation = (string) ($entry['obligation_amount'] ?? '');
        if (preg_match('/^[0-9]+$/D', $obligation) !== 1) {
            throw new RuntimeException('The approved obligation amount must be an exact non-negative integer.');
        }
        if ($provenance === 'known_paid' && BigDecimal::of($paid)->isGreaterThan($obligation)) {
            throw new RuntimeException('The known paid amount cannot exceed the approved obligation amount.');
        }
        if (BigDecimal::of($vendor->agreed_price ?? '0')->isGreaterThan('0')
            && ! BigDecimal::of($obligation)->isEqualTo(BigDecimal::of((string) $vendor->agreed_price))) {
            throw new RuntimeException('The approved obligation amount does not match the Vendor agreed price.');
        }

        $expense = null;
        if ($row['expense_id'] !== null) {
            $expense = Expense::query()
                ->whereHas('budget', fn ($query) => $query->where('wedding_id', $wedding->id))
                ->whereKey($row['expense_id'])->lockForUpdate()->first();
            $source = $expense?->getRawOriginal('source');
            $validIdentity = $expense !== null
                && (($source === ExpenseSource::Manual->value && $expense->canonical_vendor_id === null)
                    || ($source === ExpenseSource::VendorAgreement->value && $expense->canonical_vendor_id === $vendor->id));
            $positivePrice = $vendor->agreed_price !== null
                && BigDecimal::of((string) $vendor->agreed_price)->isGreaterThan('0');
            if (! $validIdentity
                || (int) $expense->budget_id !== (int) $budget->id
                || ($positivePrice && ! BigDecimal::of((string) $expense->amount)->isEqualTo((string) $vendor->agreed_price))
                || $source === ExpenseSource::HistoricalVendorAgreement->value
                || ($expense->wedding_vendor_id !== null && $expense->wedding_vendor_id !== $vendor->id)
                || ($expense->paid_amount === null && $paid !== null)
                || ($expense->paid_amount !== null && $paid !== null && ! BigDecimal::of((string) $expense->paid_amount)->isEqualTo(BigDecimal::of($paid)))) {
                throw new RuntimeException('The approved Expense representation is not reusable.');
            }
            $expense->source = ExpenseSource::VendorAgreement;
            $expense->canonical_vendor_id = $vendor->id;
            $expense->wedding_vendor_id = $vendor->id;
            if (preg_match('/[^\s\p{Z}]/u', (string) $expense->name) !== 1) {
                $expense->name = $this->agreementName($vendor->vendor_name);
            }
            if (preg_match('/[^\s\p{Z}]/u', (string) $expense->vendor_name) !== 1) {
                $expense->vendor_name = $vendor->vendor_name;
            }
            $expense->payment_history_protected = $this->protectionFor($expense->paid_amount, $expense->payment_history_protected, $provenance);
        } else {
            $expense = new Expense;
            $expense->budget_id = $budget->id;
            $expense->name = $this->agreementName($vendor->vendor_name);
            $expense->vendor_name = $vendor->vendor_name;
            $expense->amount = (string) $vendor->agreed_price;
            $expense->paid_amount = $paid;
            $expense->expense_date = CarbonImmutable::now('Asia/Jakarta')->toDateString();
            $expense->description = null;
            $expense->source = ExpenseSource::VendorAgreement;
            $expense->canonical_vendor_id = $vendor->id;
            $expense->wedding_vendor_id = $vendor->id;
            $expense->payment_history_protected = $provenance !== 'never_paid';
        }

        if (! $expense->save()) {
            throw new RuntimeException('The reconciled Expense representation could not be saved.');
        }

        $vendor->financial_sync_state = WeddingVendorFinancialSyncState::Enabled;
        if (! $vendor->save()) {
            throw new RuntimeException('The reconciled Vendor could not be enabled.');
        }
    }

    private function protectionFor(?string $paid, ?bool $current, string $provenance): bool
    {
        if ($current === true || $paid === null || BigDecimal::of($paid)->isGreaterThan('0')) {
            return true;
        }

        return $provenance !== 'never_paid';
    }

    private function agreementName(string $vendorName): string
    {
        return mb_substr('Kesepakatan harga — '.$vendorName, 0, 255, 'UTF-8');
    }

    /**
     * @param  Collection<int, WeddingVendor>  $vendors
     */
    private function vendors(Wedding $wedding, bool $locked): Collection
    {
        $query = WeddingVendor::query()->where('wedding_id', $wedding->id)->with('budget')->orderBy('id');

        return $locked ? $query->lockForUpdate()->get() : $query->get();
    }

    /**
     * @param  array<string, mixed>  $mapping
     * @return array<string, array<string, mixed>>
     */
    private function mappingEntries(array $mapping): array
    {
        $rawEntries = $mapping['entries'] ?? [];
        if (! is_array($rawEntries)) {
            throw new RuntimeException('The mapping entries must be a list.');
        }
        $entries = [];
        foreach ($rawEntries as $entry) {
            if (! is_array($entry) || ! isset($entry['vendor_id']) || (! is_string($entry['vendor_id']) && ! is_int($entry['vendor_id']))) {
                throw new RuntimeException('Each mapping entry must contain an exact Vendor identifier.');
            }
            $entries[(string) $entry['vendor_id']] = $entry;
        }

        return $entries;
    }

    /**
     * @return array{vendor_id: string, classification: string, expense_id: string|null, fingerprint: string, reason: string|null}
     */
    private function row(WeddingVendor $vendor, string $classification, ?string $expenseId, string $fingerprint, ?string $reason): array
    {
        return [
            'vendor_id' => (string) $vendor->id,
            'classification' => $classification,
            'expense_id' => $expenseId,
            'fingerprint' => $fingerprint,
            'reason' => $reason,
        ];
    }
}
