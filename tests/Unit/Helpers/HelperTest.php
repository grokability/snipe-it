<?php

namespace Tests\Unit\Helpers;

use App\Helpers\Helper;
use App\Models\Location;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Session;

test('check if required returns false when class is null', function () {
    expect(Helper::checkIfRequired(null, 'name'))->toBeFalse();
});

test('check if required detects required field on a real model', function () {
    // Location::$rules declares 'name' => 'required|max:255|unique_undeleted'
    expect(Helper::checkIfRequired(new Location, 'name'))->toBeTrue();
});

test('check if required returns false for a non required field', function () {
    // Location's 'address' is 'max:191|nullable' — no required rule.
    expect(Helper::checkIfRequired(new Location, 'address'))->toBeFalse();
});

test('check if required returns false for unknown field', function () {
    expect(Helper::checkIfRequired(new Location, 'no_such_field_on_location'))->toBeFalse();
});

test('default chart colors method handles high values', function () {
    expect(Helper::defaultChartColors(1000))->toBeString();
});

test('default chart colors method handles negative numbers', function () {
    expect(Helper::defaultChartColors(-1))->toBeString();
});

test('parse currency method', function () {
    $this->settings->set(['default_currency' => 'USD', 'digit_separator' => '1,234.56']);
    expect(Helper::ParseCurrency('USD 12.34'))->toBe(12.34);
    expect(Helper::ParseCurrency('8,888.00'))->toBe(8888.0); // US thousands comma
    expect(Helper::ParseCurrency('8888.00'))->toBe(8888.0); // US plain

    $this->settings->set(['digit_separator' => '1.234,56']);
    expect(Helper::ParseCurrency('12,34'))->toBe(12.34);
    expect(Helper::ParseCurrency('8.888,00'))->toBe(8888.0); // EU thousands dot
    expect(Helper::ParseCurrency('8888,00'))->toBe(8888.0); // EU plain
});

