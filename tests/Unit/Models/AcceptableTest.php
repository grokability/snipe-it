<?php

use App\Models\Accessory;
use App\Models\Asset;
use App\Models\CheckoutAcceptance;
use App\Models\Component;
use App\Models\Consumable;
use App\Models\LicenseSeat;
use Illuminate\Database\Eloquent\Model;

/**
 * @param  class-string<Model>  $modelClass
 */
test('deleting an item clears only its pending acceptances', function (string $modelClass, bool $forceDelete) {
    [$item, $other] = Model::withoutEvents(fn () => [
        $modelClass::factory()->create(),
        $modelClass::factory()->create(),
    ]);
    $pending = acceptanceFor($item);
    $accepted = acceptanceFor($item, ['accepted_at' => now()]);
    $declined = acceptanceFor($item, ['declined_at' => now()]);
    $unrelated = acceptanceFor($other);

    $method = 'delete';
    if ($forceDelete) {
        // yes, this is silly, but otherwise Codacy yells at me
        $method = 'forceDelete';
    }
    $item->$method();

    $this->assertSoftDeleted($pending);
    $this->assertNotSoftDeleted($accepted);
    $this->assertNotSoftDeleted($declined);
    $this->assertNotSoftDeleted($unrelated);
})->with('modelDeletions');

/**
 * @return array<string, array{class-string<Model>, bool}>
 */
dataset('modelDeletions', function () {
    $cases = [];
    foreach ([Asset::class, Accessory::class, Component::class, Consumable::class, LicenseSeat::class] as $modelClass) {
        $cases[class_basename($modelClass).' soft delete'] = [$modelClass, false];
        $cases[class_basename($modelClass).' force delete'] = [$modelClass, true];
    }

    return $cases;
});

test('deletion does not clear another item type with the same id', function () {
    [$asset, $consumable] = Model::withoutEvents(function (): array {
        $asset = Asset::factory()->create();

        return [$asset, Consumable::factory()->create(['id' => $asset->id])];
    });
    $pending = acceptanceFor($consumable);

    $asset->delete();

    $this->assertNotSoftDeleted($pending);
});

/**
 * @param  array{accepted_at?: \DateTimeInterface, declined_at?: \DateTimeInterface}  $attributes
 */
function acceptanceFor(Model $item, array $attributes = []): CheckoutAcceptance
{
    return CheckoutAcceptance::factory()
        ->withoutActionLog()
        ->for($item, 'checkoutable')
        ->create($attributes);
}
