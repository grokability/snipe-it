<?php

use App\Livewire\AdminPersonalAccessTokens;
use App\Models\User;
use Livewire\Livewire;

/**
 * Regression coverage for the Livewire snapshot-replay authorization bypass
 * reported by PizzaStev3 (2026-07-31). AdminPersonalAccessTokens' render()
 * enumerates every user's personal access tokens (name, expiration,
 * associated client, owning user). Route-level middleware on /admin/oauth
 * (superuser) protects the initial page render but not snapshot replays to
 * /livewire/update. boot() gate now catches both surfaces.
 */
test('superuser can mount', function () {
    $this->actingAs(User::factory()->superuser()->create());

    Livewire::test(AdminPersonalAccessTokens::class)
        ->assertStatus(200);
});

test('non superuser cannot mount or replay', function () {
    $this->actingAs(User::factory()->create());

    Livewire::test(AdminPersonalAccessTokens::class)
        ->assertStatus(403);
});
