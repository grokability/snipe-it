<?php

namespace Tests\Unit\Models;

use App\Enums\ActionType;
use App\Models\License;
use App\Models\User;
use Carbon\Carbon;

test('adding seats is logged when updating', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $license = License::factory()->create(['seats' => 2]);

    $license->update(['seats' => 6]);

    $this->assertDatabaseHas('action_logs', [
        'created_by' => $user->id,
        'action_type' => ActionType::AddSeats,
        'item_type' => License::class,
        'item_id' => $license->id,
        'deleted_at' => null,
        // relevant for this test:
        'quantity' => 4,
        'note' => 'added 4 seats',
    ]);
});

test('removing seats is logged when updating', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $license = License::factory()->create(['seats' => 6]);

    $license->update(['seats' => 3]);

    $this->assertDatabaseHas('action_logs', [
        'created_by' => $user->id,
        'action_type' => ActionType::DeleteSeats,
        'item_type' => License::class,
        'item_id' => $license->id,
        'deleted_at' => null,
        // relevant for this test:
        'quantity' => 3,
        'note' => 'deleted 3 seats',
    ]);
});

test('percent remaining returns zero when seats are zero', function () {
    $license = new class extends License
    {
        public int $remaining = 8;

        public function remaincount(): int
        {
            return $this->remaining;
        }
    };
    $license->seats = 0;

    expect($license->percentRemaining())->toEqual(0);
});

test('percent remaining returns expected available ratio', function () {
    $license = new class extends License
    {
        public int $remaining = 6;

        public function remaincount(): int
        {
            return $this->remaining;
        }
    };
    $license->seats = 12;

    expect($license->percentRemaining())->toEqual(50.0);
});

test('percent remaining clamps remaining to valid bounds', function () {
    $license = new class extends License
    {
        public int $remaining = -3;

        public function remaincount(): int
        {
            return $this->remaining;
        }
    };
    $license->seats = 10;
    expect($license->percentRemaining())->toEqual(0.0);

    $license->remaining = 99;
    expect($license->percentRemaining())->toEqual(100.0);
});

test('depreciation progress percent is available for license', function () {
    Carbon::setTestNow(Carbon::create(2026, 1, 1, 0, 0, 0));

    try {
        $license = new class extends License
        {
            public function depreciated_date()
            {
                return date_create('2027-01-01');
            }
        };

        $license->purchase_date = '2025-01-01';

        expect($license->depreciationProgressPercent())->toBe(50.0);
    } finally {
        Carbon::setTestNow();
    }
});

test('depreciation progress percent returns zero when dates are missing', function () {
    $license = new class extends License
    {
        public function depreciated_date()
        {
            return null;
        }
    };

    $license->purchase_date = null;

    expect($license->depreciationProgressPercent())->toBe(0.0);
});
