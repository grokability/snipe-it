<?php

use App\Models\Accessory;
use App\Models\User;

test('requires permission to export accessory report', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('reports/export/accessories'))
        ->assertForbidden();
});

test('export returns csv with correct headers', function () {
    $this->actingAs(User::factory()->canViewReports()->create())
        ->get(route('reports/export/accessories'))
        ->assertOk()
        ->assertHeader('content-type', 'text/csv; charset=utf-8');
});

test('export contains accessory data', function () {
    $accessory = Accessory::factory()->create(['name' => 'Test Widget', 'qty' => 10]);

    $this->actingAs(User::factory()->canViewReports()->create())
        ->get(route('reports/export/accessories'))
        ->assertOk()
        ->assertSeeTextInStreamedResponse('Test Widget');
});

test('export contains category name', function () {
    $accessory = Accessory::factory()->create(['name' => 'Categorized Item', 'qty' => 5]);

    $this->actingAs(User::factory()->canViewReports()->create())
        ->get(route('reports/export/accessories'))
        ->assertOk()
        ->assertSeeTextInStreamedResponse($accessory->category->name);
});

test('header row appears only once', function () {
    Accessory::factory()->count(3)->create();

    $response = $this->actingAs(User::factory()->canViewReports()->create())
        ->get(route('reports/export/accessories'));

    $response->assertOk();

    $content = $response->streamedContent();
    expect(substr_count($content, 'Accessory Name'))->toBe(1);
});

test('export reflects qty and remaining', function () {
    $accessory = Accessory::factory()->create(['name' => 'Qty Check', 'qty' => 8]);

    $response = $this->actingAs(User::factory()->canViewReports()->create())
        ->get(route('reports/export/accessories'));

    $response->assertOk();

    $content = $response->streamedContent();
    $this->assertStringContainsString('Qty Check', $content);
    $this->assertStringContainsString('8', $content);
});
