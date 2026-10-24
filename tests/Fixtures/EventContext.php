<?php

use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;

/** @return array{User, Wedding} */
function eventContext(): array
{
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create(['wedding_date' => '2027-01-15', 'wedding_end_date' => '2027-01-16']);
    WeddingMember::factory()->owner()->for($user)->for($wedding)->create();

    return [$user, $wedding];
}

/** @param array<string, mixed> $overrides
 * @return array<string, mixed>
 */
function eventInput(array $overrides = []): array
{
    return [...['title' => 'Reception', 'start_at' => '2027-01-15T10:00', 'end_at' => '2027-01-15T12:00', 'location' => 'Hall'], ...$overrides];
}
