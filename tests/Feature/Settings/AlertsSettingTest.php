<?php

use App\Models\User;

test('permission required to view alert settings', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('settings.alerts.index'))
        ->assertForbidden();
});

test('admin cc email array can be saved', function () {
    $response = $this->actingAs(User::factory()->superuser()->create())
        ->post(route('settings.alerts.save', [
            'alert_email' => 'me@example.com,you@example.com',
            'admin_cc_always' => '1',
        ]))
        ->assertStatus(302)
        ->assertValid('alert_email')
        ->assertRedirect(route('settings.index'))
        ->assertSessionHasNoErrors();
    $this->followRedirects($response)->assertSee('alert-success');
});

test('can update admin cc always to true', function () {
    $this->settings->disableAdminCCAlways();

    $this->actingAs(User::factory()->superuser()->create())
        ->post(route('settings.alerts.save', ['admin_cc_always' => '1']));

    $this->assertDatabaseHas('settings', ['admin_cc_always' => '1']);
});

test('can update admin cc always to false', function () {
    $this->settings->enableAdminCC()->enableAdminCCAlways();

    $this->actingAs(User::factory()->superuser()->create())
        ->post(route('settings.alerts.save', ['admin_cc_always' => '0']));

    $this->assertDatabaseHas('settings', ['admin_cc_always' => '0']);
});
