<?php

namespace App\Models;

use App\Enums\FileStorage;
use App\Models\Builders\ManufacturerQueryBuilder;
use App\Models\Contracts\Importable;
use App\Models\Traits\Searchable;
use App\Models\Traits\ValidatesImageColumn;
use App\Presenters\ManufacturerPresenter;
use App\Presenters\Presentable;
use App\Services\ImageUploadService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Watson\Validating\ValidatingTrait;

/**
 * @mixin IdeHelperManufacturer
 */
class Manufacturer extends SnipeModel implements Importable
{
    use HasFactory;
    use ValidatesImageColumn;

    protected $presenter = ManufacturerPresenter::class;

    use Presentable;
    use SoftDeletes;

    protected $table = 'manufacturers';

    // Declare the rules for the form validation
    protected $rules = [
        'name' => 'required|max:255|unique:manufacturers,name,NULL,id,deleted_at,NULL',
        'url' => 'nullable|starts_with:http://,https://,afp://,facetime://,file://,irc://',
        'support_email' => 'email|nullable',
        'support_url' => 'nullable|starts_with:http://,https://,afp://,facetime://,file://,irc://',
        'warranty_lookup_url' => 'nullable|starts_with:http://,https://,afp://,facetime://,file://,irc://',
        'tag_color' => 'nullable|css_color',
    ];

    protected $hidden = ['user_id'];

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
    // `image` is fillable with ValidatesImageColumn enforcement
    protected $fillable = [
        'name',
        'image',
        'support_email',
        'support_phone',
        'support_url',
        'url',
        'warranty_lookup_url',
        'tag_color',
        'notes',
    ];

    use Searchable;

    /**
     * The attributes that should be included when searching the model.
     *
     * @var array
     */
    protected $searchableAttributes = [
        'name',
        'url',
        'support_url',
        'support_email',
        'support_phone',
        'warranty_lookup_url',
        'created_at',
        'notes',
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
     * Advanced-search filterable fields.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function filterableFields(): array
    {
        return [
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

    /**
     * On hard-delete, wipe the image file. Soft-delete leaves it alone so a
     * subsequent restore comes back with its image intact.
     */
    protected static function booted(): void
    {
        static::forceDeleted(function (self $manufacturer) {
            if ($manufacturer->image) {
                try {
                    Storage::disk('public')->delete(FileStorage::Manufacturers->publicPath().ImageUploadService::safeFilename($manufacturer->image));
                } catch (\Exception $e) {
                    Log::info($e->getMessage());
                }
            }
        });
    }

    /**
     * True iff the acting user's tenant scope sees at least one row
     * still referencing this manufacturer. Used by the datatable
     * transformer and the detail-page delete button to decide which
     * "cannot be deleted" tooltip to show: when the viewer can see a
     * blocking reference themselves, the generic tooltip is enough.
     * When the viewer sees zero references but the cross-tenant
     * isDeletable check still rejected the delete (under FMCS as a
     * non-superuser), show the shared-lookup tooltip that explains
     * other companies may still hold references.
     */
    public function hasVisibleReferences(): bool
    {
        return (($this->assets_count ?? $this->assets()->count()) > 0)
            || (($this->licenses_count ?? $this->licenses()->count()) > 0)
            || (($this->consumables_count ?? $this->consumables()->count()) > 0)
            || (($this->accessories_count ?? $this->accessories()->count()) > 0)
            || (($this->components_count ?? $this->components()->count()) > 0);
    }

    public function isDeletable()
    {
        // Manufacturers are global lookup records, so the reference
        // check must span every tenant, not only the acting user's.
        // The visible ..._count columns come from the index
        // controllers' withCount and stay tenant-scoped on purpose
        // (truthful about what the acting user actually has). The
        // delete-button state keys on a separate set of
        // scope-stripped has_any_* flags that the index controller
        // preloads via withExists. On detail pages where the preload
        // is not present, fall back to one exists() per relation,
        // each with the scope stripped to match the destroy Action.
        if (! Gate::allows('delete', $this) || $this->deleted_at != '') {
            return false;
        }

        if (isset(
            $this->attributes['has_any_assets'],
            $this->attributes['has_any_licenses'],
            $this->attributes['has_any_consumables'],
            $this->attributes['has_any_accessories'],
            $this->attributes['has_any_components'],
        )) {
            return ! $this->getAttribute('has_any_assets')
                && ! $this->getAttribute('has_any_licenses')
                && ! $this->getAttribute('has_any_consumables')
                && ! $this->getAttribute('has_any_accessories')
                && ! $this->getAttribute('has_any_components');
        }

        return ! $this->assets()->withoutGlobalScope(CompanyableScope::class)->exists()
            && ! $this->models()->exists()
            && ! $this->licenses()->withoutGlobalScope(CompanyableScope::class)->exists()
            && ! $this->consumables()->withoutGlobalScope(CompanyableScope::class)->exists()
            && ! $this->accessories()->withoutGlobalScope(CompanyableScope::class)->exists()
            && ! $this->components()->withoutGlobalScope(CompanyableScope::class)->exists();
    }

    /**
     * Whether the sidebar info-panel disclosure for this manufacturer
     * has anything to reveal. Gates the "+" button so rows with only a
     * name don't offer an empty expander.
     */
    public function hasInfoPanelDetails(): bool
    {
        return (bool) ($this->support_phone
            || $this->support_email
            || $this->warranty_lookup_url
            || $this->url
            || $this->support_url
            || trim($this->present()->displayAddress()));
    }

    public function assets()
    {
        return $this->hasManyThrough(Asset::class, AssetModel::class, 'manufacturer_id', 'model_id');
    }

    public function models()
    {
        return $this->hasMany(AssetModel::class, 'manufacturer_id');
    }

    public function licenses()
    {
        return $this->hasMany(License::class, 'manufacturer_id');
    }

    public function accessories()
    {
        return $this->hasMany(Accessory::class, 'manufacturer_id');
    }

    public function consumables()
    {
        return $this->hasMany(Consumable::class, 'manufacturer_id');
    }

    public function components()
    {
        return $this->hasMany(Component::class, 'manufacturer_id');
    }

    public function newEloquentBuilder($query): ManufacturerQueryBuilder
    {
        return new ManufacturerQueryBuilder($query);
    }
}
