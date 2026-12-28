<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Stands in for `schedule:run` and a queue worker on hosts that offer neither.
 * Every task is safe to repeat, so the caller may run this every few minutes.
 */
class RunScheduledTasksController extends Controller
{
    /**
     * @var array<string, array<string, mixed>>
     */
    private const TASKS = [
        'weddings:sync-lifecycle' => [],
        'events:sync-lifecycle' => [],
        'guests:dispatch-removals' => [],
        'guests:purge-verification' => [],
        'accounts:delete-expired' => [],
        'queue:work' => [
            'connection' => 'database',
            '--queue' => 'account-profile-photo-cleanup,default',
            '--stop-when-empty' => true,
            '--max-time' => 20,
        ],
    ];

    public function __invoke(Request $request): JsonResponse
    {
        $secret = (string) config('services.cron.secret');

        abort_if($secret === '' || ! hash_equals($secret, (string) $request->bearerToken()), 404);

        $results = Cache::lock('cron:run', 300)->get(fn (): array => $this->runTasks());

        if ($results === false) {
            return response()->json(['status' => 'already_running']);
        }

        $failed = in_array('failed', $results, true);

        return response()->json(['status' => $failed ? 'failed' : 'ok', 'tasks' => $results], $failed ? 500 : 200);
    }

    /**
     * @return array<string, 'ok'|'failed'>
     */
    private function runTasks(): array
    {
        $results = [];

        foreach (self::TASKS as $command => $parameters) {
            try {
                $results[$command] = Artisan::call($command, $parameters) === 0 ? 'ok' : 'failed';
            } catch (Throwable $exception) {
                report($exception);
                $results[$command] = 'failed';
            }
        }

        $keepalive = $this->keepSupabaseAwake();

        if ($keepalive !== null) {
            $results['supabase-keepalive'] = $keepalive;
        }

        return $results;
    }

    /**
     * @return 'ok'|'failed'|null Null when it is not configured or not yet due.
     */
    private function keepSupabaseAwake(): ?string
    {
        $url = (string) config('services.supabase_keepalive.url');
        $key = (string) config('services.supabase_keepalive.key');

        if ($url === '' || $key === '' || ! Cache::add('cron:supabase-keepalive', true, 3600)) {
            return null;
        }

        try {
            Http::timeout(5)->withHeaders(['apikey' => $key])->get($url)->throw();

            return 'ok';
        } catch (Throwable $exception) {
            Cache::forget('cron:supabase-keepalive');
            report($exception);

            return 'failed';
        }
    }
}