test('get redirect option method', function () {
    $test_data = [
        'Option target: redirect for user assigned to ' => [
            'request' => (object) ['assigned_user' => 22],
            'id' => 1,
            'checkout_to_type' => 'user',
            'redirect_option' => 'target',
            'table' => 'Assets',
            'route' => route('users.show', 22),
        ],
        'Option target: redirect location assigned to ' => [
            'request' => (object) ['assigned_location' => 10],
            'id' => 2,
            'checkout_to_type' => 'location',
            'redirect_option' => 'target',
            'table' => 'Locations',
            'route' => route('locations.show', 10),
        ],
        'Option target: redirect back to asset assigned to ' => [
            'request' => (object) ['assigned_asset' => 101],
            'id' => 3,
            'checkout_to_type' => 'asset',
            'redirect_option' => 'target',
            'table' => 'Assets',
            'route' => route('hardware.show', 101),
        ],
        'Option item: redirect back to asset ' => [
            'request' => (object) ['assigned_asset' => null],
            'id' => 999,
            'checkout_to_type' => null,
            'redirect_option' => 'item',
            'table' => 'Assets',
            'route' => route('hardware.show', 999),
        ],
        'Option index: redirect back to asset index ' => [
            'request' => (object) ['assigned_asset' => null],
            'id' => null,
            'checkout_to_type' => null,
            'redirect_option' => 'index',
            'table' => 'Assets',
            'route' => route('hardware.index'),
        ],

        'Option item: redirect back to user ' => [
            'request' => (object) ['assigned_asset' => null],
            'id' => 999,
            'checkout_to_type' => null,
            'redirect_option' => 'item',
            'table' => 'Users',
            'route' => route('users.show', 999),
        ],

        'Option index: redirect back to user index ' => [
            'request' => (object) ['assigned_asset' => null],
            'id' => null,
            'checkout_to_type' => null,
            'redirect_option' => 'index',
            'table' => 'Users',
            'route' => route('users.index'),
        ],

        'Option item: redirect back to license ' => [
            'request' => (object) ['assigned_asset' => null],
            'id' => 999,
            'checkout_to_type' => null,
            'redirect_option' => 'item',
            'table' => 'Licenses',
            'route' => route('licenses.show', 999),
        ],

        'Option index: redirect back to license index ' => [
            'request' => (object) ['assigned_asset' => null],
            'id' => null,
            'checkout_to_type' => null,
            'redirect_option' => 'index',
            'table' => 'Licenses',
            'route' => route('licenses.index'),
        ],

        'Option item: redirect back to accessory list ' => [
            'request' => (object) ['assigned_asset' => null],
            'id' => 999,
            'checkout_to_type' => null,
            'redirect_option' => 'item',
            'table' => 'Accessories',
            'route' => route('accessories.show', 999),
        ],

        'Option index: redirect back to accessory index ' => [
            'request' => (object) ['assigned_asset' => null],
            'id' => null,
            'checkout_to_type' => null,
            'redirect_option' => 'index',
            'table' => 'Accessories',
            'route' => route('accessories.index'),
        ],
        'Option item: redirect back to consumable ' => [
            'request' => (object) ['assigned_asset' => null],
            'id' => 999,
            'checkout_to_type' => null,
            'redirect_option' => 'item',
            'table' => 'Consumables',
            'route' => route('consumables.show', 999),
        ],

        'Option index: redirect back to consumables index ' => [
            'request' => (object) ['assigned_asset' => null],
            'id' => null,
            'checkout_to_type' => null,
            'redirect_option' => 'index',
            'table' => 'Consumables',
            'route' => route('consumables.index'),
        ],

        'Option item: redirect back to component ' => [
            'request' => (object) ['assigned_asset' => null],
            'id' => 999,
            'checkout_to_type' => null,
            'redirect_option' => 'item',
            'table' => 'Components',
            'route' => route('components.show', 999),
        ],

        'Option index: redirect back to component index ' => [
            'request' => (object) ['assigned_asset' => null],
            'id' => null,
            'checkout_to_type' => null,
            'redirect_option' => 'index',
            'table' => 'Components',
            'route' => route('components.index'),
        ],
    ];

    foreach ($test_data as $scenario => $data) {

        Session::put('redirect_option', $data['redirect_option']);
        Session::put('checkout_to_type', $data['checkout_to_type']);

        $redirect = Helper::getRedirectOption($data['request'], $data['id'], $data['table']);

        expect($redirect)->toBeInstanceOf(RedirectResponse::class);
        expect($redirect->getTargetUrl())->toEqual($data['route'], $scenario.'failed.');
    }
});

test('get redirect option preserves query filters when returning to index', function () {
    // #15214: a user editing an asset from `hardware?status_type=Deployed`
    // should land back on that filtered view, not the plain
    // hardware.index that drops the side-nav filter context.
    Session::put('redirect_option', 'index');
    Session::put('url.intended', route('hardware.index').'?status_type=Deployed');

    $redirect = Helper::getRedirectOption((object) [], null, 'Assets');

    expect($redirect)->toBeInstanceOf(RedirectResponse::class);
    expect($redirect->getTargetUrl())->toEqual(route('hardware.index').'?status_type=Deployed');
});

test('get redirect option preserves multiple query filters', function () {
    // Query string with more than one filter round-trips cleanly.
    Session::put('redirect_option', 'index');
    Session::put('url.intended', route('hardware.index').'?status_type=RTD&category_id=3');

    $redirect = Helper::getRedirectOption((object) [], null, 'Assets');

    expect($redirect->getTargetUrl())->toEqual(route('hardware.index').'?status_type=RTD&category_id=3');
});

test('get redirect option falls back to plain index when no referrer query', function () {
    // When there's no filter to preserve, behavior matches the
    // pre-#15214 code path.
    Session::put('redirect_option', 'index');
    Session::put('url.intended', route('hardware.index'));

    $redirect = Helper::getRedirectOption((object) [], null, 'Assets');

    expect($redirect->getTargetUrl())->toEqual(route('hardware.index'));
});

