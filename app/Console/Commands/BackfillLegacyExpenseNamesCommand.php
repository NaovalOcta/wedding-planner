<?php

namespace App\Console\Commands;

use App\Actions\Expenses\BackfillLegacyExpenseNames;
use App\Actions\Tasks\ParseChecklistTaskIdentifier;
use App\Models\Wedding;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

#[Signature('expenses:backfill-legacy-names
    {--wedding= : Exact Wedding identifier}
    {--apply : Write the deterministic names}
    {--writer-gate-closed : Acknowledge that every HTTP, worker, scheduler, CLI and import writer is drained}')]
#[Description('Classify legacy Expense Names from Description without overwriting legacy text')]
class BackfillLegacyExpenseNamesCommand extends Command
{
    public function handle(BackfillLegacyExpenseNames $backfill, ParseChecklistTaskIdentifier $identifiers): int
    {
        try {
            $weddingId = $identifiers->handle($this->option('wedding'));
            $wedding = Wedding::query()->find($weddingId);
            if ($wedding === null) {
                throw new RuntimeException('The Wedding was not found.');
            }
            $apply = (bool) $this->option('apply');
            if ($apply && ! $this->option('writer-gate-closed')) {
                throw new RuntimeException('Apply requires an acknowledged writer gate.');
            }

            $report = $apply
                ? DB::transaction(fn (): array => $backfill->handle($wedding, apply: true))
                : $backfill->handle($wedding);
        } catch (InvalidArgumentException|RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info(sprintf(
            'Wedding %s · %s · pending %d (meaningful %d, fallback %d) · applied %d',
            $wedding->id,
            $apply ? 'apply' : 'dry-run',
            $report['classified'],
            $report['meaningful'],
            $report['fallback'],
            $report['applied'],
        ));

        return self::SUCCESS;
    }
}
