<?php

namespace Tests\Feature\Users\Ui;

use App\Models\Asset;
use App\Models\Company;
use App\Models\User;

test('all merge sources are authorized before the first source is changed', function () {
    $actor = User::factory()->deleteUsers()->viewUsers()->create();
    $source = User::factory()->create();
    $protectedSource = User::factory()->superuser()->create();
    $asset = Asset::factory()->assignedToUser($source)->create();

    $this->actingAs($actor)->post(route('users.merge.save'), [
        'ids_to_merge' => [$source->id, $protectedSource->id],
        'merge_into_id' => $actor->id,
    ])->assertRedirect(route('users.index'))->assertSessionHas('error');

    expect($source->fresh()->trashed())->toBeFalse()
        ->and($protectedSource->fresh()->trashed())->toBeFalse()
        ->and((int) $asset->fresh()->assigned_to)->toBe($source->id);
});

test('foreign merge targets are not accessible to a company scoped actor', function () {
    $this->settings->enableMultipleFullCompanySupport();
    [$companyA, $companyB] = Company::factory()->count(2)->create();
    $actor = User::factory()->deleteUsers()->viewUsers()->forCompany($companyA)->create();
    $source = User::factory()->forCompany($companyA)->create();
    $target = User::factory()->forCompany($companyB)->create();

    $this->actingAs($actor)->post(route('users.merge.save'), [
        'ids_to_merge' => [$source->id],
        'merge_into_id' => $target->id,
    ])->assertRedirect(route('users.index'))->assertSessionHas('error');

    expect($source->fresh()->trashed())->toBeFalse();
});

test('self only merge requests leave the user active', function () {
    $actor = User::factory()->deleteUsers()->viewUsers()->create();

    $this->actingAs($actor)->post(route('users.merge.save'), [
        'ids_to_merge' => [$actor->id],
        'merge_into_id' => $actor->id,
    ])->assertRedirect()->assertSessionHas('error');

    expect($actor->fresh()->trashed())->toBeFalse();
});

test('invalid merge selections are rejected before modifying users', function (array $input) {
    $actor = User::factory()->deleteUsers()->viewUsers()->create();

    $this->actingAs($actor)->post(route('users.merge.save'), $input)
        ->assertRedirect()->assertSessionHasErrors();

    expect($actor->fresh()->trashed())->toBeFalse();
})->with([
    'missing selections' => [[]],
    'scalar selection' => [['ids_to_merge' => 'invalid', 'merge_into_id' => 1]],
]);

test('a missing source rejects the whole selection before any user is merged', function () {
    $actor = User::factory()->deleteUsers()->viewUsers()->create();
    $source = User::factory()->create();

    $this->actingAs($actor)->post(route('users.merge.save'), [
        'ids_to_merge' => [$source->id, 999999],
        'merge_into_id' => $actor->id,
    ])->assertNotFound();

    expect($source->fresh()->trashed())->toBeFalse();
});