test('get redirect option ignores referrer pointing at a different path', function () {
    // If the referrer was the show page or the create form (not the
    // index they'd be redirected to), don't smuggle it into the
    // index redirect. Only same-path referrers are preserved.
    Session::put('redirect_option', 'index');
    Session::put('url.intended', route('hardware.show', 42));

    $redirect = Helper::getRedirectOption((object) [], null, 'Assets');

    expect($redirect->getTargetUrl())->toEqual(route('hardware.index'));
});

test('get redirect option ignores offsite referrer when returning to index', function () {
    // Off-site protection was already in place for the 'back'
    // option (via the parse_url host check). Verify it also applies
    // on the 'index' path so an attacker-controlled url.intended
    // (see SamlController RelayState) can't smuggle an external URL
    // into an index redirect.
    Session::put('redirect_option', 'index');
    Session::put('url.intended', 'https://evil.example.com/hardware?status_type=Deployed');

    $redirect = Helper::getRedirectOption((object) [], null, 'Assets');

    expect($redirect->getTargetUrl())->toEqual(route('hardware.index'));
});

test('get redirect option preserves filters for other entity types too', function () {
    // The #15214 fix lives in Helper::getRedirectOption so it covers
    // every entity that routes through the redirect helper, not just
    // Assets. Users/Licenses/etc. don't have side-nav filters today
    // but might grow them, and generic ?category_id=... links are
    // already common.
    Session::put('redirect_option', 'index');
    Session::put('url.intended', route('users.index').'?company_id=5');

    $redirect = Helper::getRedirectOption((object) [], null, 'Users');

    expect($redirect->getTargetUrl())->toEqual(route('users.index').'?company_id=5');
});

test('same origin url returns null for empty input', function () {
    expect(Helper::sameOriginUrl(null))->toBeNull();
    expect(Helper::sameOriginUrl(''))->toBeNull();
});

test('same origin url returns relative url unchanged', function () {
    expect(Helper::sameOriginUrl('/maintenances?completed=true'))->toBe('/maintenances?completed=true');
    expect(Helper::sameOriginUrl('home'))->toBe('home');
});

test('same origin url accepts url pointing at app host', function () {
    $url = config('app.url').'/hardware/42';
    expect(Helper::sameOriginUrl($url))->toBe($url);
});

test('same origin url rejects offsite host', function () {
    expect(Helper::sameOriginUrl('https://evil.example.com/steal-session'))->toBeNull();
});

test('same origin url rejects dangerous schemes', function () {
    expect(Helper::sameOriginUrl('javascript:alert(1)'))->toBeNull();
    expect(Helper::sameOriginUrl('data:text/html,<script>alert(1)</script>'))->toBeNull();
    expect(Helper::sameOriginUrl('file:///etc/passwd'))->toBeNull();
});

test('same origin url strips crlf to prevent header injection', function () {
    // A CR/LF in a Location: header would let an attacker split the
    // HTTP response and inject arbitrary headers/body. The helper
    // must strip them before returning.
    expect(Helper::sameOriginUrl("/foo\r\n"))->toBe('/foo');
    expect(Helper::sameOriginUrl("/foo\r\n/bar"))->toBe('/foo/bar');
});

test('same origin url rejects scheme relative offsite url', function () {
    // //evil.com/... is a scheme-relative URL that inherits the
    // current scheme and points at evil.com. Must be rejected.
    expect(Helper::sameOriginUrl('//evil.example.com/steal-session'))->toBeNull();
});

test('same origin url rejects scheme without authority', function (string $input) {
    expect(Helper::sameOriginUrl($input))->toBeNull();
})->with([
    'https scheme only' => ['https:evil.example.com'],
    'http scheme only' => ['http:evil.example.com'],
    'https with path suffix' => ['https:evil.example.com/path?q=1'],
    'https with port and path' => ['https:evil.example.com:8080/admin'],
    'http userinfo without authority' => ['http:@evil.example.com'],
    'https single slash prefix' => ['https:/evil.example.com'],
    'bare scheme with colon' => ['http:'],
    'ipv4 loopback via scheme-only' => ['http:127.0.0.1:9931/bg'],
]);

test('same origin url rejects backslash userinfo parser differential', function () {
    config(['app.url' => 'https://app.example.com']);

    expect(Helper::sameOriginUrl('https://evil.example.com\\@app.example.com/'))->toBeNull();
    expect(Helper::sameOriginUrl('https://evil.example.com\\\\@app.example.com/'))->toBeNull();
});

