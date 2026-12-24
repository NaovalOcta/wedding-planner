<?php

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

test('creates the approved authentication schema on the isolated MySQL database', function () {
    expect(DB::getDatabaseName())->toBe('wedding_planner_testing');

    $columns = DB::table('information_schema.columns')
        ->selectRaw('COLUMN_NAME as column_name, IS_NULLABLE as is_nullable')
        ->where('table_schema', DB::getDatabaseName())
        ->where('table_name', 'users')
        ->whereIn('column_name', ['phone_number', 'password', 'account_status', 'deactivated_at'])
        ->pluck('is_nullable', 'column_name')
        ->all();

    ksort($columns);

    expect($columns)->toBe([
        'account_status' => 'NO',
        'deactivated_at' => 'YES',
        'password' => 'YES',
        'phone_number' => 'YES',
    ]);
});

test('enforces provider identity uniqueness', function () {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();

    DB::table('user_authentication_identities')->insert([
        'user_id' => $user->id,
        'provider' => 'google',
        'provider_user_id' => 'google-subject',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect(fn () => DB::table('user_authentication_identities')->insert([
        'user_id' => $otherUser->id,
        'provider' => 'google',
        'provider_user_id' => 'google-subject',
        'created_at' => now(),
        'updated_at' => now(),
    ]))->toThrow(QueryException::class);
});
