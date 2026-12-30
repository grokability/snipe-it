<?php

namespace Tests\Feature\Livewire;

use App\Helpers\Helper;
use App\Livewire\IntegrationSettingsForm;
use App\Models\Company;
use App\Models\Setting;
use App\Models\User;
use Livewire\Livewire;

test('clear and save remembers Slack without requiring a replacement webhook', function () {
    $this->settings->enableMicrosoftTeamsWebhook();

    Livewire::actingAs(User::factory()->superuser()->create())
        ->test(IntegrationSettingsForm::class)
        ->set('webhook_selected', 'slack')
        ->call('clearSettings')
        ->assertHasNoErrors()
        ->assertSee(trans('admin/settings/message.update.success'));

    $this->assertDatabaseHas('settings', [
        'webhook_selected' => 'slack',
        'webhook_endpoint' => '',
        'webhook_channel' => '',
        'webhook_botname' => '',
    ]);

    Livewire::test(IntegrationSettingsForm::class)
        ->assertSet('webhook_selected', 'slack')
        ->assertSet('warning', null);
});

test('clearing the active integration does not restore its old details when reselected', function () {
    $this->settings->enableSlackWebhook();

    Livewire::actingAs(User::factory()->superuser()->create())
        ->test(IntegrationSettingsForm::class)
        ->call('clearSettings')
        ->set('webhook_selected', 'general')
        ->set('webhook_selected', 'slack')
        ->assertSet('webhook_endpoint', '')
        ->assertSet('webhook_channel', '')
        ->assertSet('webhook_botname', '');
});

test('clearing a company integration saves its selection without changing global settings', function () {
    $this->settings->enableSlackWebhook();
    $company = Company::factory()->create([
        'webhook_selected' => 'slack',
        'webhook_channel' => '#company',
        'webhook_botname' => 'Bot',
    ]);

    Livewire::actingAs(User::factory()->superuser()->create())
        ->test(IntegrationSettingsForm::class, ['company' => $company])
        ->set('webhook_selected', 'google')
        ->call('clearSettings')
        ->assertHasNoErrors();

    $this->assertDatabaseHas('companies', [
        'id' => $company->id,
        'webhook_selected' => 'google',
        'webhook_endpoint' => '',
        'webhook_channel' => '',
        'webhook_botname' => '',
    ]);
    $this->assertDatabaseHas('settings', ['webhook_selected' => 'slack', 'webhook_channel' => '#it']);
});

test('clear and save dismisses the warning from an old Teams endpoint', function () {
    $this->settings->set(['webhook_selected' => 'microsoft', 'webhook_endpoint' => 'https://example.test/legacy']);
    expect(Helper::deprecationCheck())->toHaveKey('ms_teams_deprecated');

    Livewire::actingAs(User::factory()->superuser()->create())
        ->test(IntegrationSettingsForm::class)
        ->assertSet('warning', trans('admin/settings/message.webhook.ms_teams_deprecation'))
        ->set('webhook_selected', 'general')
        ->call('clearSettings')
        ->assertSet('warning', null);
});

test('an integration with no channel input can be configured after clearing it', function (string $provider) {
    config(['app.webhook_allow_internal_targets' => true]);
    $this->settings->enableSlackWebhook();
    Livewire::actingAs(User::factory()->superuser()->create())
        ->test(IntegrationSettingsForm::class)
        ->set('webhook_selected', $provider)
        ->call('clearSettings');

    expect(Helper::deprecationCheck())->toBeEmpty();
    Livewire::test(IntegrationSettingsForm::class)
        ->assertSet('webhook_selected', $provider)
        ->assertSet('warning', null)
        ->set('webhook_endpoint', 'https://example.test/workflows/new')
        ->assertSee(trans('admin/settings/general.webhook_test', ['app' => ucfirst($provider)]))
        ->call('submit')
        ->assertHasNoErrors();

    $this->assertDatabaseHas('settings', [
        'webhook_selected' => $provider,
        'webhook_endpoint' => 'https://example.test/workflows/new',
    ]);
})->with(['google', 'microsoft']);

test('demo mode leaves the saved webhook intact', function () {
    $this->settings->enableSlackWebhook();
    config(['app.lock_passwords' => true]);

    Livewire::actingAs(User::factory()->superuser()->create())
        ->test(IntegrationSettingsForm::class)
        ->set('webhook_selected', 'general')
        ->call('clearSettings')
        ->assertSet('error', trans('general.feature_disabled'))
        ->assertSet('success', null);

    $this->assertDatabaseHas('settings', ['webhook_selected' => 'slack', 'webhook_channel' => '#it']);
});

test('an invalid integration cannot replace or clear the saved webhook', function () {
    $this->settings->enableSlackWebhook();

    Livewire::actingAs(User::factory()->superuser()->create())
        ->test(IntegrationSettingsForm::class)
        ->set('webhook_selected', 'unknown')
        ->call('clearSettings')
        ->assertHasErrors(['webhook_selected' => 'in'])
        ->assertSet('success', null);

    $this->assertDatabaseHas('settings', ['webhook_selected' => 'slack', 'webhook_channel' => '#it']);
});

test('a failed clear does not report success or replace the saved webhook', function () {
    $this->settings->enableSlackWebhook();
    Setting::saving(fn () => false);

    Livewire::actingAs(User::factory()->superuser()->create())
        ->test(IntegrationSettingsForm::class)
        ->set('webhook_selected', 'general')
        ->call('clearSettings')
        ->assertSet('success', null)
        ->assertSet('error', trans('admin/settings/message.update.error'))
        ->set('webhook_selected', 'slack')
        ->assertSet('webhook_channel', '#it');

    $this->assertDatabaseHas('settings', ['webhook_selected' => 'slack', 'webhook_channel' => '#it']);
});