test('same origin url rejects userinfo in authority', function () {
    // Same-origin redirects never legitimately carry credentials. Any
    // input where parse_url extracted userinfo is rejected outright,
    // closing further parser-differential variants that hide the real
    // authority behind an `@`.
    config(['app.url' => 'https://app.example.com']);

    expect(Helper::sameOriginUrl('https://user@app.example.com/'))->toBeNull();
    expect(Helper::sameOriginUrl('https://user:pass@app.example.com/'))->toBeNull();
    expect(Helper::sameOriginUrl('https://user:pass@evil.example.com/'))->toBeNull();
});

test('same host as configured idp url returns null for empty input', function () {
    expect(Helper::sameHostAsConfiguredIdpUrl(null, 'https://keycloak.example.net/sls'))->toBeNull();
    expect(Helper::sameHostAsConfiguredIdpUrl('', 'https://keycloak.example.net/sls'))->toBeNull();
    expect(Helper::sameHostAsConfiguredIdpUrl('https://keycloak.example.net/sls', null))->toBeNull();
    expect(Helper::sameHostAsConfiguredIdpUrl('https://keycloak.example.net/sls', ''))->toBeNull();
});

test('same host as configured idp url accepts idp target off origin', function () {
    // Issue #20023 regression: when Keycloak sends an IdP-initiated
    // LogoutRequest, SamlController::sls must be able to carry the
    // SP-configured IdP SLO response URL back to LoginController
    // even though it is off-origin. This is the gate that lets that
    // happen.
    config(['app.url' => 'https://snipe-it.example.com']);
    $expected = 'https://keycloak.example.net/realms/snipe/protocol/saml';
    $target = $expected.'?SAMLResponse=abc&RelayState=https%3A%2F%2Fapp.example.com%2Fdashboard';

    expect(Helper::sameHostAsConfiguredIdpUrl($target, $expected))->toBe($target);
});

test('same host as configured idp url rejects host mismatch', function () {
    // A toolkit bug or crafted input that pointed the Location at a
    // third-party host (not the SP-configured IdP) must be dropped.
    expect(Helper::sameHostAsConfiguredIdpUrl(
        'https://attacker.example.net/phish',
        'https://keycloak.example.net/sls'
    ))->toBeNull();
});

test('same host as configured idp url rejects dangerous schemes', function () {
    $expected = 'https://keycloak.example.net/sls';
    expect(Helper::sameHostAsConfiguredIdpUrl('javascript:alert(1)', $expected))->toBeNull();
    expect(Helper::sameHostAsConfiguredIdpUrl('data:text/html,<script>alert(1)</script>', $expected))->toBeNull();
    expect(Helper::sameHostAsConfiguredIdpUrl('file:///etc/passwd', $expected))->toBeNull();
});

test('same host as configured idp url rejects userinfo authority', function () {
    // Credentials in the authority can hide the real host behind an
    // `@`, which is a parser-differential bypass of the host-match
    // check. Reject outright, matching sameOriginUrl's treatment.
    $expected = 'https://keycloak.example.net/sls';
    expect(Helper::sameHostAsConfiguredIdpUrl('https://user@attacker.example.net@keycloak.example.net/', $expected))->toBeNull();
    expect(Helper::sameHostAsConfiguredIdpUrl('https://user:pass@keycloak.example.net/sls', $expected))->toBeNull();
});

test('same host as configured idp url strips crlf', function () {
    $expected = 'https://keycloak.example.net/sls';
    $target = "https://keycloak.example.net/sls?SAMLResponse=abc\r\nSet-Cookie: attacker=1";

    $sanitized = Helper::sameHostAsConfiguredIdpUrl($target, $expected);

    expect($sanitized)->not->toBeNull();
    expect($sanitized)->not->toContain("\r");
    expect($sanitized)->not->toContain("\n");
});

