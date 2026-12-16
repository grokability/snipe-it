<?php

namespace App\Models;

use App\Models\Builders\DepreciationQueryBuilder;
use App\Models\Traits\Searchable;
use App\Presenters\DepreciationPresenter;
use App\Presenters\Presentable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Gate;
use Watson\Validating\ValidatingTrait;

/**
 * @mixin IdeHelperDepreciation
 */
class Depreciation extends SnipeModel
{
    use HasFactory;

    protected $presenter = DepreciationPresenter::class;

    use Presentable;

    // Declare the rules for the form validation
    protected $rules = [
        'name' => 'required|max:255|unique:depreciations,name',
        'months' => 'required|max:3600|integer',
    ];

    /**
     * Whether the model should inject it's identifier to the unique
     * validation rules before attempting validation. If this property
     * is not set in the model it will default to true.
     *
     * @var bool
     */
    protected $injectUniqueIdentifier = true;

    use ValidatingTrait;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'months',
    ];

    use Searchable;

    /**
     * The attributes that should be included when searching the model.
     *
     * @var array
     */
    protected $searchableAttributes = [
        'name',
        'months',
    ];

    /**
     * The relations and their attributes that should be included when searching the model.
     *
     * @var array
     */
    protected $searchableRelations = [
        'adminuser' => ['first_name', 'last_name', 'display_name'],
    ];

    /**
     * Advanced-search filterable fields. depreciation_type (amount or
     * percent) is only populated for diminishing-balance depreciations,
     * so rows left on straight-line will not match either option.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function filterableFields(): array
    {
        return [
            [
                'field' => 'depreciation_type',
                'type' => 'enum',
                'options' => [
                    ['value' => 'amount', 'label' => trans('general.depreciation_options.amount')],
                    ['value' => 'percent', 'label' => trans('general.depreciation_options.percent')],
                ],
                'label' => trans('general.depreciation_type'),
            ],
            [
                'field' => 'months',
                'type' => 'numeric',
                'label' => trans('admin/depreciations/general.number_of_months'),
            ],
            [
                'field' => 'created_by',
                'type' => 'fk',
                'column' => 'created_by',
                'endpoint' => 'users',
                'label' => trans('general.created_by'),
            ],
            [
                'field' => 'created_at',
                'type' => 'date-range',
                'label' => trans('general.created_at'),
            ],
            [
                'field' => 'updated_at',
                'type' => 'date-range',
                'label' => trans('general.updated_at'),
            ],
        ];
    }

    public function hasVisibleReferences(): bool
    {
        return (($this->assets_count ?? $this->assets()->count()) > 0)
            || (($this->licenses_count ?? $this->licenses()->count()) > 0)
            || (($this->models_count ?? $this->models()->count()) > 0);
    }

    public function isDeletable()
    {
        if (!Gate::allows('delete', $this) || $this->deleted_at != '') {
            return false;
        }

        if (isset(
            $this->attributes['has_any_assets'],
            $this->attributes['has_any_licenses'],
            $this->attributes['has_any_models'],
        )) {
            return !$this->getAttribute('has_any_assets')
                && !$this->getAttribute('has_any_licenses')
                && !$this->getAttribute('has_any_models');
        }

        return !$this->assets()->withoutGlobalScope(CompanyableScope::class)->exists()
            && !$this->licenses()->withoutGlobalScope(CompanyableScope::class)->exists()
            && !$this->models()->exists();
    }

    /**
     * Establishes the depreciation -> models relationship
     *
     * @author A. Gianotto <snipe@snipe.net>
     *
     * @since  [v5.0]
     *
     * @return Relation
     */
    public function models()
    {
        return $this->hasMany(AssetModel::class, 'depreciation_id');
    }

    /**
     * Establishes the depreciation -> licenses relationship
     *
     * @author A. Gianotto <snipe@snipe.net>
     *
     * @since  [v5.0]
     *
     * @return Relation
     */
    public function licenses()
    {
        return $this->hasMany(License::class, 'depreciation_id');
    }

    /**
     * Establishes the depreciation -> assets relationship
     *
     * @author A. Gianotto <snipe@snipe.net>
     *
     * @since  [v5.0]
     *
     * @return Relation
     */
    public function assets()
    {
        return $this->hasManyThrough(Asset::class, AssetModel::class, 'depreciation_id', 'model_id');
    }

    /**
     * Get the user that created the depreciation
     *
     * @author A. Gianotto <snipe@snipe.net>
     *
     * @since  [v7.0.13]
     *
     * @return Relation
     */
    public function adminuser()
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function newEloquentBuilder($query): DepreciationQueryBuilder
    {
        return new DepreciationQueryBuilder($query);
    }
}
