<?php

use App\Models\Wedding;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

/** @param array<string, mixed> $data */
function guestRsvpWorker(string $operation, Wedding $wedding, array $data, bool $mustWait = true): Process
{
    $process = new Process([PHP_BINARY, base_path('tests/Fixtures/GuestRsvpWrite.php'), $operation, (string) $wedding->id, base64_encode(json_encode($data, JSON_THROW_ON_ERROR))], base_path(), ['APP_ENV' => 'testing', 'DB_CONNECTION' => 'mysql', 'DB_DATABASE' => 'wedding_planner_testing', 'DB_URL' => '']);
    $output = '';
    $process->setTimeout(25)->start(function (string $type, string $chunk) use (&$output): void {
        $output .= $chunk;
    });
    if (! $mustWait) {
        return $process;
    }
    $deadline = hrtime(true) + 15_000_000_000;
    while (true) {
        $running = $process->isRunning();
        if (str_contains($output, 'ATTEMPT') && preg_match('/CONNECTION:(\d+)/', $output, $matches)) {
            try {
                $waiting = DB::selectOne('SELECT COUNT(*) AS waiting FROM performance_schema.data_lock_waits AS w JOIN performance_schema.threads AS t ON t.THREAD_ID = w.REQUESTING_THREAD_ID WHERE t.PROCESSLIST_ID = ?', [(int) $matches[1]]);
            } catch (Throwable $exception) {
                $process->stop();

                throw new RuntimeException('Guest RSVP worker lock wait could not be verified via performance_schema: '.$exception->getMessage(), 0, $exception);
            }
            if ((int) $waiting->waiting > 0) {
                return $process;
            }
        }
        if (! $running || hrtime(true) > $deadline) {
            $process->stop();
            throw new RuntimeException('Guest RSVP worker did not prove an actual lock wait: '.$output);
        }
        usleep(10_000);
    }
}
