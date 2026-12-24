<?php

use App\Actions\Auth\ResolveGoogleUser;
use App\Actions\Auth\TrackAuthSessionVersion;
use App\Models\User;
use App\Models\UserAuthenticationIdentity;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Socialite\Two\User as GoogleUser;

test('adds only the approved additive columns and preserves identity constraints', function () {
    $database = DB::getDatabaseName();

    $userColumns = DB::table('information_schema.columns')
        ->selectRaw('COLUMN_NAME as column_name, COLUMN_TYPE as column_type, IS_NULLABLE as is_nullable, COLUMN_DEFAULT as column_default')
        ->where('table_schema', $database)
        ->where('table_name', 'users')
        ->where('column_name', 'auth_session_version')
        ->first();

    expect($userColumns->column_type)->toBe('int unsigned')
        ->and($userColumns->is_nullable)->toBe('NO')
        ->and((string) $userColumns->column_default)->toBe('0');

    $identityColumns = DB::table('information_schema.columns')
        ->selectRaw('COLUMN_NAME as column_name, COLUMN_TYPE as column_type, IS_NULLABLE as is_nullable, COLUMN_DEFAULT as column_default')
        ->where('table_schema', $database)
        ->where('table_name', 'user_authentication_identities')
        ->where('column_name', 'provider_email')
        ->first();

    expect($identityColumns->column_type)->toBe('varchar(255)')
        ->and($identityColumns->is_nullable)->toBe('YES')
        ->and($identityColumns->column_default)->toBeNull();

    $indexes = DB::table('information_schema.statistics')
        ->selectRaw('INDEX_NAME as index_name, GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) as columns')
        ->where('table_schema', $database)
        ->where('table_name', 'user_authentication_identities')
        ->where('NON_UNIQUE', 0)
        ->groupBy('INDEX_NAME')
        ->pluck('columns', 'index_name')
        ->all();

    expect($indexes)->toHaveKey('user_authentication_identities_provider_provider_user_id_unique')
        ->and($indexes['user_authentication_identities_provider_provider_user_id_unique'])->toBe('provider,provider_user_id')
        ->and($indexes)->toHaveKey('user_authentication_identities_user_id_provider_unique')
        ->and($indexes['user_authentication_identities_user_id_provider_unique'])->toBe('user_id,provider');

    $foreignKeys = DB::table('information_schema.key_column_usage')
        ->selectRaw('COLUMN_NAME as column_name, REFERENCED_TABLE_NAME as referenced_table_name')
        ->where('table_schema', $database)
        ->where('table_name', 'user_authentication_identities')
        ->whereNotNull('referenced_table_name')
        ->get()
        ->mapWithKeys(fn (object $row): array => [$row->column_name => $row->referenced_table_name])
        ->all();

    expect($foreignKeys)->toBe(['user_id' => 'users']);
});

test('existing identity and user rows gain null metadata and epoch zero without backfill', function () {
    $user = User::factory()->create(['email' => 'legacy@example.com']);
    $identity = UserAuthenticationIdentity::factory()->create([
        'user_id' => $user->id,
        'provider_user_id' => 'legacy-subject',
    ]);

    expect($identity->fresh()->provider_email)->toBeNull()
        ->and($user->fresh()->auth_session_version)->toBe(0);
});

test('auth session version is hidden and cannot be mass assigned', function () {
    $user = User::factory()->create();
    $user->forceFill(['auth_session_version' => 7])->save();
    $fresh = $user->fresh();

    expect($fresh->auth_session_version)->toBe(7)
        ->and($fresh->toArray())->not->toHaveKey('auth_session_version')
        ->and($fresh->only(['auth_session_version']))->toBe(['auth_session_version' => 7]);

    $fresh->fill(['auth_session_version' => 99]);
    expect($fresh->auth_session_version)->toBe(7);

    $this->actingAs($fresh)
        ->withSession([TrackAuthSessionVersion::SESSION_KEY => ['user_id' => $fresh->id, 'version' => 7]])
        ->get(route('security.edit'))
        ->assertInertia(fn (Assert $page) => $page
            ->missing('auth.user.auth_session_version')
            ->missing('auth.user.authentication_identities'));
});

test('normal Google login records verified provider email without changing the local email or subject', function () {
    $user = User::factory()->withGoogleIdentity()->create(['email' => 'local@example.com']);
    $identity = $user->authenticationIdentities()->firstOrFail();

    $resolved = app(ResolveGoogleUser::class)->handle(GoogleUser::fake([
        'id' => $identity->provider_user_id,
        'email' => 'Google.User@Example.com',
        'email_verified' => true,
    ]));

    expect($resolved->id)->toBe($user->id)
        ->and($identity->fresh()->provider_email)->toBe('google.user@example.com')
        ->and($identity->fresh()->provider_user_id)->toBe($identity->provider_user_id)
        ->and($user->fresh()->email)->toBe('local@example.com')
        ->and(UserAuthenticationIdentity::query()->count())->toBe(1);
});

test('Google registration stores verified provider metadata for the new identity', function () {
    $user = app(ResolveGoogleUser::class)->handle(GoogleUser::fake([
        'id' => 'fresh-subject',
        'email' => 'fresh@example.com',
        'email_verified' => true,
    ]));

    expect($user->authenticationIdentities()->sole()->provider_email)->toBe('fresh@example.com')
        ->and($user->email)->toBe('fresh@example.com');
});

test('unverified or missing provider metadata never updates the stored identity', function (array $attributes) {
    $user = User::factory()->withGoogleIdentity()->create();
    $identity = $user->authenticationIdentities()->firstOrFail();
    $identity->forceFill(['provider_email' => 'previous@example.com'])->save();

    expect(fn () => app(ResolveGoogleUser::class)->handle(GoogleUser::fake([
        'id' => $identity->provider_user_id,
        ...$attributes,
    ])))->toThrow(ValidationException::class);

    expect($identity->fresh()->provider_email)->toBe('previous@example.com');
})->with([
    'unverified email' => [['email' => 'new@example.com', 'email_verified' => false]],
    'missing email' => [['email' => null, 'email_verified' => true]],
    'invalid email' => [['email' => 'not-an-email', 'email_verified' => true]],
]);

test('a stale Google subject resolution never falls through to registration', function () {
    $user = User::factory()->withGoogleIdentity()->create();
    $identity = $user->authenticationIdentities()->sole();
    $deleted = false;
    DB::listen(function (QueryExecuted $query) use ($identity, $user, &$deleted): void {
        if ($deleted || ! str_contains($query->sql, 'users') || ! str_contains(strtolower($query->sql), 'for update')) {
            return;
        }

        $deleted = true;
        DB::table('user_authentication_identities')->where('id', $identity->id)->delete();
        DB::table('sessions')->where('user_id', $user->id)->delete();
        DB::table('users')->where('id', $user->id)->delete();
    });

    expect(fn () => app(ResolveGoogleUser::class)->handle(GoogleUser::fake([
        'id' => $identity->provider_user_id,
        'email' => 'stale@example.com',
        'email_verified' => true,
    ])))->toThrow(ValidationException::class);

    expect($deleted)->toBeTrue()
        ->and(User::query()->count())->toBe(1)
        ->and(User::query()->whereKey($user->id)->exists())->toBeTrue()
        ->and(UserAuthenticationIdentity::query()->count())->toBe(1);
});
