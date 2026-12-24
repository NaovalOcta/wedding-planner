<?php

namespace App\Console\Commands;

use App\Actions\Tasks\ParseChecklistTaskIdentifier;
use App\Actions\WeddingVendors\ReconcileBudgetVendorFinancialData;
use App\Models\Wedding;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use InvalidArgumentException;
use JsonException;
use RuntimeException;

#[Signature('budget-vendor:reconcile
    {--wedding= : Exact Wedding identifier}
    {--mapping= : Path to the owner-approved mapping JSON}
    {--apply : Apply the approved mapping instead of a read-only dry-run}
    {--writer-gate-closed : Acknowledge that every HTTP, worker, scheduler, CLI and import writer is drained}')]
#[Description('Classify legacy Vendor agreement obligations and optionally apply an owner-approved mapping')]
class ReconcileBudgetVendorFinancialDataCommand extends Command
{
    public function handle(ReconcileBudgetVendorFinancialData $reconcile, ParseChecklistTaskIdentifier $identifiers): int
    {
        try {
            $weddingId = $identifiers->handle($this->option('wedding'));
            $wedding = Wedding::query()->find($weddingId);
            if ($wedding === null) {
                throw new RuntimeException('The Wedding was not found.');
            }

            $mapping = $this->mapping();
            $apply = (bool) $this->option('apply');
            if ($apply && (! $this->option('writer-gate-closed') || $mapping === [])) {
                throw new RuntimeException('Apply requires an owner-approved mapping and an acknowledged writer gate.');
            }

            $report = $reconcile->handle($wedding, $mapping, $apply);
        } catch (InvalidArgumentException|JsonException|RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info('Wedding '.$report['wedding_id'].' · '.$report['mode']);
        foreach ($report['counts'] as $classification => $count) {
            if ($count > 0) {
                $this->line(sprintf('  %s: %d', $classification, $count));
            }
        }
        $this->table(
            ['Vendor', 'Classification', 'Expense', 'Fingerprint', 'Reason'],
            array_map(fn (array $row): array => [
                $row['vendor_id'],
                $row['classification'],
                $row['expense_id'] ?? '—',
                substr($row['fingerprint'], 0, 12),
                $row['reason'] ?? '—',
            ], $report['entries']),
        );

        return self::SUCCESS;
    }

    /** @return array<string, mixed> */
    private function mapping(): array
    {
        $path = $this->option('mapping');
        if (! is_string($path) || $path === '') {
            return [];
        }
        if (! is_file($path) || ! is_readable($path)) {
            throw new RuntimeException('The mapping file is not readable.');
        }
        $decoded = json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
        if (! is_array($decoded)) {
            throw new RuntimeException('The mapping file must contain a JSON object.');
        }

        return $decoded;
    }
}