test('same host as configured idp url host match is case insensitive', function () {
    expect(Helper::sameHostAsConfiguredIdpUrl('https://Keycloak.Example.Net/sls?SAMLResponse=abc', 'https://keycloak.example.net/sls'))->toBe('https://Keycloak.Example.Net/sls?SAMLResponse=abc');
});

test('safe intended returns stored url when it passes the origin guard', function () {
    config(['app.url' => 'https://app.example.com']);
    Session::put('url.intended', 'https://app.example.com/foo?bar=1');

    $response = Helper::safeIntended('/fallback');

    expect($response->getStatusCode())->toBe(302);
    expect($response->headers->get('Location'))->toBe('https://app.example.com/foo?bar=1');
});

test('safe intended falls back to default when stored url is offsite', function () {
    // A writer that skipped Helper::sameOriginUrl (or a future
    // parser-differential bypass at the write) leaves a poisoned
    // url.intended in session. The read-side guard must fall back to
    // the caller-supplied default rather than emit the poisoned URL.
    config(['app.url' => 'https://app.example.com']);
    Session::put('url.intended', 'https://evil.example.com/steal-session');

    $response = Helper::safeIntended('/fallback');

    expect($response->headers->get('Location'))->toEndWith('/fallback');
});

test('safe intended falls back to default when stored url uses backslash bypass', function () {
    // GHSA-579m-9gf4-28jp regression: even if a writer accepted the
    // backslash-userinfo payload against an older Helper::sameOriginUrl,
    // the emission-side guard must reject it.
    config(['app.url' => 'https://app.example.com']);
    Session::put('url.intended', 'https://evil.example.com\\@app.example.com/');

    $response = Helper::safeIntended('/fallback');

    expect($response->headers->get('Location'))->toEndWith('/fallback');
});

test('safe intended falls back to default when session key is absent', function () {
    Session::forget('url.intended');

    $response = Helper::safeIntended('/fallback');

    expect($response->headers->get('Location'))->toEndWith('/fallback');
});

test('safe intended pulls the session key', function () {
    // pull() semantics: after the redirect is built, url.intended must
    // be gone so subsequent requests don't re-consume the same target.
    config(['app.url' => 'https://app.example.com']);
    Session::put('url.intended', 'https://app.example.com/foo');

    Helper::safeIntended('/fallback');

    expect(Session::has('url.intended'))->toBeFalse();
});

/**
 * FD-56673 regression coverage: customFieldFormValue collapses the
 * gate + decrypt + default fallback that every branch of
 * custom_fields_form.blade.php used to hand-roll (and got wrong on
 * seven of them). These unit tests pin the four possible states of
 * the helper without needing to boot a full HTTP request.
 */
test('custom field form value masks encrypted field when gate denies', function () {
    \App\Models\CustomField::factory()->testEncrypted()->create();
    $field = \App\Models\CustomField::where('name', 'Test Encrypted')->first();

    // Set the column value via magic-setter rather than mass assignment
    // because CustomField columns are added at runtime and are not in
    // Asset's $fillable, so `new Asset([...])` would silently drop them.
    $asset = new \App\Models\Asset;
    $asset->{$field->db_column} = 'very-secret-value';

    $model = \App\Models\AssetModel::factory()->make();

    $this->actingAs(\App\Models\User::factory()->editAssets()->create());

    expect(Helper::customFieldFormValue($field, $asset))->toBe(strtoupper(trans('admin/custom_fields/general.encrypted')));
});

test('custom field form value returns decrypted value when gate allows', function () {
    \App\Models\CustomField::factory()->testEncrypted()->create();
    $field = \App\Models\CustomField::where('name', 'Test Encrypted')->first();

    $asset = new \App\Models\Asset;
    $asset->{$field->db_column} = 'very-secret-value';

    $model = \App\Models\AssetModel::factory()->make();

    $this->actingAs(\App\Models\User::factory()->superuser()->create());

    expect(Helper::customFieldFormValue($field, $asset))->toBe('very-secret-value');
});

