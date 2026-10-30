<?php

use App\Actions\Tasks\CreateTask;
use App\Actions\Tasks\UpdateTask;
use App\Models\Task;
use App\Models\User;
use App\Models\Wedding;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$case = new class('taskCapacityWorker') extends TestCase {};
$app = $case->createApplication();
if ($app['config']->get('database.connections.mysql.host') !== '127.0.0.1'
    || (string) $app['config']->get('database.connections.mysql.port') !== '3306'
    || $app['config']->get('database.connections.mysql.username') !== 'ctm_test') {
    throw new LogicException('Unexpected task test connection.');
}
DB::statement('SET SESSION innodb_lock_wait_timeout = 15');
$user = User::query()->findOrFail((int) $argv[2]);
$wedding = Wedding::query()->findOrFail((int) $argv[3]);
$checklistId = (int) $argv[4];
DB::connection()->beforeExecuting(function (string $sql): void {
    if (str_contains(strtolower($sql), '`weddings`') && str_contains(strtolower($sql), 'for update')) {
        echo "ATTEMPT\n";
        flush();
    }
});
try {
    if ($argv[1] === 'create') {
        app(CreateTask::class)->handle($user, $wedding, ['title' => 'Concurrent task', 'due_date' => '2027-05-01', 'status' => 'todo', 'priority' => 'low', 'checklist_id' => $checklistId]);
    } else {
        app(UpdateTask::class)->handle($user, $wedding, Task::query()->findOrFail((int) $argv[5]), ['checklist_id' => $checklistId, 'title' => 'Moved task']);
    }
    echo "RESULT:success\n";
} catch (ValidationException $exception) {
    echo array_key_exists('checklist_id', $exception->errors()) ? "RESULT:capacity-validation\n" : "RESULT:other-validation\n";
} catch (Throwable $exception) {
    echo 'RESULT:error:'.get_class($exception)."\n";
    exit(1);
}
