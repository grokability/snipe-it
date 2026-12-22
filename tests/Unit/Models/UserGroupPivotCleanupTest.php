<?php

namespace Tests\Unit\Models;

use App\Models\Group;
use App\Models\User;
use Illuminate\Support\Facades\DB;

test('force deleting user detaches users groups pivot rows', function () {
    $user = User::factory()->create();
    $groups = Group::factory()->count(2)->create();
    $user->groups()->attach($groups->pluck('id')->all());

    expect(DB::table('users_groups')->where('user_id', $user->id)->count())->toEqual(2);

    $user->forceDelete();

    expect(DB::table('users_groups')->where('user_id', $user->id)->count())->toEqual(0);
});

test('soft deleting user preserves users groups pivot rows', function () {
    $user = User::factory()->create();
    $groups = Group::factory()->count(2)->create();
    $user->groups()->attach($groups->pluck('id')->all());

    $user->delete();

    expect(DB::table('users_groups')->where('user_id', $user->id)->count())->toEqual(2);
});

test('force deleting user does not delete groups', function () {
    $user = User::factory()->create();
    $groups = Group::factory()->count(2)->create();
    $user->groups()->attach($groups->pluck('id')->all());

    $user->forceDelete();

    foreach ($groups as $group) {
        $this->assertDatabaseHas('permission_groups', ['id' => $group->id]);
    }
});