test('custom field form value returns raw value for non encrypted field', function () {
    // Non-encrypted fields short-circuit before the gate check, so the caller
    // permission is irrelevant. Verified with an unauthenticated actor to make
    // the "gate does not gate this" behavior explicit.
    \App\Models\CustomField::factory()->ram()->create();
    $field = \App\Models\CustomField::where('name', 'RAM')->first();

    $asset = new \App\Models\Asset;
    $asset->{$field->db_column} = '16';

    $model = \App\Models\AssetModel::factory()->make();

    expect(Helper::customFieldFormValue($field, $asset))->toBe('16');
});

test('custom field form value returns default when item is null', function () {
    // Create-form path: no bound $item yet, so the helper returns the
    // model-scoped default value for the field.
    \App\Models\CustomField::factory()->ram()->create();
    $field = \App\Models\CustomField::where('name', 'RAM')->first();
    $model = \App\Models\AssetModel::factory()->hasMultipleCustomFields([$field])->create();
    $model->defaultValues()->attach($field, ['default_value' => '16']);
    $defaults = \App\Models\CustomFieldDefault::valuesFor($model);

    expect(Helper::customFieldFormValue($field, null, $defaults[$field->db_column] ?? null))->toBe('16');
});

test('custom field form value masks default when encrypted field has no item and gate denies', function () {
    // Create-form path AND encrypted field AND caller can't view keys.
    // The gate check runs first regardless of whether $item is present,
    // so the mask should win over the default-value fallback.
    \App\Models\CustomField::factory()->testEncrypted()->create();
    $field = \App\Models\CustomField::where('name', 'Test Encrypted')->first();
    $model = \App\Models\AssetModel::factory()->hasMultipleCustomFields([$field])->create();
    $model->defaultValues()->attach($field, ['default_value' => 'default secret']);
    $defaults = \App\Models\CustomFieldDefault::valuesFor($model);

    $this->actingAs(\App\Models\User::factory()->editAssets()->create());

    expect(Helper::customFieldFormValue($field, null, $defaults[$field->db_column] ?? null))->toBe(strtoupper(trans('admin/custom_fields/general.encrypted')));
});

/**
 * Regression coverage for historic CSV-imported values on DATE / DATETIME
 * custom fields. AssetImporter shoves raw CSV strings straight into
 * custom-field columns, so a column can legitimately hold `M/D/YYYY`
 * or similar. The view path already normalizes on read via
 * AssetsTransformer + getFormattedDateObject; this helper does the
 * matching normalization for the edit form so the datepicker widget
 * gets a value in its expected `Y-m-d` / `Y-m-d H:i:s` shape and
 * doesn't blank or mangle it on hydrate.
 */
test('custom field form value normalizes us formatted date to ymd', function () {
    \App\Models\CustomField::factory()->create([
        'name' => 'Warranty Start Date',
        'format' => 'DATE',
        'element' => 'date_picker',
    ]);
    $field = \App\Models\CustomField::where('name', 'Warranty Start Date')->first();
    $asset = new \App\Models\Asset;
    $asset->{$field->db_column} = '3/28/2025';
    $model = \App\Models\AssetModel::factory()->make();

    expect(Helper::customFieldFormValue($field, $asset))->toBe('2025-03-28');
});

test('custom field form value normalizes us formatted datetime to ymd his', function () {
    \App\Models\CustomField::factory()->create([
        'name' => 'Last Serviced',
        'format' => 'DATETIME',
        'element' => 'datetime_picker',
    ]);
    $field = \App\Models\CustomField::where('name', 'Last Serviced')->first();
    $asset = new \App\Models\Asset;
    $asset->{$field->db_column} = '3/28/2025 09:15:00';
    $model = \App\Models\AssetModel::factory()->make();

    expect(Helper::customFieldFormValue($field, $asset))->toBe('2025-03-28 09:15:00');
});

test('custom field form value leaves already normalized date untouched', function () {
    \App\Models\CustomField::factory()->create([
        'name' => 'Audited',
        'format' => 'DATE',
        'element' => 'date_picker',
    ]);
    $field = \App\Models\CustomField::where('name', 'Audited')->first();
    $asset = new \App\Models\Asset;
    $asset->{$field->db_column} = '2026-08-20';
    $model = \App\Models\AssetModel::factory()->make();

    expect(Helper::customFieldFormValue($field, $asset))->toBe('2026-08-20');
});

