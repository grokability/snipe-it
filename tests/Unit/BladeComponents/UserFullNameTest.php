<?php

namespace Tests\Unit\BladeComponents;

use App\Models\User;
use Closure;
use Illuminate\Support\Facades\View;

test('component', function (User $actor, ?User $user, Closure $assertions) {
    // $user->displayName();

    // \Log::error($user->toArray());

    $this->actingAs($actor);

    $renderedTemplateString = View::make('blade.full-user-name', ['user' => $user])->render();

    $assertions($renderedTemplateString);
})->with([
    'Renders link to user if they exist and the authenticated user can view them' => [
        fn () => [
            'actor' => User::factory()->viewUsers()->create(),
            'user' => User::factory()->create(['first_name' => 'Jim', 'last_name' => 'Bagg', 'display_name' => null]),
            'assertions' => function ($rendered) {
                expect($rendered)->toContain('<a ');
                expect($rendered)->toContain('Jim Bagg');
            },
        ],
    ],

    'Renders struck-through link to user if they are deleted and the authenticated user can view them' => [
        fn () => [
            'actor' => User::factory()->viewUsers()->create(),
            'user' => User::factory()->deleted()->create(['first_name' => 'Jim', 'last_name' => 'Bagg', 'display_name' => 'Jim Baggins']),
            'assertions' => function ($rendered) {
                expect($rendered)->toContain('<s><a ');
                expect($rendered)->toContain('Jim Bagg');
            },
        ],
    ],

    'Renders name without link if the authenticated user cannot view them' => [
        fn () => [
            'actor' => User::factory()->create(),
            'user' => User::factory()->create(['first_name' => 'Jim', 'last_name' => 'Bagg',  'display_name' => 'Jim Bagg']),
            'assertions' => function ($rendered) {
                expect($rendered)->toContain('<span>Jim Bagg');
                expect($rendered)->not->toContain('<a ');
            },
        ],
    ],

    'Renders struck-through name without link if the user is deleted and the authenticated user cannot view them' => [
        fn () => [
            'actor' => User::factory()->create(),
            'user' => User::factory()->deleted()->create(['first_name' => 'Jim', 'last_name' => 'Bagg',  'display_name' => 'Jim Bagg']),
            'assertions' => function ($rendered) {
                expect($rendered)->toContain('<s><span>Jim Bagg');
            },
        ],
    ],

    'Renders nothing if the provided user is null' => [
        fn () => [
            'actor' => User::factory()->create(),
            'user' => null,
            'assertions' => function ($rendered) {
                expect($rendered)->toBeEmpty();
            },
        ],
    ],
]);
