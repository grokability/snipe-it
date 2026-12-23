<?php

namespace App\Models;

use App\Services\CustomFieldsetCache;
use Illuminate\Database\Eloquent\Relations\Pivot;


/**
 * @mixin IdeHelperCustomFieldCustomFieldset
 */
class CustomFieldCustomFieldset extends Pivot
{
    protected $table = 'custom_field_custom_fieldset';
    public $timestamps = false;

    protected static function booted(): void
    {
        static::saved(function (): void {
            app(CustomFieldsetCache::class)->clear();
        });

        static::deleted(function (): void {
            app(CustomFieldsetCache::class)->clear();
        });
    }
}