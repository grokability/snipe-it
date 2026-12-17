<?php

namespace Tests\Feature\Depreciations\Ui;

use App\Models\Depreciation;
use App\Models\User;

test('page renders', function () {
    $this->actingAs(User::factory()->superuser()->create())
        ->get(route('depreciations.show', Depreciation::factory()->create()->id))
        ->assertOk();
});