test('custom field form value leaves unparseable date value untouched', function () {
    // Free-text values that were stored in a DATE-format column
    // (`2028 1st Qtr` and similar) can't be Carbon-parsed. The
    // helper falls through with the raw string so the user sees
    // and can correct it, instead of masking it with a fake
    // "normalized" date.
    \App\Models\CustomField::factory()->create([
        'name' => 'End of Lease Date',
        'format' => 'DATE',
        'element' => 'date_picker',
    ]);
    $field = \App\Models\CustomField::where('name', 'End of Lease Date')->first();
    $asset = new \App\Models\Asset;
    $asset->{$field->db_column} = '2028 1st Qtr';
    $model = \App\Models\AssetModel::factory()->make();

    expect(Helper::customFieldFormValue($field, $asset))->toBe('2028 1st Qtr');
});

// =====================================================================
// safeUrl: GHSA-65hf-5j7r-2xvv sink helper for user-supplied URLs
// rendered as hrefs. Deny-list of code-executing schemes.
// =====================================================================

test('safe url passes through http and https', function () {
    expect(Helper::safeUrl('http://example.com/x'))->toBe('http://example.com/x');
    expect(Helper::safeUrl('https://example.com/x'))->toBe('https://example.com/x');
});

test('safe url passes through custom app schemes', function () {
    // file://, vnc://, ssh://, rdp://, smb://, obsidian://, etc.
    // delegate to an external handler and do not execute code
    // in the page origin, so they stay allowed.
    expect(Helper::safeUrl('file:///etc/hosts'))->toBe('file:///etc/hosts');
    expect(Helper::safeUrl('vnc://corp.example.com'))->toBe('vnc://corp.example.com');
    expect(Helper::safeUrl('obsidian://open?vault=x'))->toBe('obsidian://open?vault=x');
});

test('safe url passes through relative urls', function () {
    expect(Helper::safeUrl('/hardware/5'))->toBe('/hardware/5');
    expect(Helper::safeUrl('hardware/5'))->toBe('hardware/5');
    expect(Helper::safeUrl('#fragment'))->toBe('#fragment');
});

test('safe url returns empty for null or empty input', function () {
    expect(Helper::safeUrl(null))->toBe('');
    expect(Helper::safeUrl(''))->toBe('');
});

test('safe url rejects javascript scheme', function () {
    expect(Helper::safeUrl('javascript:alert(document.domain)'))->toBe('');
});

test('safe url rejects javascript scheme case insensitive', function () {
    expect(Helper::safeUrl('JavaScript:alert(1)'))->toBe('');
    expect(Helper::safeUrl('JAVASCRIPT:alert(1)'))->toBe('');
});

test('safe url rejects other executable schemes', function () {
    expect(Helper::safeUrl('vbscript:MsgBox(1)'))->toBe('');
    expect(Helper::safeUrl('livescript:foo'))->toBe('');
    expect(Helper::safeUrl('mocha:foo'))->toBe('');
    expect(Helper::safeUrl('data:text/html,<script>alert(1)</script>'))->toBe('');
});

test('safe url strips control characters in scheme before check', function () {
    // Browsers normalize these out before parsing the scheme,
    // so the helper must too or a payload like java\tscript:...
    // would sail past the prefix check.
    expect(Helper::safeUrl("java\tscript:alert(1)"))->toBe('');
    expect(Helper::safeUrl("java\nscript:alert(1)"))->toBe('');
    expect(Helper::safeUrl("java\rscript:alert(1)"))->toBe('');
    expect(Helper::safeUrl("javascript\0:alert(1)"))->toBe('');
});

test('safe url strips leading whitespace before scheme check', function () {
    expect(Helper::safeUrl(' javascript:alert(1)'))->toBe('');
    expect(Helper::safeUrl("\t javascript:alert(1)"))->toBe('');
    expect(Helper::safeUrl("\n\tjavascript:alert(1)"))->toBe('');
});

// =====================================================================
// safeColor: GHSA-8rcp-h6xj-5v7h sink helper for user-supplied
// colors rendered inside an inline style attribute. Strict hex-only
// allow-list so a CSS declaration cannot inject.
// =====================================================================

