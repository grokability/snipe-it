<?php

/**
 * Sweep test that locks in HTML-escaping of user-controlled model attributes
 * across every presenter that renders a name/display_name into an HTML sink.
 *
 * The motivating bug (FD-56438, fixed in 36d472489c) was a stored XSS where
 * DepartmentPresenter::formattedNameLink()'s fallback branch (rendered for
 * users without departments.view) returned the department name unescaped.
 * The shape "permission-gated branch selection where only one branch
 * escapes" is easy to miss in review, so this test exercises both branches
 * of every listed presenter method with a script-tag payload and asserts
 * the raw payload never appears in the output.
 *
 * Adding a new presenter method that emits a user-controlled string into
 * HTML? Add it to the cases below so a future refactor cannot silently
 * drop an e(...) call.
 */

namespace Tests\Unit\Presenters;

use App\Models\Accessory;
use App\Models\Asset;
use App\Models\AssetModel;
use App\Models\Category;
use App\Models\Company;
use App\Models\Component;
use App\Models\Consumable;
use App\Models\CustomFieldset;
use App\Models\Department;
use App\Models\Depreciation;
use App\Models\License;
use App\Models\Location;
use App\Models\Manufacturer;
use App\Models\PredefinedKit;
use App\Models\Supplier;
use App\Models\User;

const PAYLOAD = '<script>alert(1)</script>';

const EXPECTED_ESCAPED = '&lt;script&gt;alert(1)&lt;/script&gt;';

function assertMethodsEscape(object $item, array $methods, string $branchLabel): void
{
    foreach ($methods as $method) {
        $output = $item->present()->{$method}();

        expect($output)->toBeString("{$branchLabel}: {$method} should return a string");
        test()->assertStringContainsString(
            EXPECTED_ESCAPED,
            $output,
            "{$branchLabel}: {$method} did not emit the HTML-escaped payload"
        );
        test()->assertStringNotContainsString(
            PAYLOAD,
            $output,
            "{$branchLabel}: {$method} emitted the raw payload unescaped"
        );
    }
}

/**
 * Both branches must escape: the fallback (viewer lacks the resource's
 * view ability) AND the can-view branch (viewer has it, tested via
 * superuser which bypasses every ability check).
 */
test('presenter methods escape user input', function (string $modelClass, array $attributes, array $methods) {
    $item = $modelClass::factory()->create($attributes);

    // Fallback branch: authenticate as a permissionless user.
    $this->actingAs(User::factory()->create());
    assertMethodsEscape($item, $methods, 'fallback branch (viewer lacks resource view ability)');

    // Can-view branch: authenticate as a superuser to bypass every gate.
    $this->actingAs(User::factory()->superuser()->create());
    assertMethodsEscape($item, $methods, 'can-view branch');
})->with([
    // Simple name-based presenters.
    'Accessory::nameUrl' => [Accessory::class, ['name' => PAYLOAD], ['nameUrl']],
    'AssetModel' => [AssetModel::class, ['name' => PAYLOAD], ['nameUrl', 'formattedNameLink']],
    'Asset' => [Asset::class, ['name' => PAYLOAD], ['nameUrl', 'formattedNameLink']],
    'Category' => [Category::class, ['name' => PAYLOAD], ['nameUrl', 'formattedNameLink']],
    'Company' => [Company::class, ['name' => PAYLOAD], ['nameUrl', 'formattedNameLink']],
    'Component::nameUrl' => [Component::class, ['name' => PAYLOAD], ['nameUrl']],
    'Consumable::nameUrl' => [Consumable::class, ['name' => PAYLOAD], ['nameUrl']],
    'CustomFieldset::nameUrl' => [CustomFieldset::class, ['name' => PAYLOAD], ['nameUrl']],
    'Department' => [Department::class, ['name' => PAYLOAD], ['nameUrl', 'formattedNameLink', 'viewUrl']],
    'Depreciation' => [Depreciation::class, ['name' => PAYLOAD], ['nameUrl', 'formattedNameLink']],
    'License::nameUrl' => [License::class, ['name' => PAYLOAD], ['nameUrl']],
    'Location' => [Location::class, ['name' => PAYLOAD], ['nameUrl', 'formattedNameLink']],
    'Manufacturer' => [Manufacturer::class, ['name' => PAYLOAD], ['nameUrl', 'formattedNameLink']],
    'PredefinedKit::nameUrl' => [PredefinedKit::class, ['name' => PAYLOAD], ['nameUrl']],
    'Supplier' => [Supplier::class, ['name' => PAYLOAD], ['nameUrl', 'formattedNameLink', 'viewUrl']],

    // User composes display_name from first_name + last_name, so plant
    // the payload in first_name (last_name kept plain).
    'User' => [User::class, ['first_name' => PAYLOAD, 'last_name' => 'X'], ['nameUrl', 'formattedNameLink']],
]);
