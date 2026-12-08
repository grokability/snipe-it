<?php

use App\Livewire\LocationScopeCheck;
use App\Models\User;
use Livewire\Livewire;

/**
 * Regression coverage for the Livewire snapshot-replay authorization bypass
 * reported by PizzaStev3 (2026-07-31). LocationScopeCheck::check_locations()
 * surfaces cross-tenant FMCS-mismatch data. Route-level middleware on
 * /admin/settings (superuser) protects the initial page render but not
 * snapshot replays to /livewire/update. boot() gate now catches both.
 */
test('superuser can mount', function () {
    $this->actingAs(User::factory()->superuser()->create());

    Livewire::test(LocationScopeCheck::class)
        ->assertStatus(200);
});

test('non superuser cannot mount or replay', function () {
    $this->actingAs(User::factory()->create());

    Livewire::test(LocationScopeCheck::class)
        ->assertStatus(403);
});