test('safe color accepts valid hex shapes', function () {
    expect(Helper::safeColor('#abc'))->toBe('#abc');
    expect(Helper::safeColor('#abcd'))->toBe('#abcd');
    expect(Helper::safeColor('#aabbcc'))->toBe('#aabbcc');
    expect(Helper::safeColor('#aabbccdd'))->toBe('#aabbccdd');
    expect(Helper::safeColor('#FFFFFF'))->toBe('#FFFFFF');
});

test('safe color rejects css declarations', function () {
    // Core advisory payload: semicolon escape into additional
    // CSS declarations.
    expect(Helper::safeColor('red; position:fixed; top:0; left:0;'))->toBe('');
    expect(Helper::safeColor('#aaa; display:none'))->toBe('');
});

test('safe color rejects color keywords', function () {
    // Keywords are technically valid CSS, but the color-picker
    // inputs emit hex only. Stricter is safer.
    expect(Helper::safeColor('red'))->toBe('');
    expect(Helper::safeColor('transparent'))->toBe('');
    expect(Helper::safeColor('currentColor'))->toBe('');
});

test('safe color rejects rgb hsl functions', function () {
    expect(Helper::safeColor('rgb(255, 0, 0)'))->toBe('');
    expect(Helper::safeColor('hsl(120, 100%, 50%)'))->toBe('');
});

test('safe color rejects malformed hex', function () {
    expect(Helper::safeColor('#'))->toBe('');
    expect(Helper::safeColor('#x'))->toBe('');
    expect(Helper::safeColor('#aabbccdde'))->toBe('');
    expect(Helper::safeColor('aabbcc'))->toBe('');
    expect(Helper::safeColor('#aa bb'))->toBe('');
});

test('safe color returns empty for null or empty input', function () {
    expect(Helper::safeColor(null))->toBe('');
    expect(Helper::safeColor(''))->toBe('');
});

test('paginate builder or all uses default per page without all flag', function () {
    // Baseline: a plain selectlist call (no ?all=1) must behave as
    // if the controller had called ->paginate(50) directly, so the
    // helper is a safe drop-in for every endpoint it's wired into.
    Location::factory()->count(5)->create();

    $paginator = Helper::paginateBuilderOrAll(Location::query());

    expect($paginator->perPage())->toBe(50);
    expect($paginator->total())->toBe(5);
});

test('paginate builder or all expands to cap when all flag set', function () {
    // With ?all=1 the helper must return every row in one page so
    // the select2-checkboxes Select All button doesn't need to walk
    // paginated pages (which is the whole gap #20106 reported).
    Location::factory()->count(75)->create();

    $this->app['request']->merge(['all' => 1]);

    $paginator = Helper::paginateBuilderOrAll(Location::query());

    expect($paginator->total())->toBe(75);
    expect($paginator->items())->toHaveCount(75, 'All 75 rows must land on page 1 under ?all=1.');
});

test('paginate builder or all honors client cap as lowering only ceiling', function () {
    // A client ?cap=N is a suggestion that can only LOWER the
    // effective cap, never raise it above the server knob. This
    // test pins the lowering-only direction.
    Location::factory()->count(30)->create();

    $this->app['request']->merge(['all' => 1, 'cap' => 10]);

    $paginator = Helper::paginateBuilderOrAll(Location::query());

    expect($paginator->items())->toHaveCount(10, 'Client ?cap=10 must lower the returned set to 10 rows.');
});

test('paginate builder or all rejects cap higher than server ceiling', function () {
    // Malicious ?cap=99999999 must not blow past the server-side
    // MAX_UNPAGINATED config, so cap the cap at the server value.
    config(['app.max_unpaginated_records' => 25]);
    Location::factory()->count(40)->create();

    $this->app['request']->merge(['all' => 1, 'cap' => 99999999]);

    $paginator = Helper::paginateBuilderOrAll(Location::query());

    expect($paginator->items())->toHaveCount(25, 'Client cap must be clamped to the server-side ceiling.');
});
