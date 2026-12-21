<?php

namespace Tests\Feature\CustomFields;

use App\Models\Asset;
use App\Models\AssetModel;
use App\Models\CustomField;
use App\Models\CustomFieldset;
use App\Models\User;

/**
 * GHSA-9gxq-68vp-9xfg: `resources/views/blade/info-element/customfield.blade.php`
 * line 33-39 (the encrypted URL branch of the asset-view custom-field
 * renderer) interpolated the decrypted value directly into
 * `<a href="...">` with no scheme filter. The non-encrypted branch at
 * line 67 ran the value through `Helper::safeUrl`, so the encrypted
 * branch was the only remaining `javascript:`-in-href sink. A field
 * whose format was changed from ANY -> URL kept its previously-stored
 * `javascript:...` value untouched, because `CustomField::updating`
 * only hard-blocks DATE/DATETIME format swaps, so a user with
 * `customfields.edit` could plant a payload under ANY and flip the
 * format to URL. When a viewer with
 * `assets.view.encrypted_custom_fields` clicked the lock icon to
 * reveal and then clicked the rendered link, the `javascript:`
 * payload ran in their session.
 *
 * Fix mirrors the non-encrypted branch's pattern: filter through
 * `Helper::safeUrl` and render text-only when the filter returns
 * empty. These tests pin the blade-level rendering decision for
 * every dangerous scheme on the SafeUrl deny list.
 */
beforeEach(function () {
    $this->encryptedUrlField = CustomField::factory()->create([
        'name' => 'Encrypted URL',
        'format' => 'URL',
        'element' => 'text',
        'field_encrypted' => 1,
    ]);

    $fieldset = CustomFieldset::factory()->create(['name' => 'ghsa-9gxq-fieldset']);
    $fieldset->fields()->attach($this->encryptedUrlField->id, [
        'required' => 0,
        'order' => 1,
    ]);

    $model = AssetModel::factory()->create(['fieldset_id' => $fieldset->id]);
    $this->asset = Asset::factory()->create(['model_id' => $model->id]);
});

function renderCustomFieldInfoBlade(Asset $asset, CustomField $field): string
{
    return view('blade.info-element.customfield', [
        'item' => $asset->fresh(),
        'field' => $field->fresh(),
    ])->render();
}

test('javascript scheme in encrypted URL field is stripped from href', function () {
    $this->asset->setAttribute($this->encryptedUrlField->db_column, 'javascript:alert(document.domain)');
    $this->asset->save();

    $this->actingAs(User::factory()->viewAssets()->viewAssetsEncryptedCustomFields()->create());

    $html = renderCustomFieldInfoBlade($this->asset, $this->encryptedUrlField);

    expect($html)->not->toContain('href="javascript:');
    expect($html)->not->toContain("href='javascript:");
});

test('data scheme in encrypted URL field is stripped from href', function () {
    $this->asset->setAttribute(
        $this->encryptedUrlField->db_column,
        'data:text/html,<script>alert(1)</script>'
    );
    $this->asset->save();

    $this->actingAs(User::factory()->viewAssets()->viewAssetsEncryptedCustomFields()->create());

    $html = renderCustomFieldInfoBlade($this->asset, $this->encryptedUrlField);

    expect($html)->not->toContain('href="data:');
});

test('vbscript scheme in encrypted URL field is stripped from href', function () {
    $this->asset->setAttribute($this->encryptedUrlField->db_column, 'vbscript:MsgBox(1)');
    $this->asset->save();

    $this->actingAs(User::factory()->viewAssets()->viewAssetsEncryptedCustomFields()->create());

    $html = renderCustomFieldInfoBlade($this->asset, $this->encryptedUrlField);

    expect($html)->not->toContain('href="vbscript:');
});

test('tab-obfuscated javascript scheme in encrypted URL field is stripped from href', function () {
    // Browsers strip tabs inside the scheme portion before parsing, so
    // `java\tscript:` is still executable. Helper::safeUrl normalizes
    // those bytes before the deny-list compare.
    $this->asset->setAttribute(
        $this->encryptedUrlField->db_column,
        "java\tscript:alert(1)"
    );
    $this->asset->save();

    $this->actingAs(User::factory()->viewAssets()->viewAssetsEncryptedCustomFields()->create());

    $html = renderCustomFieldInfoBlade($this->asset, $this->encryptedUrlField);

    expect($html)->not->toContain("href=\"java\tscript:");
    expect($html)->not->toContain('href="javascript:');
});

test('legitimate https URL in encrypted field renders as a clickable link', function () {
    // Regression: the filter must not break legitimate URLs.
    $this->asset->setAttribute(
        $this->encryptedUrlField->db_column,
        'https://docs.example.test/credential-rotation'
    );
    $this->asset->save();

    $this->actingAs(User::factory()->viewAssets()->viewAssetsEncryptedCustomFields()->create());

    $html = renderCustomFieldInfoBlade($this->asset, $this->encryptedUrlField);

    expect($html)->toContain('href="https://docs.example.test/credential-rotation"');
});

test('relative path in encrypted URL field still renders (no scheme to filter)', function () {
    // Helper::safeUrl returns the input unchanged when no scheme is
    // present, matching the non-encrypted branch's behaviour.
    $this->asset->setAttribute($this->encryptedUrlField->db_column, '/internal/wiki/credentials');
    $this->asset->save();

    $this->actingAs(User::factory()->viewAssets()->viewAssetsEncryptedCustomFields()->create());

    $html = renderCustomFieldInfoBlade($this->asset, $this->encryptedUrlField);

    expect($html)->toContain('href="/internal/wiki/credentials"');
});
