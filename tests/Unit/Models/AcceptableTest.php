<?php

namespace Tests\Unit\Models;

use App\Models\Accessory;
use App\Models\Asset;
use App\Models\CheckoutAcceptance;
use App\Models\Component;
use App\Models\Consumable;
use App\Models\LicenseSeat;
use Illuminate\Database\Eloquent\Model;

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
    $item->{$method}();

    $this->assertSoftDeleted($pending);
    $this->assertNotSoftDeleted($accepted);
    $this->assertNotSoftDeleted($declined);
    $this->assertNotSoftDeleted($unrelated);
})->with([
    'Asset soft delete' => [Asset::class, false],
    'Asset force delete' => [Asset::class, true],
    'Accessory soft delete' => [Accessory::class, false],
    'Accessory force delete' => [Accessory::class, true],
    'Component soft delete' => [Component::class, false],
    'Component force delete' => [Component::class, true],
    'Consumable soft delete' => [Consumable::class, false],
    'Consumable force delete' => [Consumable::class, true],
    'LicenseSeat soft delete' => [LicenseSeat::class, false],
    'LicenseSeat force delete' => [LicenseSeat::class, true],
]);

test('deletion does not clear another item type with the same id', function () {
    [$asset, $consumable] = Model::withoutEvents(function (): array {
        $asset = Asset::factory()->create();

        return [$asset, Consumable::factory()->create(['id' => $asset->id])];
    });
    $pending = acceptanceFor($consumable);

    $asset->delete();

    $this->assertNotSoftDeleted($pending);
});
