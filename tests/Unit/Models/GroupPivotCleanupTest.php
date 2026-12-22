<?php

namespace Tests\Unit\Models;

use App\Models\Group;
use App\Models\User;
use Illuminate\Support\Facades\DB;

test('deleting group detaches users groups pivot rows', function () {
    $group = Group::factory()->create();
    $users = User::factory()->count(3)->create();
    $group->users()->attach($users->pluck('id')->all());

    expect(DB::table('users_groups')->where('group_id', $group->id)->count())->toEqual(3);

    $group->delete();

    expect(DB::table('users_groups')->where('group_id', $group->id)->count())->toEqual(0);
});

test('deleting group does not delete users', function () {
    $group = Group::factory()->create();
    $users = User::factory()->count(2)->create();
    $group->users()->attach($users->pluck('id')->all());

    $group->delete();

    foreach ($users as $user) {
        $this->assertDatabaseHas('users', ['id' => $user->id]);
    }
});
