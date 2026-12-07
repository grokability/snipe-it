<?php

use App\Models\ReportTemplate;
use App\Models\User;

test('non creator cannot see private template via model scope', function () {
    $creator = User::factory()->create();
    $intruder = User::factory()->canViewReports()->create();

    $private = ReportTemplate::factory()->for($creator, 'creator')->notShared()->create();

    $this->actingAs($intruder);
    expect(ReportTemplate::find($private->id))->toBeNull('Private template must not resolve via the global scope for a non-creator.');
});

test('non creator gets non oracular response from show endpoint for private template', function () {
    $creator = User::factory()->create();
    $intruder = User::factory()->canViewReports()->create();

    $private = ReportTemplate::factory()
        ->for($creator, 'creator')
        ->notShared()
        ->create(['name' => 'report-template-show-oracle-'.uniqid()]);

    $response = $this->actingAs($intruder)
        ->get(route('report-templates.show', $private->id));

    $response->assertRedirect(route('reports/custom'));
    $this->assertStringNotContainsString(
        $private->name,
        $response->getContent() ?: '',
        'Response body must not contain the private template name for a non-creator.',
    );
});

test('creator can still read their own private template', function () {
    $creator = User::factory()->canViewReports()->create();
    $private = ReportTemplate::factory()->for($creator, 'creator')->notShared()->create();

    $this->actingAs($creator)
        ->get(route('report-templates.show', $private->id))
        ->assertOk();
});

test('shared templates remain readable by any reports viewer', function () {
    $creator = User::factory()->create();
    $viewer = User::factory()->canViewReports()->create();

    $shared = ReportTemplate::factory()->for($creator, 'creator')->shared()->create();

    $this->actingAs($viewer)
        ->get(route('report-templates.show', $shared->id))
        ->assertOk();
});
