<?php

use App\Models\User;

test('permission required to view label settings', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('settings.labels.index'))
        ->assertForbidden();
});

function previewUrl(array $query = []): string
{
    return route('labels.customizer-preview', ['labelName' => 'DefaultLabel'] + $query);
}

test('requires superuser', function () {
    $this->actingAs(User::factory()->create())
        ->get(previewUrl())
        ->assertForbidden();
});

test('rejects remote font name', function () {
    $this->actingAs(User::factory()->superuser()->create())
        ->get(previewUrl(['content' => ['title_font' => 'http://127.0.0.1:1/x']]))
        ->assertSessionHasErrors('content.title_font');
});

test('rejects filesystem path font name', function () {
    $this->actingAs(User::factory()->superuser()->create())
        ->get(previewUrl(['content' => ['tag_font' => '/tmp/pwn']]))
        ->assertSessionHasErrors('content.tag_font');
});

test('rejects out of allowlist font on every font field', function () {
    $user = User::factory()->superuser()->create();

    foreach (['tag_font', 'title_font', 'field_label_font', 'field_value_font'] as $field) {
        $this->actingAs($user)
            ->get(previewUrl(['content' => [$field => 'notarealfont']]))
            ->assertSessionHasErrors("content.$field");
    }
});

test('allows a font the customizer exposes', function () {
    $this->actingAs(User::factory()->superuser()->create())
        ->get(previewUrl(['content' => ['title_font' => 'freesans']]))
        ->assertSessionDoesntHaveErrors('content.title_font');
});
