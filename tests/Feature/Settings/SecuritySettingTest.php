<?php

use App\Models\User;

test('permission required to view security settings', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('settings.security.index'))
        ->assertForbidden();
});
