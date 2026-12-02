<?php

use App\Models\Accessory;
use App\Models\CheckoutRequest;
use App\Models\Component;
use App\Models\Consumable;
use App\Models\License;

test('checkout request soft deleted when requested asset soft deleted', function () {
    $checkoutRequest = CheckoutRequest::factory()->forAsset()->create();

    $requestedAsset = $checkoutRequest->requestedItem;

    $requestedAsset->delete();

    $this->assertSoftDeleted($checkoutRequest->fresh());
});

test('checkout request deleted when requested asset force deleted', function () {
    $checkoutRequest = CheckoutRequest::factory()->forAsset()->create();

    $requestedAsset = $checkoutRequest->requestedItem;

    $requestedAsset->forceDelete();

    $this->assertDatabaseMissing('checkout_requests', ['id' => $checkoutRequest->id]);
});

test('checkout request soft deleted when requested model soft deleted', function () {
    $checkoutRequest = CheckoutRequest::factory()->forAssetModel()->create();

    $requestedAssetModel = $checkoutRequest->requestedItem;

    $requestedAssetModel->delete();

    $this->assertSoftDeleted($checkoutRequest->fresh());
});

test('checkout request deleted when requested model force deleted', function () {
    $checkoutRequest = CheckoutRequest::factory()->forAssetModel()->create();

    $requestedAsset = $checkoutRequest->requestedItem;

    $requestedAsset->forceDelete();

    $this->assertDatabaseMissing('checkout_requests', ['id' => $checkoutRequest->id]);
});

test('checkout request soft deleted when requesting user soft deleted', function () {
    $checkoutRequest = CheckoutRequest::factory()->forAsset()->create();

    $requestingUser = $checkoutRequest->user;

    $requestingUser->delete();

    $this->assertSoftDeleted($checkoutRequest->fresh());
});

test('checkout request deleted when requesting user force deleted', function () {
    $checkoutRequest = CheckoutRequest::factory()->forAsset()->create();

    $requestingUser = $checkoutRequest->user;

    $requestingUser->forceDelete();

    $this->assertDatabaseMissing('checkout_requests', ['id' => $checkoutRequest->id]);
});

test('name property access does not trigger relation resolution', function () {
    // Regression: CalendarEventsTransformer::titleFor() falls through
    // to `$source->display_name ?? $source->name ?? ...` when the
    // source has no Presentable presenter. CheckoutRequest defines a
    // plain name() method that returns the requestable's display
    // string. Without an accessor, Eloquent's __get('name') routes
    // through getRelationValue('name') → getRelationshipFromMethod()
    // which calls name(), gets a string back instead of a Relation,
    // and throws `LogicException: name must return a relationship
    // instance`, taking down the calendar API for any install that
    // has a reservation-shape CheckoutRequest.
    $checkoutRequest = CheckoutRequest::factory()->forAsset()->create();

    expect($checkoutRequest->name)->toBe($checkoutRequest->name(), 'Property access `->name` must return the accessor value, not throw when Eloquent misinterprets name() as a relation.');
});

test('calendar url points at asset checkout with request id', function () {
    $checkoutRequest = CheckoutRequest::factory()->forAsset()->create();
    $asset = $checkoutRequest->requestedItem;

    $url = $checkoutRequest->calendarUrl();

    $this->assertStringContainsString(route('hardware.checkout.create', ['asset' => $asset->id]), $url);
    $this->assertStringContainsString('request_id='.$checkoutRequest->id, $url);
});

test('calendar url points at asset model fulfill screen with request id', function () {
    $checkoutRequest = CheckoutRequest::factory()->forAssetModel()->create();
    $model = $checkoutRequest->requestedItem;

    $url = $checkoutRequest->calendarUrl();

    $this->assertStringContainsString(route('models.fulfill-requests.create', ['model' => $model->id]), $url);
    $this->assertStringContainsString('request_id='.$checkoutRequest->id, $url);
});

test('calendar url points at component checkout with request id', function () {
    $component = Component::factory()->create();
    $checkoutRequest = CheckoutRequest::factory()->create([
        'requestable_type' => Component::class,
        'requestable_id' => $component->id,
    ]);

    $url = $checkoutRequest->calendarUrl();

    $this->assertStringContainsString(route('components.checkout.show', ['componentID' => $component->id]), $url);
    $this->assertStringContainsString('request_id='.$checkoutRequest->id, $url);
});

test('calendar url points at accessory checkout with request id', function () {
    $accessory = Accessory::factory()->create();
    $checkoutRequest = CheckoutRequest::factory()->create([
        'requestable_type' => Accessory::class,
        'requestable_id' => $accessory->id,
    ]);

    $url = $checkoutRequest->calendarUrl();

    $this->assertStringContainsString(route('accessories.checkout.show', ['accessory' => $accessory->id]), $url);
    $this->assertStringContainsString('request_id='.$checkoutRequest->id, $url);
});

test('calendar url points at consumable checkout with request id', function () {
    $consumable = Consumable::factory()->create();
    $checkoutRequest = CheckoutRequest::factory()->create([
        'requestable_type' => Consumable::class,
        'requestable_id' => $consumable->id,
    ]);

    $url = $checkoutRequest->calendarUrl();

    $this->assertStringContainsString(route('consumables.checkout.show', ['consumablesID' => $consumable->id]), $url);
    $this->assertStringContainsString('request_id='.$checkoutRequest->id, $url);
});

test('calendar url points at license checkout with request id', function () {
    $license = License::factory()->create();
    $checkoutRequest = CheckoutRequest::factory()->create([
        'requestable_type' => License::class,
        'requestable_id' => $license->id,
    ]);

    $url = $checkoutRequest->calendarUrl();

    $this->assertStringContainsString(route('licenses.checkout', ['license' => $license->id]), $url);
    $this->assertStringContainsString('request_id='.$checkoutRequest->id, $url);
});
