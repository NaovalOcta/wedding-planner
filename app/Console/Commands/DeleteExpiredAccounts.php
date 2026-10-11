<?php

namespace App\Console\Commands;

use App\Actions\Auth\PermanentlyDeleteAccount;
use App\Enums\AccountStatus;
use Illuminate\Cache\Repository;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

#[Signature('accounts:delete-expired')]
#[Description('Permanently delete expired deactivated accounts in bounded, fair batches')]
class DeleteExpiredAccounts extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(PermanentlyDeleteAccount $deleteAccount): int
    {
        try {
            $cache = Cache::store('database');
            if (! $cache instanceof Repository) {
                throw new RuntimeException('Persistent deletion coordination is unavailable.');
            }

            $store = $cache->getStore();
            if (! $store instanceof LockProvider) {
                throw new RuntimeException('Deletion coordination requires atomic locks.');
            }

            $result = $store->lock('accounts:delete-expired:processing', 3600)->get(
                fn (): int => $this->processCandidates($cache, $deleteAccount),
            );

            if ($result === false) {
                $this->info('Account deletion is already running.');

                return self::SUCCESS;
            }

            return $result;
        } catch (Throwable) {
            Log::error('Automatic account deletion processing unavailable.', ['reason' => 'coordination_or_discovery_failure']);
            $this->error('Account deletion processing could not be completed. Check application monitoring.');

            return self::FAILURE;
        }
    }

    private function processCandidates(Repository $cache, PermanentlyDeleteAccount $deleteAccount): int
    {
        $eligible = DB::table('users')
            ->where('account_status', AccountStatus::Deactivated->value)
            ->whereNotNull('deactivated_at')
            ->where('deactivated_at', '<', now('UTC')->startOfSecond()->subDays((int) config('account.reactivation_window_days')));
        $cursor = $cache->get('accounts:delete-expired:cursor');

        if (! is_array($cursor) || ! isset($cursor['after_id'], $cursor['through_id'])
            || ! is_int($cursor['after_id']) || ! is_int($cursor['through_id'])
            || $cursor['after_id'] < 0 || $cursor['after_id'] >= $cursor['through_id']) {
            $cursor = ['after_id' => 0, 'through_id' => (int) (clone $eligible)->max('id')];
        }

        $candidates = $eligible->where('id', '>', $cursor['after_id'])
            ->where('id', '<=', $cursor['through_id'])->orderBy('id')->limit(100)
            ->get(['id', 'deactivated_at']);
        $processed = $deleted = $skipped = $failed = 0;
        $started = hrtime(true);

        foreach ($candidates as $candidate) {
            if ((hrtime(true) - $started) / 1_000_000_000 >= 300) {
                break;
            }

            $cursor['after_id'] = (int) $candidate->id;

            if (! $cache->forever('accounts:delete-expired:cursor', $cursor)) {
                throw new RuntimeException('Deletion progress could not be recorded.');
            }

            $processed++;

            try {
                if ($deleteAccount->handleAutomatically((int) $candidate->id, (string) $candidate->deactivated_at)) {
                    $deleted++;
                } else {
                    $skipped++;
                }
            } catch (Throwable $exception) {
                $failed++;
                Log::warning('Automatic account deletion failed.', [
                    'account_id' => (int) $candidate->id,
                    'reason' => $exception instanceof ValidationException ? 'refused' : 'processing_failure',
                ]);
            }
        }

        if ($candidates->isEmpty()) {
            $cursor['after_id'] = $cursor['through_id'];

            if (! $cache->forever('accounts:delete-expired:cursor', $cursor)) {
                throw new RuntimeException('Deletion progress could not be recorded.');
            }
        }

        $this->info("Processed: {$processed}; deleted: {$deleted}; skipped: {$skipped}; failed: {$failed}.");

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
