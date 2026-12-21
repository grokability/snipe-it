<?php

namespace App\Services\Placeholders;

use App\Models\CustomField;

/**
 * The dot-paths a label template may print on an Asset. This list
 * MUST stay in sync with the dropdown in
 * `resources/views/partials/label2-field-definitions.blade.php`,
 * which is the Settings UI's enumeration of valid data sources.
 * Non-encrypted custom-field columns are also allowed because the
 * Settings UI renders them under an "Custom Fields" optgroup.
 *
 * Encrypted custom fields and every other attribute or relation on
 * Asset (and its reachable graph) are refused. A label print is a
 * PDF response returned to any authenticated caller, so expanding
 * this list is a security-review-required change.
 */
class LabelPlaceholderAllowlist implements PlaceholderAllowlist
{
    /**
     * @var list<string>
     */
    private const ALLOWED_PATHS = [
        // Asset
        'asset_tag',
        'name',
        'serial',
        'asset_eol_date',
        'warranty_months',
        'warranty_expires',
        'order_number',
        'purchase_date',
        'assignedTo',
        'displayName',
        'last_audit_date',
        'next_audit_date',

        // Asset Model
        'model.name',
        'model.model_number',

        // Manufacturer
        'model.manufacturer.name',
        'model.manufacturer.support_email',
        'model.manufacturer.support_phone',
        'model.manufacturer.support_url',

        // Category
        'model.category.name',

        // Status
        'status.name',

        // Supplier
        'supplier.name',

        // Default Location
        'defaultLoc.name',
        'defaultLoc.phone',

        // Location
        'location.name',
        'location.phone',

        // Company
        'company.email',
        'company.name',
        'company.phone',
    ];

    /**
     * Resolved once per request so a label with many fields does not
     * run a SELECT per `getValue()` call.
     *
     * @var list<string>|null
     */
    private static ?array $cachedCustomFieldColumns = null;

    public function isAllowed(string $path): bool
    {
        if (in_array($path, self::ALLOWED_PATHS, true)) {
            return true;
        }

        return in_array($path, $this->customFieldColumns(), true);
    }

    /**
     * @return list<string>
     */
    private function customFieldColumns(): array
    {
        if (self::$cachedCustomFieldColumns === null) {
            self::$cachedCustomFieldColumns = CustomField::query()
                ->where('field_encrypted', '=', 0)
                ->pluck('db_column')
                ->filter()
                ->values()
                ->all();
        }

        return self::$cachedCustomFieldColumns;
    }

    /**
     * Test hook for suites that create custom fields mid-run and
     * need the cached list rebuilt against the new state.
     */
    public static function flushCache(): void
    {
        self::$cachedCustomFieldColumns = null;
    }
}
