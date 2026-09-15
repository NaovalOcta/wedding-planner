<?php

use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;

test('eligible deletion removes owned Weddings and only foreign memberships', function () {
    $target = User::factory()->deactivatedAt(now()->subDays(31))->create();
    $collaborator = User::factory()->create();
    $ownedWedding = Wedding::factory()->create();
    $foreignWedding = Wedding::factory()->create();
    WeddingMember::factory()->owner()->create(['user_id' => $target->id, 'wedding_id' => $ownedWedding->id]);
    WeddingMember::factory()->create(['user_id' => $target->id, 'wedding_id' => $foreignWedding->id]);
    WeddingMember::factory()->owner()->create(['user_id' => $collaborator->id, 'wedding_id' => $foreignWedding->id]);

    $this->actingAs($target)->delete(route('account.permanent-deletion.destroy'), [
        'password' => 'password',
        'confirm_permanent_deletion' => true,
    ])->assertRedirect(route('login'));

    $this->assertDatabaseMissing('users', ['id' => $target->id]);
    $this->assertDatabaseMissing('weddings', ['id' => $ownedWedding->id]);
    $this->assertDatabaseHas('weddings', ['id' => $foreignWedding->id]);
    $this->assertDatabaseHas('wedding_members', ['user_id' => $collaborator->id, 'wedding_id' => $foreignWedding->id]);
    $this->assertDatabaseMissing('wedding_members', ['user_id' => $target->id, 'wedding_id' => $foreignWedding->id]);
});
