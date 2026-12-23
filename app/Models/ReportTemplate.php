<?php

namespace App\Models;

use App\Http\Traits\UniqueUndeletedTrait;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use UnhandledMatchError;
use Watson\Validating\ValidatingTrait;

/**
 * @mixin IdeHelperReportTemplate
 */
class ReportTemplate extends Model
{
    use HasFactory;
    use SoftDeletes;
    use UniqueUndeletedTrait;
    use ValidatingTrait;

    protected $table = 'report_templates';

    protected $casts = [
        'options' => 'array',
        'is_shared' => 'boolean',
    ];

    protected $fillable = [
        'created_by',
        'type',
        'name',
        'options',
        'is_shared',
    ];

    protected $rules = [
        'type' => [
            'required',
            'in:asset,component,consumable',
        ],
        'name' => [
            'required',
            'string',
            'unique_undeleted:report_templates,name',
        ],
        'options' => [
            'required',
            'array',
        ],
        'is_shared' => [
            'boolean',
        ],
    ];

    protected static function booted()
    {
        // Scope to templates the current user owns OR that are marked
        // shared.
        static::addGlobalScope(
            'current_user', function (Builder $builder): void {
                if (auth()->check()) {
                    $builder->where(function (Builder $inner): void {
                        $inner->where('created_by', auth()->id())
                            ->orWhere('is_shared', 1);
                    });
                }
            }
        );
    }

    /**
     * Establishes the report template -> creator relationship.
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Get the value of a checkbox field for the given field name.
     *
     * @param  string  $fallbackValue  The value to return if the report template is not saved yet.
     */
    public function checkmarkValue(string $fieldName, string $fallbackValue = '1'): string
    {
        // Assuming we're using the null object pattern, and an empty model
        // was passed to the view when showing the default report page,
        // return the fallback value so that checkboxes are checked by default.
        if (is_null($this->id)) {
            return $fallbackValue;
        }

        // If the model does exist then return the value of the field
        // or return 0 so the checkbox is unchecked.
        // Falling back to 0 here is because checkboxes are not sent
        // in the request when unchecked so they are not
        // actually saved in the model's options.
        return $this->options[$fieldName] ?? '0';
    }

    /**
     * Get the value of a radio field for the given field name.
     *
     * @param  string  $value  The value to check against.
     * @param  bool  $isDefault  Whether the radio input being checked is the default.
     */
    public function radioValue(string $fieldName, string $value, bool $isDefault = false): bool
    {
        $fieldExists = array_has($this->options, $fieldName);

        // If the field doesn't exist but the radio input
        // being checked is the default then return true.
        if (! $fieldExists && $isDefault) {
            return true;
        }

        // If the field exists and matches what we're checking then return true.
        if ($fieldExists && $this->options[$fieldName] === $value) {
            return true;
        }

        // Otherwise return false.
        return false;
    }

    /**
     * Get the value of a select field for the given field name.
     *
     * @param  string|null  $model  The Eloquent model to check against.
     * @return mixed|null
     */
    public function selectValue(string $fieldName, ?string $model = null)
    {
        // If the field does not exist then return null.
        if (! isset($this->options[$fieldName])) {
            return null;
        }

        $value = $this->options[$fieldName];

        // If the value was stored as an array, most likely
        // due to a previously being a multi-select,
        // then return the first value.
        if (is_array($value)) {
            $value = $value[0];
        }

        // If a model is provided then we should ensure we only return
        // the value if the model still exists.
        // Note: It is possible $value is an id that no longer exists and this will return null.
        if ($model) {
            $foundModel = $model::find($value);

            return $foundModel ? $foundModel->id : null;
        }

        return $value;
    }

    /**
     * Get the values of a multi-select field for the given field name.
     *
     * @param  string|null  $model  The Eloquent model to check against.
     */
    public function selectValues(string $fieldName, ?string $model = null): iterable
    {
        // If the field does not exist then return an empty array.
        if (! isset($this->options[$fieldName])) {
            return [];
        }

        // If a model is provided then we should ensure we only return
        // the ids of models that exist and are not deleted.
        if ($model) {
            return $model::findMany($this->options[$fieldName])->pluck('id');
        }

        // Wrap the value in an array if needed. This is to ensure
        // values previously stored as a single value,
        // most likely from a single select, are returned as an array.
        if (! is_array($this->options[$fieldName])) {
            return [$this->options[$fieldName]];
        }

        return $this->options[$fieldName];
    }

    /**
     * Get the value of a text field for the given field name.
     */
    public function textValue(string $fieldName, ?string $fallbackValue = ''): string
    {
        // Assuming we're using the null object pattern,
        // return the default value if the object is not saved yet.
        if (is_null($this->id)) {
            return (string) $fallbackValue;
        }

        // Return the field's value if it exists
        // and return the default value if not.
        return $this->options[$fieldName] ?? '';
    }

    public function getDisplayNameAttribute()
    {
        return $this->name;
    }

    /**
     * @throws UnhandledMatchError
     */
    public function getViewPath(): string
    {
        return match ($this->type) {
            'asset' => 'reports.custom.asset',
            'component' => 'reports.custom.component',
            'consumable' => 'reports.custom.consumable',
        };
    }
}
