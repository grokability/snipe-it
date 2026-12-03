<?php

namespace App\Models;

use App\Enums\FileStorage;
use App\Events\CheckoutableCheckedIn;
use App\Events\CheckoutableCheckedOut;
use App\Exceptions\CheckoutNotAllowed;
use App\Helpers\Helper;
use App\Http\Traits\UniqueUndeletedTrait;
use App\Models\Builders\AssetQueryBuilder;
use App\Models\Contracts\Checkoutable;
use App\Models\Contracts\HasCustomFields;
use App\Models\Contracts\Importable;
use App\Models\Traits\Acceptable;
use App\Models\Traits\CompanyableTrait;
use App\Models\Traits\HasAndValidatesCustomFields;
use App\Models\Traits\HasCalendarEvents;
use App\Models\Traits\HasImageUpload;
use App\Models\Traits\HasOrders;
use App\Models\Traits\HasUploads;
use App\Models\Traits\Loggable;
use App\Models\Traits\NormalizesPolymorphicAssignee;
use App\Models\Traits\Requestable;
use App\Models\Traits\Searchable;
use App\Presenters\Presentable;
use App\Presenters\AssetPresenter;
use App\Services\FilterService\FilterService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use UnexpectedValueException;

/**
 * Model for Assets.
 *
 * @version v1.0
 *
 * @property ?int $location_id
 * @property \Carbon\Carbon|string|null $next_audit_date
 * @property \Carbon\Carbon|string|null $last_audit_date
 * @property \Carbon\Carbon|string|null $asset_eol_date
 * @property ?int $company_id
 * @property \Carbon\Carbon|string|null $last_checkin
 * @property bool $requestable
 * @property Asset|Location|User|null $assigned Current checkout target. morphTo relation named `assigned` (declared on method `assignedTo()`). Eloquent resolves the dynamic property by the morphTo name arg, not the method name, so this `@property` is distinct from `@property ... $assignedTo` written by ide-helper.
 * @property Asset|Location|User|null $assignedTo Current checkout target. morphTo relation named `assigned` (declared on method `assignedTo()`). Eloquent resolves the dynamic property by the morphTo name arg, not the method name, so this `@property` is distinct from `@property ... $assigned` written by ide-helper.
 *
 * @mixin IdeHelperAsset
 */
class Asset extends Depreciable implements Checkoutable, HasCustomFields, Importable
{
    protected ?FilterService $filterService = null;

    public function filterService(): FilterService
    {
        return $this->filterService ??= app(FilterService::class);
    }

    public static function allowedCheckoutTargetTypes(): array
    {
        return [User::class, Asset::class, Location::class];
    }

    protected $presenter = AssetPresenter::class;
    protected $with = ['model', 'adminuser'];

    use CompanyableTrait;
    use HasAndValidatesCustomFields;
    use HasCalendarEvents;
    use HasFactory;
    use HasImageUpload;
    use HasOrders;
    use HasUploads;
    use Loggable;
    use NormalizesPolymorphicAssignee;
    use Presentable;
    use Requestable;
    use SoftDeletes;
    use UniqueUndeletedTrait;

    public const LOCATION = 'location';
    public const ASSET = 'asset';
    public const USER = 'user';

    use Acceptable;

    /**
     * Tells HasOrders not to add the initial inventory record automatically.
     */
    protected static function shouldAutoCreateInventory(): bool
    {
        return false;
    }

    public static function fileStorage(): FileStorage
    {
        return FileStorage::Assets;
    }

    public function custom_fieldset(): Relation
    {
        return $this->hasOneThrough(
            CustomFieldset::class,
            AssetModel::class,
            'id', // models.id
            'id', // custom_fieldsets.id
            'model_id', // assets.model_id
            'fieldset_id', // models.fieldset_id
        )->withTrashedParents();
    }

    /**
     * Run after the checkout acceptance was declined by the user
     *
     * @param  string  $signature
     */
    public function declinedCheckout(User $declinedBy, $signature)
    {
        $this->assigned_to = null;
        $this->assigned_type = null;
        $this->accepted = null;
        $this->save();
    }

    /**
     * The database table used by the model.
     *
     * @var string
     */
    protected $table = 'assets';

    /**
     * Whether the model should inject its identifier to the unique
     * validation rules before attempting validation. If this property
     * is not set in the model it will default to true.
     *
     * @var bool
     */
    protected $injectUniqueIdentifier = true;

    protected $casts = [
        'purchase_date' => 'date',
        'eol_explicit' => 'boolean',
        'last_checkout' => 'datetime',
        'last_checkin' => 'datetime',
        'expected_checkin' => 'datetime:m-d-Y',
        'last_audit_date' => 'datetime',
        'next_audit_date' => 'datetime:m-d-Y',
        'model_id' => 'integer',
        'status_id' => 'integer',
        'company_id' => 'integer',
        'location_id' => 'integer',
        'rtd_company_id' => 'integer',
        'supplier_id' => 'integer',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    /**
     * location_id and company_id should store NULL when there's no
     * assignment, never 0. Old data and previous bugs occasionally
     * left `0` behind (empty select2 -> '' -> integer-cast -> 0), which
     * then breaks `exists:` validation and FMCS queries that treat
     * NULL and 0 as different. `set` normalizes on write, `get`
     * normalizes on read so legacy rows already storing 0 present as
     * null at the model boundary until they're re-saved.
     *
     * @return Attribute<int|null, int|null>
     */
    protected function locationId(): Attribute
    {
        return Attribute::make(
            get: fn ($value) => ($value === null || (int) $value === 0) ? null : (int) $value,
            set: fn ($value) => ($value === '' || $value === null || (int) $value === 0) ? null : (int) $value,
        );
    }

    /**
     * @return Attribute<int|null, int|null>
     */
    protected function companyId(): Attribute
    {
        return Attribute::make(
            get: fn ($value) => ($value === null || (int) $value === 0) ? null : (int) $value,
            set: fn ($value) => ($value === '' || $value === null || (int) $value === 0) ? null : (int) $value,
        );
    }

    /**
     * $rules is static array syntax, so Rule::in can't be referenced
     * at property-default time (PHP forbids method calls in property
     * initializers). Inject the Checkoutable contract's in: list into
     * the assigned_type rule here so HasAndValidatesCustomFields'
     * getRules() picks it up without this model needing to override
     * getRules() and drop the custom-field rule merge.
     */
    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);

        $this->rules['assigned_type'] = array_merge(
            $this->rules['assigned_type'] ?? [],
            [Rule::in(static::allowedCheckoutTargetTypes())],
        );
    }

    protected $rules = [
        'model_id' => ['required', 'integer', 'exists:models,id,deleted_at,NULL', 'not_array'],
        'status_id' => ['required', 'integer', 'exists:status_labels,id'],
        'asset_tag' => ['required', 'min:1', 'max:255', 'unique_undeleted:assets,asset_tag', 'not_array'],
        'name' => ['nullable', 'max:255'],
        'company_id' => ['nullable', 'integer', 'exists:companies,id'],
        'warranty_months' => ['nullable', 'numeric', 'digits_between:0,240'],
        'last_checkout' => ['nullable', 'date_format:Y-m-d H:i:s'],
        'last_checkin' => ['nullable', 'date_format:Y-m-d H:i:s'],
        'expected_checkin' => ['nullable', 'date'],
        'last_audit_date' => ['nullable', 'date_format:Y-m-d H:i:s'],
        'next_audit_date' => ['nullable', 'date'],
        'location_id' => ['nullable', 'exists:locations,id', 'fmcs_location'],
        'rtd_location_id' => ['nullable', 'exists:locations,id', 'fmcs_location'],
        'purchase_date' => ['nullable', 'date', 'date_format:Y-m-d'],
        'serial' => ['nullable', 'unique_undeleted:assets,serial'],
        'purchase_cost' => ['nullable', 'numeric', 'gte:0', 'max:9999999999999'],
        'supplier_id' => ['nullable', 'exists:suppliers,id'],
        'asset_eol_date' => ['nullable', 'date'],
        'eol_explicit' => ['nullable', 'boolean'],
        'byod' => ['nullable', 'boolean'],
        'order_number' => ['nullable', 'string', 'max:191'],
        'notes' => ['nullable', 'string', 'max:65535'],
        'assigned_to' => ['nullable', 'integer', 'required_with:assigned_type'],
        // in: list is injected dynamically in __construct() from
        // allowedCheckoutTargetTypes() so this rule can't drift from
        // the Checkoutable contract.
        'assigned_type' => ['nullable', 'required_with:assigned_to'],
        'requestable' => ['nullable', 'boolean'],
        'assigned_user' => ['integer', 'nullable', 'exists:users,id,deleted_at,NULL'],
        'assigned_location' => ['integer', 'nullable', 'exists:locations,id,deleted_at,NULL', 'fmcs_location'],
        'assigned_asset' => ['integer', 'nullable', 'exists:assets,id,deleted_at,NULL']
    ];


    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'asset_tag',
        'assigned_to',
        'assigned_type',
        'company_id',
        'image',
        'location_id',
        'model_id',
        'name',
        'notes',
        'order_number',
        'purchase_cost',
        'purchase_date',
        'rtd_location_id',
        'serial',
        'status_id',
        'supplier_id',
        'warranty_months',
        'requestable',
        'last_checkout',
        'expected_checkin',
        'byod',
        'asset_eol_date',
        'eol_explicit',
        'last_audit_date',
        'next_audit_date',
        'asset_eol_date',
        'last_checkin',
        'last_checkout',
    ];

    use Searchable;

    /**
     * The attributes that should be included when searching the model.
     *
     * @var array
     */
    protected $searchableAttributes = [
        'name',
        'asset_tag',
        'serial',
        'order_number',
        'purchase_cost',
        'notes',
        'created_at',
        'updated_at',
        'purchase_date',
        'expected_checkin',
        'next_audit_date',
        'last_audit_date',
        'last_checkin',
        'last_checkout',
        'asset_eol_date',
    ];

    /**
     * The relations and their attributes that should be included when searching the model.
     *
     * @var array
     */
    protected $searchableRelations = [
        'status' => ['name'],
        'supplier' => ['name'],
        'company' => ['name'],
        'defaultLoc' => ['name'],
        'location' => ['name'],
        'model' => ['name', 'model_number', 'eol'],
        'category' => ['name'],
        'manufacturer' => ['name'],
        'assigned_to' => ['name'],
        'externalSource' => ['primary_mac', 'primary_ip', 'os', 'os_version'],
    ];

    /**
     * Advanced-search filterable fields for the hardware index. First
     * pass covers the direct-column FKs, booleans, numeric columns,
     * and date columns admins commonly filter on.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function filterableFields(): array
    {
        return [
            [
                'field' => 'company',
                'type' => 'fk',
                'column' => 'company_id',
                'endpoint' => 'companies',
                'label' => trans('admin/companies/table.title'),
            ],
            [
                'field' => 'model',
                'type' => 'fk',
                'column' => 'model_id',
                'endpoint' => 'models',
                'label' => trans('admin/hardware/form.model'),
            ],

            [
                'field' => 'category',
                'type' => 'fk',
                'column' => null,
                'endpoint' => 'categories/asset',
                'label' => trans('general.category'),
            ],
            [
                'field' => 'manufacturer',
                'type' => 'fk',
                'column' => null,
                'endpoint' => 'manufacturers',
                'label' => trans('general.manufacturer'),
            ],
            [
                'field' => 'status',
                'type' => 'fk',
                'column' => 'status_id',
                'endpoint' => 'statuslabels',
                'label' => trans('general.status'),
            ],

            [
                'field' => 'status_type',
                'type' => 'enum',
                'options' => [
                    ['value' => 'deployable', 'label' => trans('admin/statuslabels/table.deployable')],
                    ['value' => 'pending', 'label' => trans('admin/statuslabels/table.pending')],
                    ['value' => 'undeployable', 'label' => trans('admin/statuslabels/table.undeployable')],
                    ['value' => 'archived', 'label' => trans('admin/statuslabels/table.archived')],
                ],
                'label' => trans('admin/statuslabels/table.status_type'),
            ],
            [
                'field' => 'supplier',
                'type' => 'fk',
                'column' => 'supplier_id',
                'endpoint' => 'suppliers',
                'label' => trans('general.supplier'),
            ],
            [
                'field' => 'location',
                'type' => 'fk',
                'column' => 'location_id',
                'endpoint' => 'locations',
                'label' => trans('general.location'),
            ],
            [
                'field' => 'rtd_location',
                'type' => 'fk',
                'column' => 'rtd_location_id',
                'endpoint' => 'locations',
                'label' => trans('admin/hardware/form.default_location'),
            ],
            [
                'field' => 'created_by',
                'type' => 'fk',
                'column' => 'created_by',
                'endpoint' => 'users',
                'label' => trans('general.created_by'),
            ],
            // assigned_to is polymorphic  so gets three fields in the advanced search
            [
                'field' => 'assigned_user',
                'type' => 'fk',
                'column' => null,
                'endpoint' => 'users',
                'label' => trans('admin/hardware/table.assigned_to').' - '.trans('general.user'),
            ],
            [
                'field' => 'assigned_asset',
                'type' => 'fk',
                'column' => null,
                'endpoint' => 'hardware',
                'label' => trans('admin/hardware/table.assigned_to').' - '.trans('general.asset'),
            ],
            [
                'field' => 'assigned_location',
                'type' => 'fk',
                'column' => null,
                'endpoint' => 'locations',
                'label' => trans('admin/hardware/table.assigned_to').' - '.trans('general.location'),
            ],
            [
                'field' => 'requestable',
                'type' => 'boolean',
                'label' => trans('admin/hardware/general.requestable'),
            ],
            [
                'field' => 'byod',
                'type' => 'boolean',
                'label' => trans('general.byod'),
            ],
            [
                'field' => 'purchase_cost',
                'type' => 'numeric',
                'label' => trans('general.purchase_cost'),
            ],
            [
                'field' => 'warranty_months',
                'type' => 'numeric',
                'label' => trans('admin/hardware/form.warranty'),
            ],
            [
                'field' => 'purchase_date',
                'type' => 'date-range',
                'label' => trans('general.purchase_date'),
            ],
            [
                'field' => 'last_checkout',
                'type' => 'date-range',
                'label' => trans('admin/hardware/table.checkout_date'),
            ],
            [
                'field' => 'last_checkin',
                'type' => 'date-range',
                'label' => trans('admin/hardware/table.last_checkin_date'),
            ],
            [
                'field' => 'last_audit_date',
                'type' => 'date-range',
                'label' => trans('general.last_audit'),
            ],
            [
                'field' => 'next_audit_date',
                'type' => 'date-range',
                'label' => trans('general.next_audit_date'),
            ],
            [
                'field' => 'asset_eol_date',
                'type' => 'date-range',
                'label' => trans('admin/hardware/form.eol_date'),
            ],
            [
                'field' => 'expected_checkin',
                'type' => 'date-range',
                'label' => trans('admin/hardware/form.expected_checkin'),
            ],
            // warranty_expires is purchase_date + warranty_months.
            // Not a stored column, routed via applyCustomFilter.
            [
                'field' => 'warranty_expires',
                'type' => 'date-range',
                'label' => trans('admin/hardware/form.warranty_expires'),
            ],
            // age in days since purchase_date, computed via
            // TIMESTAMPDIFF. Routed via applyCustomFilter.
            [
                'field' => 'age',
                'type' => 'numeric',
                'label' => trans('general.age_in_days'),
            ],
            [
                'field' => 'licenses_count',
                'type' => 'numeric',
                'label' => trans('general.licenses_count'),
            ],
            [
                'field' => 'components_count',
                'type' => 'numeric',
                'label' => trans('general.components_count'),
            ],
            [
                'field' => 'maintenances_count',
                'type' => 'numeric',
                'label' => trans('general.maintenances_count'),
            ],
            [
                'field' => 'assigned_assets_count',
                'type' => 'numeric',
                'label' => trans('general.assigned_assets_count'),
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
            ...static::customFieldFilterableWidgets(),
        ];
    }

    /**
     * Dynamic tail of filterableFields built from the custom_fields
     * table. One widget per field whose fieldset is attached to at
     * least one AssetModel. The widget type is picked from the
     * field's `element` column (the UI widget shape):
     *   - date_picker / datetime_picker → date-range (stored as
     *     native date / datetime column, standard whereBetween).
     *   - listbox / radio → enum (single stored value, whereIn
     *     against the field_values).
     *   - checkbox → set (multi-value stored as `implode(', ',
     *     $values)` in AssetsController. Searchable's set-type
     *     path uses CONCAT-wrap + positional LIKE to match each
     *     selected token against the comma-joined storage).
     *   - text / textarea / markdown-textarea → skipped. bs-table
     *     auto-renders a text input for the searchable column, and
     *     Searchable's custom-field LIKE path already handles the
     *     filter payload. No new widget needed.
     *
     * This matches the shape AssetPresenter uses to emit custom
     * field columns, so the field names (db_column) line up for
     * carrier-matching inside the modal.
     *
     * @return array<int, array<string, mixed>>
     */
    protected static function customFieldFilterableWidgets(): array
    {
        $widgets = [];
        $fields = CustomField::assignedToInUseFieldsets()->get();

        foreach ($fields as $field) {
            $type = match ($field->element) {
                'date_picker', 'datetime_picker' => 'date-range',
                'listbox', 'radio' => 'enum',
                'checkbox' => 'set',
                default => null,
            };

            if ($type === null) {
                continue;
            }

            $widget = [
                'field' => $field->db_column,
                'type' => $type,
                'label' => $field->name,
            ];

            if ($type === 'enum' || $type === 'set') {
                $options = [];
                foreach ($field->formatFieldValuesAsArray() as $value => $label) {
                    // The accessor prepends an empty-key "Select X"
                    // placeholder for listbox / radio. That's a form-
                    // facing affordance, not a stored value, so drop
                    // it from the filter widget options.
                    if ($value === '') {
                        continue;
                    }
                    $options[] = [
                        'value' => (string) $value,
                        'label' => (string) $label,
                    ];
                }
                $widget['options'] = $options;
            }

            $widgets[] = $widget;
        }

        return $widgets;
    }

    /**
     * Maps the field names exposed by the API / transformers to the actual
     * Eloquent relation names used in $searchableRelations.
     *
     * This lets callers filter using the same key they see in API responses
     * without needing to know the internal relation name.
     *
     * @var array<string, string> [ api_key => relation_name ]
     */
    protected $searchableRelationAliases = [
        'status_label' => 'status',
        'assigned_to' => 'assignedTo',
        'model_number' => 'model',
        'rtd_location' => 'defaultLoc',
    ];

    protected $searchableRelationColumns = [
        'jobtitle' => ['relation' => 'assignedTo', 'column' => 'jobtitle', 'types' => [\App\Models\User::class]],
        'employee_num' => ['relation' => 'assignedTo', 'column' => 'employee_num', 'types' => [\App\Models\User::class]],
    ];

    protected static function booted(): void
    {
        static::forceDeleted(function (Asset $asset) {
            $asset->requests()->forceDelete();

            // Image + Files-tab attachments wipe on hard-delete only, so
            // a restored soft-deleted asset keeps its image and files.
            // Attachment action_log rows get soft-deleted (not
            // hard-deleted) so the audit trail of what was attached-
            // and-when survives even after the parent is gone.
            if ($asset->image) {
                try {
                    Storage::disk('public')->delete(FileStorage::Assets->publicPath().$asset->image);
                } catch (\Exception $e) {
                    Log::info($e->getMessage());
                }
            }

            foreach ($asset->uploads as $upload) {
                if (($path = $upload->uploads_file_path()) !== null) {
                    try {
                        Storage::delete($path);
                    } catch (\Exception $e) {
                        Log::info($e->getMessage());
                    }
                }
                $upload->delete();
            }
        });

        static::softDeleted(function (Asset $asset) {
            $asset->requests()->delete();
        });

        // When an asset moves between companies, its own calendar
        // events pick up the new company_id through the HasCalendarEvents
        // trait's updated hook, but child Maintenances resolve their
        // calendar_events company_id from the parent asset and would
        // otherwise keep the stale value until they themselves are
        // touched. Cascade the re-sync here so FMCS filtering stays
        // accurate on both the asset's and the maintenance's rows.
        static::updated(function (Asset $asset) {
            if (array_key_exists('company_id', $asset->getChanges())) {
                // withoutGlobalScopes bypasses CompanyableChildScope on
                // Maintenance so the cascade reaches every related
                // maintenance regardless of the saving context's auth
                // state (CLI, system jobs, cross-tenant admin saves).
                $asset->maintenances()->withoutGlobalScopes()->get()->each(
                    fn (Maintenance $m) => $m->forceSyncCalendarEvents(),
                );
            }
        });
    }

    /**
     * Override hook from Searchable. Routes category / manufacturer
     * through semi-joins on the AssetModel table because those two
     * values live on `models` rather than directly on `assets`. The
     * "null" sentinel resolves to "assets whose model has that FK
     * null, OR assets with no model at all" so an admin looking for
     * uncategorized hardware sees everything that can't be assigned
     * a category by its model.
     *
     * Default list queries never pay the subquery cost. Only runs
     * when a matching filter key is on the request.
     */
    protected function applyCustomFilter(\Illuminate\Database\Eloquent\Builder $query, string $filterKey, string $filterValue, string $boolean = 'and'): ?\Illuminate\Database\Eloquent\Builder
    {
        $modelFkByKey = [
            'category' => 'category_id',
            'manufacturer' => 'manufacturer_id',
        ];

        if (array_key_exists($filterKey, $modelFkByKey)) {
            $parsed = $this->parseIdsAndNullSentinel($filterValue);
            if ($parsed === null) {
                return null;
            }
            [$ids, $includeNull] = $parsed;
            $modelFkColumn = $modelFkByKey[$filterKey];

            $outerBoolean = $boolean === 'or' ? 'orWhere' : 'where';
            $query->{$outerBoolean}(function ($nested) use ($modelFkColumn, $ids, $includeNull) {
                if (! empty($ids)) {
                    $nested->whereIn('assets.model_id', function ($q) use ($modelFkColumn, $ids) {
                        $q->from('models')
                            ->whereIn('models.'.$modelFkColumn, $ids)
                            ->select('models.id');
                    });
                }
                if ($includeNull) {
                    $nullMatcher = function ($q) use ($modelFkColumn) {
                        $q->whereIn('assets.model_id', function ($sub) use ($modelFkColumn) {
                            $sub->from('models')
                                ->whereNull('models.'.$modelFkColumn)
                                ->select('models.id');
                        })->orWhereNull('assets.model_id');
                    };
                    if (empty($ids)) {
                        $nullMatcher($nested);
                    } else {
                        $nested->orWhereIn('assets.model_id', function ($sub) use ($modelFkColumn) {
                            $sub->from('models')
                                ->whereNull('models.'.$modelFkColumn)
                                ->select('models.id');
                        })->orWhereNull('assets.model_id');
                    }
                }
            });

            return $query;
        }

        // warranty_expires is purchase_date + warranty_months.
        // Not a stored column, so compute inline. DATE_ADD returns
        // NULL when either operand is NULL, and BETWEEN excludes
        // NULLs, so assets without a purchase date or without a
        // warranty duration naturally fall out of the match.
        if ($filterKey === 'warranty_expires') {
            if (! preg_match('/^(\d{4}-\d{2}-\d{2})?\.\.(\d{4}-\d{2}-\d{2})?$/', trim($filterValue), $m)) {
                return null;
            }
            $start = $m[1] !== '' ? $m[1] : null;
            $end = $m[2] !== '' ? $m[2] : null;
            if ($start === null && $end === null) {
                return null;
            }

            $expr = 'DATE_ADD(assets.purchase_date, INTERVAL assets.warranty_months MONTH)';
            $outerBoolean = $boolean === 'or' ? 'orWhere' : 'where';
            $query->{$outerBoolean}(function ($nested) use ($expr, $start, $end) {
                if ($start !== null && $end !== null) {
                    $nested->whereRaw("$expr BETWEEN ? AND ?", [$start, $end]);
                } elseif ($start !== null) {
                    $nested->whereRaw("$expr >= ?", [$start]);
                } elseif ($end !== null) {
                    $nested->whereRaw("$expr <= ?", [$end]);
                }
            });

            return $query;
        }

        /*
         * Builder sub-query per filter key. Same as the correlated
         * subqueries in the AssetQueryBuilder order* scopes so the
         * filter and the sort agree on what each count means. The
         * DB::raw('count(*)') aggregate is portable across MySQL,
         * SQLite, and Postgres. All other params are expressed
         * via builder methods (whereColumn, where, whereNull) so
         * Laravel handles identifier quoting and parameter binding
         * per driver.
         */
        $countSubqueryBuilders = [
            'licenses_count' => fn () => DB::table('license_seats')
                ->select(DB::raw('count(*)'))
                ->whereColumn('license_seats.asset_id', 'assets.id'),
            'components_count' => fn () => DB::table('components_assets')
                ->select(DB::raw('count(*)'))
                ->whereColumn('components_assets.asset_id', 'assets.id'),
            'maintenances_count' => fn () => DB::table('maintenances')
                ->select(DB::raw('count(*)'))
                ->whereColumn('maintenances.item_id', 'assets.id')
                ->where('maintenances.item_type', self::class),
            // Self-join on assets, so give the inner an alias to
            // avoid colliding with the outer assets table name.
            // Filter out trashed children to match the withCount
            // closure on the controller side.
            'assigned_assets_count' => fn () => DB::table('assets AS child_assets')
                ->select(DB::raw('count(*)'))
                ->whereColumn('child_assets.assigned_to', 'assets.id')
                ->where('child_assets.assigned_type', self::class)
                ->whereNull('child_assets.deleted_at'),
        ];
        if (array_key_exists($filterKey, $countSubqueryBuilders)) {
            $bounds = $this->parseGtLtBounds($filterValue);
            if ($bounds === null) {
                return null;
            }
            [$gt, $lt] = $bounds;

            $outerBoolean = $boolean === 'or' ? 'orWhere' : 'where';
            $query->{$outerBoolean}(function ($nested) use ($countSubqueryBuilders, $filterKey, $gt, $lt) {
                /*
                 * parseGtLtBounds gets the threshold via a regex
                 * on \d+(\.\d+)?, so the value is always a numeric
                 * literal string. Wrap the threshold in DB::raw so it embeds as a
                 * numeric literal in the SQL.
                 */
                if ($gt !== null) {
                    $nested->where($countSubqueryBuilders[$filterKey](), '>', DB::raw((float) $gt));
                }
                if ($lt !== null) {
                    $nested->where($countSubqueryBuilders[$filterKey](), '<', DB::raw((float) $lt));
                }
            });

            return $query;
        }

        // age in DAYS since purchase_date. Days is the useful unit
        // for admins who want to answer questions like "assets older
        // than 30 days" or "purchased in the last 14." TIMESTAMPDIFF
        // returns NULL for NULL purchase_date, so BETWEEN / > / <
        // drop never-purchased assets automatically.
        if ($filterKey === 'age') {
            $bounds = $this->parseGtLtBounds($filterValue);
            if ($bounds === null) {
                return null;
            }
            [$gt, $lt] = $bounds;

            $expr = 'TIMESTAMPDIFF(DAY, assets.purchase_date, NOW())';
            $outerBoolean = $boolean === 'or' ? 'orWhere' : 'where';
            $query->{$outerBoolean}(function ($nested) use ($expr, $gt, $lt) {
                if ($gt !== null) {
                    $nested->whereRaw("$expr > ?", [$gt]);
                }
                if ($lt !== null) {
                    $nested->whereRaw("$expr < ?", [$lt]);
                }
            });

            return $query;
        }

        // status_type is the fixed-enum variant of the status
        // filter. Each selected type resolves to the set of
        // status_label ids currently matching that category via
        // the cached Statuslabel::idsFor() helper (deployable /
        // pending / undeployable / archived). Multi-select unions
        // the id sets so picking "deployable" + "pending" filters
        // assets whose current status is in EITHER bucket.
        if ($filterKey === 'status_type') {
            $validTypes = ['deployable', 'pending', 'undeployable', 'archived'];
            $requested = array_map('trim', explode(',', trim($filterValue)));
            $types = array_values(array_intersect($validTypes, $requested));
            if (empty($types)) {
                return null;
            }

            $allIds = [];
            foreach ($types as $type) {
                $allIds = array_merge($allIds, Statuslabel::idsFor($type)->all());
            }
            $allIds = array_values(array_unique(array_map('intval', $allIds)));

            $outerBoolean = $boolean === 'or' ? 'orWhere' : 'where';
            if (empty($allIds)) {
                // No status labels of any requested type exist on
                // this install. Keep intent: zero results instead
                // of silently dropping the filter.
                $query->{$outerBoolean}(function ($nested) {
                    $nested->whereRaw('1 = 0');
                });
            } else {
                $whereInMethod = $boolean === 'or' ? 'orWhereIn' : 'whereIn';
                $query->{$whereInMethod}('assets.status_id', $allIds);
            }

            return $query;
        }

        // Polymorphic assigned_to split into three per-type widgets.
        // The query pins both `assets.assigned_type` AND
        // `assets.assigned_to` so the id list only matches rows
        // currently checked out to that specific class. Null
        // sentinel resolves to `assigned_to IS NULL` (completely
        // unassigned) regardless of which type the admin opened the
        // sentinel from, so "not checked out to anyone" has one
        // answer across all three dropdowns.
        $assignedTypeByKey = [
            'assigned_user' => User::class,
            'assigned_asset' => self::class,
            'assigned_location' => Location::class,
        ];

        if (array_key_exists($filterKey, $assignedTypeByKey)) {
            $parsed = $this->parseIdsAndNullSentinel($filterValue);
            if ($parsed === null) {
                return null;
            }
            [$ids, $includeNull] = $parsed;
            $assignedType = $assignedTypeByKey[$filterKey];

            $outerBoolean = $boolean === 'or' ? 'orWhere' : 'where';
            $query->{$outerBoolean}(function ($nested) use ($assignedType, $ids, $includeNull) {
                if (! empty($ids)) {
                    $nested->where(function ($q) use ($assignedType, $ids) {
                        $q->where('assets.assigned_type', $assignedType)
                            ->whereIn('assets.assigned_to', $ids);
                    });
                }
                if ($includeNull) {
                    if (empty($ids)) {
                        $nested->whereNull('assets.assigned_to');
                    } else {
                        $nested->orWhereNull('assets.assigned_to');
                    }
                }
            });

            return $query;
        }

        return null;
    }

    public function setExpectedCheckinAttribute($value)
    {
        if ($value == '') {
            $value = null;
        }
        if ($value !== null && $value !== '') {
            $value = Carbon::parse($value)->format('Y-m-d H:i:s');
        }
        $this->attributes['expected_checkin'] = $value;
    }

    /**
     * FormRequests reuse getRules() without running this hook, so an omitted
     * serial can pass request validation and still fail model validation on save.
     * This requirement belongs to each validator, not the model's stored rules.
     */
    protected function withValidator(Validator $validator): void
    {
        $validator->sometimes(
            'serial',
            'required',
            fn () => (string) $this->model?->require_serial === '1',
        );
    }


    public function getDisplayNameAttribute()
    {
        return $this->present()->name();
    }

    /**
     * Returns the warranty expiration date as Carbon object
     *
     * @return Attribute<Carbon|null, never>
     *
     * @SuppressWarnings("PHPMD.UnusedFormalParameter")
     * `$value` is unused because this is a computed accessor - the
     * warranty expiration is derived from purchase_date +
     * warranty_months, not stored as its own column. Laravel's
     * Attribute closure signature is positional though (`$value` must
     * be the first parameter), so we can't drop it. Suppression tells
     * PHPMD / Codacy to stop flagging.
     */
    protected function warrantyExpires(): Attribute
    {
        return Attribute::make(
            get: fn (mixed $value, array $attributes) => (! empty($attributes['warranty_months']) && ! empty($attributes['purchase_date'])) ? Carbon::parse($attributes['purchase_date'])->addMonthsNoOverflow((int) $attributes['warranty_months']) : null,
        );
    }

    /**
     * @return Attribute<string|null, never>
     */
    protected function warrantyExpiresFormattedDate(): Attribute
    {

        return Attribute::make(
            get: fn (mixed $value, array $attributes) => Helper::getFormattedDateObject($this->warrantyExpires, 'date', false)
        );
    }

    /**
     * @return Attribute<float|null, never>
     */
    protected function warrantyExpiresDiff(): Attribute
    {
        return Attribute::make(
            get: fn (mixed $value, array $attributes) => $this->warrantyExpires ? round((Carbon::now()->diffInDays($this->warrantyExpires))) : null,
        );

    }

    /**
     * @return Attribute<string|null, never>
     */
    protected function warrantyExpiresDiffForHumans(): Attribute
    {
        return Attribute::make(
            get: fn (mixed $value, array $attributes) => $this->warrantyExpires ? Carbon::parse($this->warrantyExpires)->diffForHumans() : null,
        );

    }

    /**
     * @return Attribute<string|null, never>
     */
    protected function lastAuditFormattedDate(): Attribute
    {

        return Attribute::make(
            get: fn (mixed $value, array $attributes) => Helper::getFormattedDateObject($this->last_audit_date, 'datetime', false)
        );
    }

    /**
     * @return Attribute<float|null, never>
     */
    protected function lastAuditDiff(): Attribute
    {
        return Attribute::make(
            get: fn (mixed $value, array $attributes) => $this->warrantyExpires ? round((Carbon::now()->diffInDays($this->warrantyExpires))) : null,
        );

    }

    /**
     * @return Attribute<string|null, never>
     */
    protected function lastAuditDiffForHumans(): Attribute
    {
        return Attribute::make(
            get: fn (mixed $value, array $attributes) => $attributes['last_audit_date'] ? Carbon::parse($attributes['last_audit_date'])->diffForHumans() : null,
        );

    }

    /**
     * @return Attribute<string|null, never>
     */
    protected function nextAuditFormattedDate(): Attribute
    {

        return Attribute::make(
            get: fn (mixed $value, array $attributes) => Helper::getFormattedDateObject($this->next_audit_date, 'date', false)
        );
    }

    /**
     * @return Attribute<float|null, never>
     */
    protected function nextAuditDiffInDays(): Attribute
    {
        return Attribute::make(
            get: fn (mixed $value, array $attributes) => $attributes['next_audit_date'] ? Carbon::now()->diffInDays($attributes['next_audit_date']) : null,
        );
    }

    /**
     * @return Attribute<string|null, never>
     */
    protected function nextAuditDiffForHumans(): Attribute
    {
        return Attribute::make(
            get: fn (mixed $value, array $attributes) => $attributes['next_audit_date'] ? Carbon::parse($attributes['next_audit_date'])->diffForHumans() : null,
        );

    }

    /**
     * @return Attribute<Carbon|null, never>
     */
    protected function eolDate(): Attribute
    {

        return Attribute::make(
            get: function (mixed $value, array $attributes) {
                if ($attributes['asset_eol_date'] && $attributes['eol_explicit'] == '1') {
                    return Carbon::parse($attributes['asset_eol_date']);
                } elseif ($attributes['purchase_date'] && $this->model && ((int) $this->model->eol > 0)) {
                    return Carbon::parse($attributes['purchase_date'])->addMonths((int) $this->model->eol);
                } else {
                    return null;
                }
            }
    );
    }


    /**
     * Establishes the asset -> company relationship
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     * @since  [v3.0]
     * @return \Illuminate\Database\Eloquent\Relations\Relation
     */
    public function company()
    {
        return $this->belongsTo(\App\Models\Company::class, 'company_id');
    }

    /**
     * Determines if an asset is available for checkout.
     * This checks to see if it's checked out to an invalid (deleted) user
     * OR if the assigned_to and deleted_at fields on the asset are empty AND
     * that the status is deployable
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     * @since  [v3.0]
     * @return bool
     */
    public function availableForCheckout()
    {

        // This asset is not currently assigned to anyone and is not deleted...
        if ((!$this->assigned_to) && (!$this->deleted_at)) {

            // The asset status is not archived and is deployable
            if (
                ($this->assetstatus) && ($this->assetstatus->archived == '0')
                && ($this->assetstatus->deployable == '1')
            ) {
                return true;

            }
        }
        return false;
    }


    /**
     * Checks the asset out to the target
     *
     * @param  User|int|string|null  $admin  User instance or user id. The importer threads auth()->id() (now a string via User::getAuthIdentifier()) through as the id form.
     * @param  Carbon  $checkout_at
     * @param  Carbon  $expected_checkin
     * @param  string  $note
     * @param  string|null  $name
     * @return bool
     *
     * @since  [v3.0]
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     */
    public function checkOut($target, $admin = null, $checkout_at = null, $expected_checkin = null, $note = null, $name = null, $location = null)
    {
        if (!$target) {
            return false;
        }
        if ($this->is($target)) {
            throw new CheckoutNotAllowed('You cannot check an asset out to itself.');
        }

        if ($expected_checkin) {
            $this->expected_checkin = $expected_checkin;
        }

        $this->last_checkout = $checkout_at;
        $this->name = $name;

        $this->assignedTo()->associate($target);

        if ($location != null) {
            $this->location_id = $location;
        } else {
            if (isset($target->location)) {
                $this->location_id = $target->location->id;
            }
            if ($target instanceof Location) {
                $this->location_id = $target->id;
            }
        }

        $originalValues = $this->getRawOriginal();

        // attempt to detect change in value if different from today's date
        if ($checkout_at && strpos($checkout_at, date('Y-m-d')) === false) {
            $originalValues['action_date'] = date('Y-m-d H:i:s');
        }

        if ($this->save()) {
            // Numeric-string ids (not just ints) because auth()->id()
            // now returns a string via User::getAuthIdentifier()
            if (is_numeric($admin)) {
                $checkedOutBy = User::findOrFail((int) $admin);
            } elseif ($admin instanceof User) {
                $checkedOutBy = $admin;
            } else {
                $checkedOutBy = auth()->user();
            }
            event(new CheckoutableCheckedOut($this, $target, $checkedOutBy, $note, $originalValues));

            $this->increment('checkout_counter', 1);

            return true;
        }

        return false;
    }

    /**
     * Check this asset back in. This lives on the model so everything
     * (HTTP controllers, MCP tools, CLI commands) can call the same
     * method and get the same behavior.
     *
     * Disassociates the current holder, resets location to rtd (or a
     * provided override), releases license seats, cleans up pending
     * Acceptance records, saves, and fires the checked-in event. The
     * checkin_counter is incremented by the Loggable trait's event
     * listener, not here.
     *
     * @param  User|int|string|null  $admin  Actor performing the checkin. Defaults to the authed user. Accepts either a User instance or a user id (int or numeric string).
     * @param  string|null  $note  Optional checkin note recorded on the event.
     * @param  string|null  $checkin_at  Optional timestamp. Defaults to now.
     * @param  int|null  $location  Optional location override. Null keeps the rtd-reset default.
     * @param  bool  $updateDefaultLocation  When true and $location is provided, also writes rtd_location_id.
     */
    public function checkIn($admin = null, $note = null, $checkin_at = null, $location = null, bool $updateDefaultLocation = false): bool
    {
        $target = $this->assignedTo;
        $checkin_at = $checkin_at ?? date('Y-m-d H:i:s');
        $originalValues = $this->getRawOriginal();

        if (substr($checkin_at, 0, 10) !== date('Y-m-d')) {
            $originalValues['action_date'] = date('Y-m-d H:i:s');
        }

        $this->expected_checkin = null;
        $this->last_checkin = $checkin_at;
        $this->assignedTo()->disassociate($this);
        $this->accepted = null;

        // This bit cleans up weird data where a location_id or rtd_location_id is set to 0. This should never happen,
        // but we've seen it in older datasets. Could maybe be a mutator instead?
        if ($this->rtd_location_id == '0') {
            $this->rtd_location_id = '';
        }
        if ($this->location_id == '0') {
            $this->location_id = '';
        }

        $this->location_id = $this->rtd_location_id;

        if ($location !== null) {
            $this->location_id = $location;
            if ($updateDefaultLocation) {
                $this->rtd_location_id = $location;
            }
        }

        $this->licenseseats->each(fn ($seat) => $seat->update(['assigned_to' => null]));

        CheckoutAcceptance::pending()
            ->whereHasMorph('checkoutable', [self::class], fn (Builder $q) => $q->where('id', $this->id))
            ->get()
            ->each(fn ($acceptance) => $acceptance->delete());

        if ($this->save()) {
            self::where('assigned_type', self::class)
                ->where('assigned_to', $this->id)
                ->update(['location_id' => $this->location_id]);

            // See checkOut() above for the is_numeric + instanceof
            // rationale around string ids from auth()->id().
            if (is_numeric($admin)) {
                $checkedInBy = User::findOrFail((int) $admin);
            } elseif ($admin instanceof User) {
                $checkedInBy = $admin;
            } else {
                $checkedInBy = auth()->user();
            }

            event(new CheckoutableCheckedIn($this, $target, $checkedInBy, $note, $checkin_at, $originalValues));

            return true;
        }

        return false;
    }

    /**
     * Sets the detailedNameAttribute
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     * @since  [v3.0]
     * @return string
     */
    public function getDetailedNameAttribute()
    {
        if ($this->assignedto) {
            $user_name = $this->assignedto->present()->name();
        } else {
            $user_name = 'Unassigned';
        }

        return $this->asset_tag . ' - ' . $this->name . ' (' . $user_name . ') ' . ($this->model) ? $this->model->name : '';
    }

    /**
     * Establishes the asset -> depreciation relationship
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     * @since  [v3.0]
     * @return \Illuminate\Database\Eloquent\Relations\Relation
     */
    public function depreciation()
    {
        return $this->hasOneThrough(\App\Models\Depreciation::class, \App\Models\AssetModel::class, 'id', 'id', 'model_id', 'depreciation_id');
    }


    /**
     * Get components assigned to this asset
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     * @since  [v4.0]
     * @return \Illuminate\Database\Eloquent\Relations\Relation
     */
    public function components()
    {
        return $this->belongsToMany('\App\Models\Component', 'components_assets', 'asset_id', 'component_id')->withPivot('id', 'assigned_qty', 'created_at');
    }


    /**
     * Get depreciation attribute from associated asset model
     *
     * @todo Is this still needed?
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     * @since  [v4.0]
     * @return \Illuminate\Database\Eloquent\Relations\Relation
     */
    public function get_depreciation()
    {
        if (($this->model) && ($this->model->depreciation)) {
            return $this->model->depreciation;
        }
    }


    /**
     * Determines whether the asset is checked out to a user
     *
     * Even though we allow for checkout to things beyond users
     * this method is an easy way of seeing if we are checked out to a user.
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     * @since  [v4.0]
     */
    public function checkedOutToUser(): bool
    {
        return $this->assignedType() === self::USER;
    }

    public function checkedOutToLocation(): bool
    {
        return $this->assignedType() === self::LOCATION;
    }

    public function checkedOutToAsset(): bool
    {
        return $this->assignedType() === self::ASSET;
    }

    public function assignedToLocation()
    {
        return $this->belongsTo(Location::class, 'assigned_to')
            ->where('assigned_type', '=', Location::class);
    }

    public function assignedToUser()
    {
        return $this->belongsTo(User::class, 'assigned_to')
            ->where('assigned_type', '=', User::class)
            ->whereNotNull('assigned_to');
    }

    // Optional — only if an asset can be assigned to another asset
    public function assignedToAsset()
    {
        return $this->belongsTo(Asset::class, 'assigned_to')
            ->where('assigned_type', '=', Asset::class)
            ->whereNotNull('assigned_to');
    }


    /**
     * Get the target this asset is checked out to
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     * @since  [v4.0]
     */
    public function assignedTo(): MorphTo
    {
        return $this->morphTo('assigned', 'assigned_type', 'assigned_to')->withTrashed();
    }

    /**
     * Gets assets assigned to this asset
     *
     * Sigh.
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     * @since  [v4.0]
     * @return \Illuminate\Database\Eloquent\Relations\Relation
     */
    public function assignedAssets()
    {
        return $this->morphMany(self::class, 'assigned', 'assigned_type', 'assigned_to')->withTrashed();
    }

    /**
     * Establishes the accessory -> asset assignment relationship
     *
     * @author A. Gianotto <snipe@snipe.net>
     * @since  [v3.0]
     * @return \Illuminate\Database\Eloquent\Relations\Relation
     */
    public function assignedAccessories()
    {
        return $this->morphMany(\App\Models\AccessoryCheckout::class, 'assigned', 'assigned_type', 'assigned_to');
    }


    /**
     * Get the asset's location based on the assigned user
     *
     * @todo Refactor this if possible. It's awful.
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     * @since  [v4.0]
     */
    public function assetLoc($iterations = 1, $first_asset = null): ?Location
    {
        if (!empty($this->assignedType())) {
            if ($this->assignedType() == self::ASSET) {
                if (!$first_asset) {
                    $first_asset = $this;
                }
                if ($iterations > 10) {
                    throw new \Exception('Asset assignment Loop for Asset ID: ' . $first_asset->id);
                }
                $assigned_to = self::find($this->assigned_to); //have to do this this way because otherwise it errors
                if ($assigned_to) {
                    return $assigned_to->assetLoc($iterations + 1, $first_asset);
                } // Recurse until we have a final location
            }
            if ($this->assignedType() == self::LOCATION) {
                if ($this->assignedTo) {
                    return $this->assignedTo;
                }

            }
            if ($this->assignedType() == self::USER) {
                if (($this->assignedTo) && $this->assignedTo->userLoc) {
                    return $this->assignedTo->userLoc;
                }
                //this makes no sense
                return $this->defaultLoc;

            }

        }
        return $this->defaultLoc;
    }

    /**
     * Gets the lowercased name of the type of target the asset is assigned to
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     * @since  [v4.0]
     * @return string
     */
    public function assignedType()
    {
        return $this->assigned_type ? Helper::shortTypeName($this->assigned_type) : null;
    }



    /**
     * This is annoying, but because we don't say "assets" in our route names, we have to make an exception here
     *
     * @todo - normalize the route names - API endpoint URLS can stay the same
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     * @since  [v6.1.0]
     * @return string
     */
    public function targetShowRoute()
    {
        $route = str_plural($this->assignedType());
        if ($route == 'assets') {
            return 'hardware';
        }

        return $route;

    }


    /**
     * Get the asset's location based on default RTD location
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     * @since  [v2.0]
     * @return \Illuminate\Database\Eloquent\Relations\Relation
     */
    public function defaultLoc()
    {
        return $this->belongsTo(\App\Models\Location::class, 'rtd_location_id');
    }

    /**
     * Get the image URL of the asset.
     *
     * Check first to see if there is a specific image uploaded to the asset,
     * and if not, check for an image uploaded to the asset model.
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     * @since  [v2.0]
     * @return string | false
     */
    public function getImageUrl($path = null)
    {
        if ($this->image && ! empty($this->image)) {
            return Storage::disk('public')->url(FileStorage::Assets->publicPath().e($this->image));
        } elseif ($this->model && ! empty($this->model->image)) {
            return Storage::disk('public')->url(FileStorage::Models->publicPath().e($this->model->image));
        } elseif ($this->model?->category && ! empty($this->model->category->image)) {
            return Storage::disk('public')->url(FileStorage::Categories->publicPath().e($this->model->category->image));
        }

        return false;
    }


    /**
     * Get the asset's logs
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     * @since  [v2.0]
     * @return \Illuminate\Database\Eloquent\Relations\Relation
     */
    public function assetlog()
    {
        return $this->hasMany(\App\Models\Actionlog::class, 'item_id')
            ->where('item_type', '=', self::class)
            ->orderBy('created_at', 'desc')
            ->withTrashed();
    }

    /**
     * Get the list of checkouts for this asset
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     * @since  [v2.0]
     * @return \Illuminate\Database\Eloquent\Relations\Relation
     */
    public function checkouts()
    {
        return $this->assetlog()->where('action_type', '=', 'checkout')
            ->orderBy('created_at', 'desc')
            ->withTrashed();
    }


    /**
     * Get the list of audits for this asset
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     * @since  [v2.0]
     * @return \Illuminate\Database\Eloquent\Relations\Relation
     */
    public function audits()
    {
        return $this->assetlog()->where('action_type', '=', 'audit')
            ->orderBy('created_at', 'desc')
            ->withTrashed();
    }

    /**
     * Get the list of checkins for this asset
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     * @since  [v2.0]
     * @return \Illuminate\Database\Eloquent\Relations\Relation
     */
    public function checkins()
    {
        return $this->assetlog()
            ->where('action_type', '=', 'checkin from')
            ->orderBy('created_at', 'desc')
            ->withTrashed();
    }

    /**
     * Get the asset's user requests
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     * @since  [v2.0]
     * @return \Illuminate\Database\Eloquent\Relations\Relation
     */
    public function userRequests()
    {
        return $this->assetlog()
            ->where('action_type', '=', 'requested')
            ->orderBy('created_at', 'desc')
            ->withTrashed();
    }


    /**
     * Get maintenances for this asset
     *
     * @author Vincent Sposato <vincent.sposato@gmail.com>
     * @since  1.0
     * @return \Illuminate\Database\Eloquent\Relations\Relation
     */
    public function assetmaintenances()
    {
        return $this->hasMany(\App\Models\AssetMaintenance::class, 'asset_id')
            ->orderBy('created_at', 'desc');
    }

    /**
     * Get user who created the item
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     * @since  [v1.0]
     * @return \Illuminate\Database\Eloquent\Relations\Relation
     */
    public function adminuser()
    {
        return $this->belongsTo(\App\Models\User::class, 'created_by');
    }



    /**
     * Establishes the asset -> status relationship
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     * @since  [v1.0]
     * @return \Illuminate\Database\Eloquent\Relations\Relation
     */
    public function assetstatus()
    {
        return $this->belongsTo(\App\Models\Statuslabel::class, 'status_id');
    }

    /**
     * Establishes the asset -> status relationship
     *
     * Alias of assetstatus() so eager loading with('status') resolves.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function status()
    {
        return $this->belongsTo(\App\Models\Statuslabel::class, 'status_id');
    }

    /**
     * Establishes the asset -> model relationship
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     * @since  [v1.0]
     *
     * @return BelongsTo<AssetModel, $this>
     */
    public function model(): BelongsTo
    {
        return $this->belongsTo(\App\Models\AssetModel::class, 'model_id')->withTrashed();
    }

    public function manufacturer()
    {
        return $this->hasOneThrough(Manufacturer::class, AssetModel::class, 'id', 'id', 'model_id', 'manufacturer_id');
    }

    public function category()
    {
        return $this->hasOneThrough(Category::class, AssetModel::class, 'id', 'id', 'model_id', 'category_id');
    }

    /**
     * Return the assets with a warranty expiring within x days
     *
     * @param  $days
     * @author [A. Gianotto] [<snipe@snipe.net>]
     * @since  [v2.0]
     * @return mixed
     */
    public static function getExpiringWarrantyOrEol($days = 30)
    {
        $now = now();
        $end = now()->addDays($days);

        $expired_assets = self::query()
            ->where('archived', '=', '0')
            ->NotArchived()
            ->whereNull('deleted_at')
            ->whereNotNull('asset_eol_date')
            ->whereBetween('asset_eol_date', [$now, $end])
            ->get();

        // Chunk the assets rather than loading every row into memory at once.
        $expired_warranties = collect();
        self::query()
            ->where('archived', '=', '0')
            ->NotArchived()
            ->whereNull('deleted_at')
            ->whereNotNull('purchase_date')
            ->whereNotNull('warranty_months')
            ->chunkById(500, function ($chunk) use ($expired_warranties, $now, $end) {
                foreach ($chunk as $asset) {
                    $expiration = Carbon::parse($asset->purchase_date)->addMonthsNoOverflow((int) $asset->warranty_months);
                    if ($expiration->betweenIncluded($now, $end)) {
                        $expired_warranties->push($asset);
                    }
                }
            });

        return $expired_assets->concat($expired_warranties)
            ->unique('id')
            ->sortBy([
                ['asset_eol_date', 'ASC'],
                ['purchase_date', 'ASC'],
            ])
            ->values();
    }


    /**
     * Establishes the asset -> assigned licenses relationship
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     * @since  [v4.0]
     * @return \Illuminate\Database\Eloquent\Relations\Relation
     */
    public function licenses()
    {
        return $this->belongsToMany(\App\Models\License::class, 'license_seats', 'asset_id', 'license_id');
    }

    /**
     * Establishes the asset -> license seats relationship
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     * @since  [v4.0]
     * @return \Illuminate\Database\Eloquent\Relations\Relation
     */
    public function licenseseats()
    {
        return $this->hasMany(\App\Models\LicenseSeat::class, 'asset_id');
    }

    /**
     * Sync-adapter side row: identity (source + external_id) plus
     * last-known network / OS inventory (primary MAC / IP / OS /
     * OS version / last seen). Nullable relation: only assets that
     * have been synced from an adapter have a row. Kept as a hasOne
     * for whereHas / searchable-relation query paths. The
     * display-side accessor below merges across adapter rows for
     * views that need all fields in one shape.
     */
    public function externalSource()
    {
        return $this->hasOne(AssetExternalSource::class);
    }

    /**
     * All sync-adapter rows for the asset. An asset synced by more
     * than one adapter (ABM creates it, Kandji adopts by serial and
     * reports heartbeats) has one row per source.
     */
    public function externalSources(): HasMany
    {
        return $this->hasMany(AssetExternalSource::class);
    }

    /**
     * Display view of adapter inventory, merged across every adapter
     * row attached to the asset. Per field, prefers the most-
     * recently-updated non-null value. Different adapters populate
     * different subsets (Kandji writes last_seen / OS but not MAC,
     * ABM writes MAC but no heartbeat), so a single-row pick would
     * always lose one side.
     *
     * Returns null when the asset has no adapter rows.
     */
    public function getDisplayExternalSourceAttribute(): ?object
    {
        if ($this->externalSources->isEmpty()) {
            return null;
        }

        $sorted = $this->externalSources->sortByDesc('updated_at');

        return (object) [
            'primary_mac' => $sorted->pluck('primary_mac')->filter()->first(),
            'primary_ip' => $sorted->pluck('primary_ip')->filter()->first(),
            'os' => $sorted->pluck('os')->filter()->first(),
            'os_version' => $sorted->pluck('os_version')->filter()->first(),
            'last_seen' => $sorted->pluck('last_seen')->filter()->first(),
        ];
    }

    /**
     * Establishes the asset -> aupplier relationship
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     * @since  [v2.0]
     * @return \Illuminate\Database\Eloquent\Relations\Relation
     */
    public function supplier()
    {
        return $this->belongsTo(\App\Models\Supplier::class, 'supplier_id');
    }

    /**
     * Establishes the asset -> location relationship
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     * @since  [v2.0]
     * @return \Illuminate\Database\Eloquent\Relations\Relation
     */
    public function location()
    {
        return $this->belongsTo(\App\Models\Location::class, 'location_id');
    }


    /**
     * Get the next autoincremented asset tag
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     * @since  [v4.0]
     * @return string | false
     */
    public static function autoincrement_asset(int $additional_increment = 0)
    {
        $settings = \App\Models\Setting::getSettings();


        if ($settings->auto_increment_assets == '1') {
            // Read next_auto_tag_base straight from the DB rather than
            // through the static Setting cache. AssetObserver::created's
            // UPDATE is visible to the current transaction, so sibling
            // calls in the same request still see each other's catch-up
            // writes, and a transaction rollback (eg., a sync-adapter
            // record whose later save fails) cleanly reverts the row so
            // the next call picks up the committed value instead of a
            // stale cache-inflated one (#19954).
            $base = (int) DB::table('settings')->where('id', $settings->id)->value('next_auto_tag_base');

            if ($settings->zerofill_count > 0) {
                return $settings->auto_increment_prefix.self::zerofill($base + $additional_increment, $settings->zerofill_count);
            }

            return $settings->auto_increment_prefix.($base + $additional_increment);
        } else {
            return false;
        }
    }


    /**
     * Get the next base number for the auto-incrementer.
     *
     * We'll add the zerofill and prefixes on the fly as we generate the number.
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     * @since  [v4.0]
     * @return int
     */
    public static function nextAutoIncrement($assets)
    {

        $max = 1;

        foreach ($assets as $asset) {
            $results = preg_match("/\d+$/", $asset['asset_tag'], $matches);

            if ($results) {
                $number = $matches[0];

                if ($number > $max) {
                    $max = $number;
                }
            }
        }


    }



    /**
     * Add zerofilling based on Settings
     *
     * We'll add the zerofill and prefixes on the fly as we generate the number.
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     * @since  [v4.0]
     * @return string
     */
    public static function zerofill($num, $zerofill = 3)
    {
        return str_pad($num, $zerofill, '0', STR_PAD_LEFT);
    }

    /**
     * Determine whether to send a checkin/checkout email based on
     * asset model category
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     * @since  [v4.0]
     * @return bool
     */
    public function checkin_email()
    {
        if (($this->model) && ($this->model->category)) {
            return $this->model->category->checkin_email;
        }
    }

    /**
     * Determine whether this asset requires acceptance by the assigned user
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     * @since  [v4.0]
     * @return bool
     */
    public function requireAcceptance()
    {
        if (($this->model) && ($this->model->category)) {
            return $this->model->category->require_acceptance;
        }

        return false;
    }


    /**
     * Determine whether this asset's next audit date is before the last audit date
     *
     * @return bool
     * @since  [v6.4.1]
     * @author [A. Gianotto] [<snipe@snipe.net>]
     * */
    public function checkInvalidNextAuditDate()
    {

        // Deliberately parse the dates as Y-m-d (without H:i:s) to compare them
        if ($this->last_audit_date) {
            $last = Carbon::parse($this->last_audit_date)->format('Y-m-d');
        }

        if ($this->next_audit_date) {
            $next = Carbon::parse($this->next_audit_date)->format('Y-m-d');
        }

        if ((isset($last) && (isset($next))) && ($last > $next)) {
            return true;
        }

        return false;
    }


    /**
     * Checks for a category-specific EULA, and if that doesn't exist,
     * checks for a settings level EULA
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     * @since  [v4.0]
     * @return string | false
     */
    public function getEula()
    {

        if (($this->model) && ($this->model->category)) {
            if (($this->model->category->eula_text) && ($this->model->category->use_default_eula === 0)) {
                return Helper::parseEscapedMarkedown($this->model->category->eula_text);
            } elseif ($this->model->category->use_default_eula === 1) {
                return Helper::parseEscapedMarkedown(Setting::getSettings()->default_eula_text);
            } else {

                return false;
            }
        }

        return false;
    }
    public function getComponentCost()
    {
        return (float) $this->components->sum('calculated_purchase_cost');
    }

    /**
     * -----------------------------------------------
     * BEGIN MUTATORS
     * -----------------------------------------------
     **/

    /**
     * Make sure the next_audit_date is formatted as Y-m-d.
     *
     * This is kind of dumb and confusing, since we already cast it that way AND it's a date field
     * in the database, but here we are.
     *
     * @param  $value
     * @return void
     */

    protected function nextAuditDate(): Attribute
    {
        return Attribute::make(
            get: fn($value) => $value ? Carbon::parse($value)->format('Y-m-d') : null,
            set: fn($value) => $value ? Carbon::parse($value)->format('Y-m-d') : null,
        );
    }

    protected function lastAuditDate(): Attribute
    {
        return Attribute::make(
            get: fn($value) => $value ? Carbon::parse($value)->format('Y-m-d H:i:s') : null,
            set: fn($value) => $value ? Carbon::parse($value)->format('Y-m-d H:i:s') : null,
        );
    }

    protected function lastCheckout(): Attribute
    {
        return Attribute::make(
            get: fn($value) => $value ? Carbon::parse($value)->format('Y-m-d H:i:s') : null,
            set: fn($value) => $value ? Carbon::parse($value)->format('Y-m-d H:i:s') : null,
        );
    }

    protected function lastCheckin(): Attribute
    {
        return Attribute::make(
            get: fn($value) => $value ? Carbon::parse($value)->format('Y-m-d H:i:s') : null,
            set: fn($value) => $value ? Carbon::parse($value)->format('Y-m-d H:i:s') : null,
        );
    }

    protected function assetEolDate(): Attribute
    {
        return Attribute::make(
            get: fn($value) => $value ? Carbon::parse($value)->format('Y-m-d') : null,
            set: fn($value) => $value ? Carbon::parse($value)->format('Y-m-d') : null,
        );
    }

    /**
     * This sets the requestable to a boolean 0 or 1. This accounts for forms or API calls that
     * explicitly pass the requestable field but it has a null or empty value.
     *
     * This will also correctly parse a 1/0 if "true"/"false" is passed.
     *
     * @param  $value
     * @return void
     */

    protected function requestable(): Attribute
    {
        return Attribute::make(
            get: fn($value) => (int) filter_var($value, FILTER_VALIDATE_BOOLEAN),
            set: fn($value) => (int) filter_var($value, FILTER_VALIDATE_BOOLEAN),
        );
    }


    /**
     * Run additional, advanced searches. Overrides advancedTextSearch
     * on the Searchable trait to also search assigned user, location,
     * and asset-to-asset checkouts.
     *
     * $outer carries the leftJoins (joins cannot live inside Eloquent
     * nested-where closures). $nested carries the orWhere clauses
     * that reference the joined columns, confining them inside the
     * trait's scope AND group so a multi-term search cannot escape
     * the surrounding FMCS CompanyableScope.
     *
     * @param  array<int, string>  $terms  The search terms
     */
    public function advancedTextSearch(Builder $outer, Builder $nested, array $terms): void
    {
        /**
         * Assigned user
         */
        $outer->leftJoin(
            'users as assets_users', function ($leftJoin) {
                $leftJoin->on('assets_users.id', '=', 'assets.assigned_to')
                    ->where('assets.assigned_type', '=', User::class);
            }
        );

        foreach ($terms as $term) {
            $nested
                ->orWhere('assets_users.first_name', 'LIKE', '%'.$term.'%')
                ->orWhere('assets_users.last_name', 'LIKE', '%'.$term.'%')
                ->orWhere('assets_users.display_name', 'LIKE', '%'.$term.'%')
                ->orWhere('assets_users.jobtitle', 'LIKE', '%'.$term.'%')
                ->orWhere('assets_users.username', 'LIKE', '%'.$term.'%')
                ->orWhere('assets_users.employee_num', 'LIKE', '%'.$term.'%')
                ->orWhereMultipleColumns(
                    [
                        'assets_users.first_name',
                        'assets_users.last_name',
                    ], $term
                )
                ->orWhereMultipleColumns(
                    [
                        'assets_users.last_name',
                        'assets_users.first_name',
                    ], $term
                );
        }

        /**
         * Assigned location
         */
        $outer->leftJoin(
            'locations as assets_locations', function ($leftJoin) {
                $leftJoin->on('assets_locations.id', '=', 'assets.assigned_to')
                    ->where('assets.assigned_type', '=', Location::class);
            }
        );

        foreach ($terms as $term) {
            $nested->orWhere('assets_locations.name', 'LIKE', '%'.$term.'%');
        }

        /**
         * Assigned assets
         */
        $outer->leftJoin(
            'assets as assigned_assets', function ($leftJoin) {
                $leftJoin->on('assigned_assets.id', '=', 'assets.assigned_to')
                    ->where('assets.assigned_type', '=', self::class);
            }
        );

        foreach ($terms as $term) {
            $nested->orWhere('assigned_assets.name', 'LIKE', '%'.$term.'%');
        }
    }

    public function calendarEventCompanyId(): ?int
    {
        return $this->company_id;
    }

    /**
     * Query builder scope for pending assets
     *
     * @param \Illuminate\Database\Query\Builder $query Query builder instance
     *
     * @return \Illuminate\Database\Query\Builder          Modified query builder
     */

    public function scopePending($query)
    {
        return $query->whereHas(
            'assetstatus',
            function ($query) {
                $query->where('deployable', '=', 0)
                    ->where('pending', '=', 1)
                    ->where('archived', '=', 0);
            }
        );
    }


    /**
     * Query builder scope for searching location
     *
     * @param \Illuminate\Database\Query\Builder $query Query builder instance
     *
     * @return \Illuminate\Database\Query\Builder          Modified query builder
     */

    public function scopeAssetsByLocation($query, $location)
    {
        return $query->where(
            function ($query) use ($location) {
                $query->whereHas(
                    'assignedTo',
                    function ($query) use ($location) {
                        $query->where(
                            [
                                ['users.location_id', '=', $location->id],
                                ['assets.assigned_type', '=', User::class],
                            ]
                        )->orWhere(
                                [
                                    ['locations.id', '=', $location->id],
                                    ['assets.assigned_type', '=', Location::class],
                                ]
                            )->orWhere(
                                [
                                    ['assets.rtd_location_id', '=', $location->id],
                                    ['assets.assigned_type', '=', self::class],
                                ]
                            );
                    }
                )->orWhere(
                        function ($query) use ($location) {
                            $query->where('assets.rtd_location_id', '=', $location->id);
                            $query->whereNull('assets.assigned_to');
                        }
                    );
            }
        );
    }


    /**
     * Query builder scope for RTD assets
     *
     * @param \Illuminate\Database\Query\Builder $query Query builder instance
     *
     * @return \Illuminate\Database\Query\Builder          Modified query builder
     */

    public function scopeRTD($query)
    {
        return $query->whereNull('assets.assigned_to')
            ->whereHas(
                'assetstatus',
                function ($query) {
                    $query->where('deployable', '=', 1)
                        ->where('pending', '=', 0)
                        ->where('archived', '=', 0);
                }
            );
    }

    /**
     * Query builder scope for Undeployable assets
     *
     * @param \Illuminate\Database\Query\Builder $query Query builder instance
     *
     * @return \Illuminate\Database\Query\Builder          Modified query builder
     */

    public function scopeUndeployable($query)
    {
        return $query->whereHas(
            'assetstatus',
            function ($query) {
                $query->where('deployable', '=', 0)
                    ->where('pending', '=', 0)
                    ->where('archived', '=', 0);
            }
        );
    }

    /**
     * Query builder scope for non-Archived assets
     *
     * @param \Illuminate\Database\Query\Builder $query Query builder instance
     *
     * @return \Illuminate\Database\Query\Builder          Modified query builder
     */

    public function scopeNotArchived($query)
    {
        return $query->whereHas(
            'assetstatus',
            function ($query) {
                $query->where('archived', '=', 0);
            }
        );
    }

    /**
     * Query builder scope for Assets that are due for auditing, based on the assets.next_audit_date
     * and settings.audit_warning_days.
     *
     * This is/will be used in the artisan command snipeit:upcoming-audits and also
     * for an upcoming API call for retrieving a report on assets that will need to be audited.
     *
     * Due for audit soon:
     * next_audit_date greater than or equal to now (must be in the future)
     * and (next_audit_date - threshold days) <= now ()
     *
     * Example:
     * next_audit_date = May 4, 2025
     * threshold for alerts = 30 days
     * now = May 4, 2019
     *
     * @author A. Gianotto <snipe@snipe.net>
     * @since  v4.6.16
     * @param  Setting $settings
     *
     * @return \Illuminate\Database\Query\Builder          Modified query builder
     */

    public function scopeDueForAudit($query, $settings)
    {
        $interval = (int) $settings->audit_warning_days ?? 0;
        $today = Carbon::now();
        $interval_date = $today->copy()->addDays($interval)->format('Y-m-d');

        return $query->whereNotNull('assets.next_audit_date')
            ->whereBetween('assets.next_audit_date', [$today->format('Y-m-d'), $interval_date])
            ->where('assets.archived', '=', 0)
            ->NotArchived();
    }

    /**
     * Query builder scope for Assets that are OVERDUE for auditing, based on the assets.next_audit_date
     * and settings.audit_warning_days. It checks to see if assets.next audit_date is before now
     *
     * This is/will be used in the artisan command snipeit:upcoming-audits and also
     * for an upcoming API call for retrieving a report on overdue assets.
     *
     * @author A. Gianotto <snipe@snipe.net>
     * @since  v4.6.16
     * @param  Setting $settings
     *
     * @return \Illuminate\Database\Query\Builder          Modified query builder
     */

    public function scopeOverdueForAudit($query)
    {
        return $query->whereNotNull('assets.next_audit_date')
            ->where('assets.next_audit_date', '<', Carbon::now()->format('Y-m-d'))
            ->where('assets.archived', '=', 0)
            ->NotArchived();
    }

    /**
     * Query builder scope for Assets that are due for auditing OR overdue, based on the assets.next_audit_date
     * and settings.audit_warning_days.
     *
     * This is/will be used in the artisan command snipeit:upcoming-audits and also
     * for an upcoming API call for retrieving a report on assets that will need to be audited.
     *
     * @author A. Gianotto <snipe@snipe.net>
     * @since  v4.6.16
     * @param  Setting $settings
     *
     * @return \Illuminate\Database\Query\Builder          Modified query builder
     */

    public function scopeDueOrOverdueForAudit($query, $settings)
    {

        return $query->where(
            function ($query) {
                $query->OverdueForAudit();
            }
        )->orWhere(
                function ($query) use ($settings) {
                    $query->DueForAudit($settings);
                }
            );
    }


    /**
     * Query builder scope for Assets that are DUE for checkin, based on the assets.expected_checkin
     * and settings.audit_warning_days. It checks to see if assets.expected_checkin is now
     *
     * @author A. Gianotto <snipe@snipe.net>
     * @since  v6.4.0
     * @return \Illuminate\Database\Query\Builder          Modified query builder
     */

    public function scopeDueForCheckin($query, $settings)
    {
        $interval = (int) $settings->due_checkin_days ?? 0;
        $today = Carbon::now();
        $interval_date = $today->copy()->addDays($interval)->format('Y-m-d');

        return $query->whereNotNull('assets.expected_checkin')
            ->whereBetween('assets.expected_checkin', [$today->format('Y-m-d'), $interval_date])
            ->where('assets.archived', '=', 0)
            ->whereNotNull('assets.assigned_to')
            ->NotArchived();
    }

    /**
     * Query builder scope for Assets that are overdue for checkin OR overdue
     *
     * @author A. Gianotto <snipe@snipe.net>
     * @since  v6.4.0
     * @return \Illuminate\Database\Query\Builder          Modified query builder
     */
    public function scopeOverdueForCheckin($query)
    {
        return $query->whereNotNull('assets.expected_checkin')
            ->where('assets.expected_checkin', '<', Carbon::now()->format('Y-m-d'))
            ->where('assets.archived', '=', 0)
            ->whereNotNull('assets.assigned_to')
            ->NotArchived();
    }

    /**
     * Query builder scope for Assets that are due for checkin OR overdue
     *
     * @author A. Gianotto <snipe@snipe.net>
     * @since  v6.4.0
     * @return \Illuminate\Database\Query\Builder          Modified query builder
     */
    public function scopeDueOrOverdueForCheckin($query, $settings)
    {
        return $query->where(
            function ($query) {
                $query->OverdueForCheckin();
            }
        )->orWhere(
                function ($query) use ($settings) {
                    $query->DueForCheckin($settings);
                }
            );
    }


    /**
     * Query builder scope for Archived assets counting
     *
     * This is primarily used for the tab counters so that IF the admin
     * has chosen to not display archived assets in their regular lists
     * and views, it will return the correct number.
     *
     * @param \Illuminate\Database\Query\Builder $query Query builder instance
     *
     * @return \Illuminate\Database\Query\Builder          Modified query builder
     */

    public function scopeAssetsForShow($query)
    {

        if (Setting::getSettings()->show_archived_in_list != 1) {
            return $query->whereHas(
                'assetstatus',
                function ($query) {
                    $query->where('archived', '=', 0);
                }
            );
        } else {
            return $query;
        }

    }

    /**
     * Query builder scope for Archived assets
     *
     * @param \Illuminate\Database\Query\Builder $query Query builder instance
     *
     * @return \Illuminate\Database\Query\Builder          Modified query builder
     */

    public function scopeArchived($query)
    {
        return $query->whereHas(
            'assetstatus',
            function ($query) {
                $query->where('deployable', '=', 0)
                    ->where('pending', '=', 0)
                    ->where('archived', '=', 1);
            }
        );
    }

    /**
     * Query builder scope for Deployed assets
     *
     * @param \Illuminate\Database\Query\Builder $query Query builder instance
     *
     * @return \Illuminate\Database\Query\Builder          Modified query builder
     */

    public function scopeDeployed($query)
    {
        return $query->where('assigned_to', '>', '0');
    }

    /**
     * Query builder scope for Requestable assets
     *
     * @param \Illuminate\Database\Query\Builder $query Query builder instance
     *
     * @return \Illuminate\Database\Query\Builder          Modified query builder
     */

    public function scopeRequestableAssets($query): Builder
    {
        $table = $query->getModel()->getTable();

        return Company::scopeCompanyables($query->where($table . '.requestable', '=', 1))
            ->whereHas(
                'assetstatus',
                function ($query) {
                    $query->where(
                        function ($query) {
                            $query->where('deployable', '=', 1)
                                ->where('archived', '=', 0); // you definitely can't request something that's archived
                        }
                    )->orWhere('pending', '=', 1); // we've decided that even though an asset may be 'pending', you can still request it
                }
            );
    }


    /**
     * scopeInModelList
     * Get all assets in the provided listing of model ids
     *
     * @param $query
     * @param array $modelIdListing
     *
     * @return  mixed
     * @author  Vincent Sposato <vincent.sposato@gmail.com>
     * @version v1.0
     */
    public function scopeInModelList($query, array $modelIdListing)
    {
        return $query->whereIn('assets.model_id', $modelIdListing);
    }

    /**
     * Query builder scope to get not-yet-accepted assets
     *
     * @param \Illuminate\Database\Query\Builder $query Query builder instance
     *
     * @return \Illuminate\Database\Query\Builder          Modified query builder
     */
    public function scopeNotYetAccepted($query)
    {
        return $query->where('accepted', '=', 'pending');
    }

    /**
     * Query builder scope to get rejected assets
     *
     * @param \Illuminate\Database\Query\Builder $query Query builder instance
     *
     * @return \Illuminate\Database\Query\Builder          Modified query builder
     */
    public function scopeRejected($query)
    {
        return $query->where('accepted', '=', 'rejected');
    }


    /**
     * Query builder scope to get accepted assets
     *
     * @param \Illuminate\Database\Query\Builder $query Query builder instance
     *
     * @return \Illuminate\Database\Query\Builder          Modified query builder
     */
    public function scopeAccepted($query)
    {
        return $query->where('accepted', '=', 'accepted');
    }

    /**
     * Query builder scope to search on text for complex Bootstrap Tables API.
     *
     * @param \Illuminate\Database\Query\Builder $query  Query builder instance
     * @param text                               $search Search term
     *
     * @return \Illuminate\Database\Query\Builder          Modified query builder
     */
    public function scopeAssignedSearch($query, $search)
    {
        $search = explode(' OR ', $search);

        return $query->leftJoin(
            'users as assets_users',
            function ($leftJoin) {
                $leftJoin->on('assets_users.id', '=', 'assets.assigned_to')
                    ->where('assets.assigned_type', '=', User::class);
            }
        )->leftJoin(
                'locations as assets_locations',
                function ($leftJoin) {
                    $leftJoin->on('assets_locations.id', '=', 'assets.assigned_to')
                        ->where('assets.assigned_type', '=', Location::class);
                }
            )->leftJoin(
                'assets as assigned_assets',
                function ($leftJoin) {
                    $leftJoin->on('assigned_assets.id', '=', 'assets.assigned_to')
                        ->where('assets.assigned_type', '=', self::class);
                }
            )->where(
                function ($query) use ($search) {
                    foreach ($search as $search) {
                        $query->whereHas(
                            'model',
                            function ($query) use ($search) {
                                $query->whereHas(
                                    'category',
                                    function ($query) use ($search) {
                                        $query->where(
                                            function ($query) use ($search) {
                                                $query->where('categories.name', 'LIKE', '%' . $search . '%')
                                                    ->orWhere('models.name', 'LIKE', '%' . $search . '%')
                                                    ->orWhere('models.model_number', 'LIKE', '%' . $search . '%');
                                            }
                                        );
                                    }
                                );
                            }
                        )->orWhereHas(
                                'model',
                                function ($query) use ($search) {
                                    $query->whereHas(
                                        'manufacturer',
                                        function ($query) use ($search) {
                                            $query->where(
                                                function ($query) use ($search) {
                                                    $query->where('manufacturers.name', 'LIKE', '%' . $search . '%');
                                                }
                                            );
                                        }
                                    );
                                }
                            )->orWhere(
                                function ($query) use ($search) {
                                    $query->where('assets_users.first_name', 'LIKE', '%' . $search . '%')
                                        ->orWhere('assets_users.last_name', 'LIKE', '%' . $search . '%')
                                        ->orWhere('assets_users.username', 'LIKE', '%' . $search . '%')
                                        ->orWhere('assets_users.jobtitle', 'LIKE', '%' . $search . '%')
                                        ->orWhereMultipleColumns(
                                            [
                                                'assets_users.first_name',
                                                'assets_users.last_name',
                                                'assets_users.jobtitle',
                                            ],
                                            $search
                                        )
                                        ->orWhere('assets_locations.name', 'LIKE', '%' . $search . '%')
                                        ->orWhere('assigned_assets.name', 'LIKE', '%' . $search . '%');
                                }
                            )->orWhere('assets.name', 'LIKE', '%' . $search . '%')
                            ->orWhere('assets.asset_tag', 'LIKE', '%' . $search . '%')
                            ->orWhere('assets.serial', 'LIKE', '%' . $search . '%')
                            ->orWhere('assets.order_number', 'LIKE', '%' . $search . '%')
                            ->orWhere('assets.notes', 'LIKE', '%' . $search . '%');
                    }

                }
            )->withTrashed()->whereNull('assets.deleted_at'); //workaround for laravel bug
    }

    /**
     * Query builder scope to search the department ID of users assigned to assets
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     * @since  [v5.0]
     * @return string | false
     *
     * @return \Illuminate\Database\Query\Builder Modified query builder
     */
    public function scopeCheckedOutToTargetInDepartment($query, $search)
    {
        return $query->leftJoin(
            'users as assets_dept_users',
            function ($leftJoin) {
                $leftJoin->on('assets_dept_users.id', '=', 'assets.assigned_to')
                    ->where('assets.assigned_type', '=', User::class);
            }
        )->where(
                function ($query) use ($search) {
                    $query->whereIn('assets_dept_users.department_id', $search);

                }
            )->withTrashed()->whereNull('assets.deleted_at'); //workaround for laravel bug
    }



    /**
     * Query builder scope to search on text filters for complex Bootstrap Tables API
     *
     * @param \Illuminate\Database\Query\Builder $query  Query builder instance
     * @param text                               $filters JSON array of search keys and terms
     *
     * @return \Illuminate\Database\Query\Builder          Modified query builder
     */
    public function applyLegacyFilters($query, $filter)
    {
        return $query->where(
            function ($query) use ($filter) {

                $query = Asset::scopeDateRangeFilter($query, 'purchase_date', 'purchase_date_start', 'purchase_date_end', $filter);
                $query = Asset::scopeDateRangeFilter($query, 'asset_eol_date', 'asset_eol_date_start', 'asset_eol_date_end', $filter);
                $query = Asset::scopeDateRangeFilter($query, 'assets.created_at', 'created_at_start', 'created_at_end', $filter);
                $query = Asset::scopeDateRangeFilter($query, 'assets.updated_at', 'updated_at_start', 'updated_at_end', $filter);

                foreach ($filter as $key => $search_val) {

                    $fieldname = str_replace('custom_fields.', '', $key);

                    $likeFields = [
                        'asset_tag' => 'assets.asset_tag',
                        'name' => 'assets.name',
                        'serial' => 'assets.serial',
                        'purchase_date' => 'assets.purchase_date',
                        'purchase_cost' => 'assets.purchase_cost',
                        'notes' => 'assets.notes',
                        'order_number' => 'assets.order_number',
                    ];

                    if (array_key_exists($fieldname, $likeFields)) {
                        $column = $likeFields[$fieldname];

                        $query->where(function ($query) use ($search_val, $column) {
                            if (is_array($search_val)) {
                                $query->whereIn($column, $search_val);
                            } else {
                                $query->where($column, 'LIKE', '%' . $search_val . '%');
                            }
                        });
                    }

                    if (isset($filter['purchase_date_start']) || isset($filter['purchase_date_end'])) {
                        $query->where(function ($query) use ($filter) {
                            if (isset($filter['purchase_date_start'])) {
                                $query->whereDate('assets.purchase_date', '>=', $filter['purchase_date_start']);
                            }
                            if (isset($filter['purchase_date_end'])) {
                                $query->whereDate('assets.purchase_date', '<=', $filter['purchase_date_end']);
                            }
                        });
                    }

                    if (isset($filter['eol_date_start']) || isset($filter['eol_date_end'])) {
                        $query->where(function ($query) use ($filter) {
                            if (isset($filter['eol_date_start'])) {
                                $query->whereDate('assets.purchase_date', '>=', $filter['eol_date_start']);
                            }
                            if (isset($filter['eol_date_end'])) {
                                $query->whereDate('assets.purchase_date', '<=', $filter['eol_date_end']);
                            }
                        });
                    }

                    // For the 'status_label' field
                    if ($fieldname == 'status_label') {
                        $query->where(function ($query) use ($search_val) {
                            if (is_array($search_val)) {
                                // Check if the array is empty
                                if (!empty($search_val)) {
                                    // Separate integers (IDs) and strings (names)
                                    $ids = array_filter($search_val, 'is_int');
                                    $names = array_filter($search_val, 'is_string');

                                    if ($ids || $names) {
                                        Asset::whereHasMatchItemArray($query, 'assetstatus', $ids, $names, 'status_labels.id', 'status_labels.name');
                                    }
                                }

                            } else {
                                // If $search_val is a single value
                                Asset::whereHasMatchSingleItem($query, 'assetstatus', $search_val, 'status_labels.id', 'status_labels.name');
                            }
                        });
                    }

                    // For the 'location' field
                    if ($fieldname == 'location') {
                        $query->where(function ($query) use ($search_val) {
                            if (is_array($search_val)) {
                                // Check if the array is empty
                                if (!empty($search_val)) {
                                    // Separate integers (IDs) and strings (names)
                                    $ids = array_filter($search_val, 'is_int');
                                    $names = array_filter($search_val, 'is_string');

                                    Asset::whereHasMatchItemArray($query, 'location', $ids, $names, 'locations.id', 'locations.name');

                                }

                            } else {
                                // If $search_val is a single value
                                Asset::whereHasMatchSingleItem($query, 'location', $search_val, 'locations.id', 'locations.name');
                            }
                        });
                    }

                    // For the 'rtd_location' field
                    if ($fieldname == 'rtd_location') {
                        $query->where(function ($query) use ($search_val) {
                            if (is_array($search_val)) {
                                // Check if the array is empty
                                if (!empty($search_val)) {
                                    // Separate integers (IDs) and strings
                                    $ids = array_filter($search_val, 'is_int'); // Get only integers (IDs)
                                    $names = array_diff($search_val, $ids); // Get only strings (names)
    
                                    Asset::whereHasMatchItemArray($query, 'defaultLoc', $ids, $names, 'locations.id', 'locations.name');

                                }
                            } else {
                                // If $search_val is a single value
                                Asset::whereHasMatchSingleItem($query, 'defaultLoc', $search_val, 'locations.id', 'locations.name');
                            }
                        });
                    }

                    // For the 'assigned_to' field
                    if ($fieldname == 'assigned_to') {
                        $query->where(function ($query) use ($search_val, $filter) {
                            // Support for 'type' filter (e.g. 'type' => User::class)
                            $requestedType = isset($filter['type']) ? $filter['type'] : null;

                            // Array input: should only support IDs, not names
                            if (is_array($search_val)) {
                                $idsByType = [];

                                foreach ($search_val as $item) {
                                    if (is_array($item) && isset($item['assigned_to'])) {
                                        $assignedType = isset($item['assignedType']) ? $item['assignedType'] : null;
                                        // Only support integer IDs in array
                                        if (is_int($item['assigned_to'])) {
                                            $type = $assignedType ?: $requestedType ?: null;
                                            $idsByType[$type ?? 'any'][] = $item['assigned_to'];
                                        } else {
                                            // If any string is in array, throw an UnexpectedValueException
                                            throw new UnexpectedValueException("You can't provide a string here only IDs");
                                        }
                                    } elseif (is_int($item)) {
                                        $type = $requestedType ?: null;
                                        $idsByType[$type ?? 'any'][] = $item;
                                    } else {
                                        // If any string is in array, throw an UnexpectedValueException
                                        throw new UnexpectedValueException("You can't provide a string here only IDs");
                                    }
                                }

                                // Build morph queries for each type
                                $query->where(function ($query) use ($idsByType) {
                                    foreach ($idsByType as $type => $ids) {
                                        if (empty($ids))
                                            continue;
                                        if ($type === User::class) {
                                            $query->orWhere(function ($q) use ($ids) {
                                                $q->where('assigned_type', User::class)
                                                    ->whereIn('assigned_to', $ids);
                                            });
                                        } elseif ($type === Location::class) {
                                            $query->orWhere(function ($q) use ($ids) {
                                                $q->where('assigned_type', Location::class)
                                                    ->whereIn('assigned_to', $ids);
                                            });
                                        } elseif ($type === Asset::class) {
                                            $query->orWhere(function ($q) use ($ids) {
                                                $q->where('assigned_type', Asset::class)
                                                    ->whereIn('assigned_to', $ids);
                                            });
                                        } elseif ($type === null || $type === 'any' || empty($type)) {
                                            $query->orWhereIn('assigned_to', $ids);
                                        } else {
                                            throw new UnexpectedValueException("You've provided an invalid type");
                                        }
                                    }
                                });

                            } else {
                                // Single value
                                if (is_int($search_val)) {
                                    // Use 'type' if set
                                    if ($requestedType) {
                                        $query->where('assigned_type', $requestedType)
                                            ->where('assigned_to', $search_val);
                                    } else {
                                        $query->where('assigned_to', $search_val);
                                    }
                                } elseif (is_string($search_val)) {
                                    if ($search_val === '') {
                                        // Empty string: return all, or all of type if set
                                        if ($requestedType) {
                                            $query->where('assigned_type', $requestedType);
                                        }
                                        // else: no extra where, returns all
                                    } else {
                                        // Name search: only supported for string values, not arrays
                                        $query->where(function ($q) use ($search_val, $requestedType) {
                                            // Only search specific type if requested
                                            $userCb = function ($uq) use ($search_val) {
                                                $uq->where(function ($uq2) use ($search_val) {
                                                    $uq2->where('first_name', 'LIKE', '%' . $search_val . '%')
                                                        ->orWhere('last_name', 'LIKE', '%' . $search_val . '%');
                                                });
                                            };
                                            $locationCb = function ($lq) use ($search_val) {
                                                $lq->where('name', 'LIKE', '%' . $search_val . '%');
                                            };
                                            $assetCb = function ($aq) use ($search_val) {
                                                $aq->where('name', 'LIKE', '%' . $search_val . '%');
                                            };

                                            if ($requestedType === User::class) {
                                                $q->whereHasMorph('assignedTo', [User::class], $userCb);
                                            } elseif ($requestedType === Location::class) {
                                                $q->whereHasMorph('assignedTo', [Location::class], $locationCb);
                                            } elseif ($requestedType === Asset::class) {
                                                $q->whereHasMorph('assignedTo', [Asset::class], $assetCb);
                                            } else {
                                                $q->whereHasMorph('assignedTo', [User::class], $userCb)
                                                    ->orWhereHasMorph('assignedTo', [Location::class], $locationCb)
                                                    ->orWhereHasMorph('assignedTo', [Asset::class], $assetCb);
                                            }
                                        });
                                    }
                                }
                            }
                        });
                    }
                    //dump($query->toRawSql());
    

                    if ($fieldname == 'jobtitle') {
                        $query->where(function ($query) use ($search_val) {
                            if (is_array($search_val)) {
                                $query->whereHasMorph(
                                    'assignedTo',
                                    [User::class],
                                    function ($query) use ($search_val) {
                                        $query->whereIn('users.jobtitle', $search_val);
                                    }
                                );
                            } else {
                                $query->whereHasMorph(
                                    'assignedTo',
                                    [User::class],
                                    function ($query) use ($search_val) {
                                        $query->where(function ($query) use ($search_val) {
                                            $query->where('users.jobtitle', 'LIKE', '%' . $search_val . '%');
                                        });
                                    }
                                );
                            }
                        });
                    }

                    if ($fieldname == 'manufacturer') {
                        $query->where(function ($query) use ($search_val) {
                            if (is_array($search_val)) {
                                // Check if the array is empty
                                if (!empty($search_val)) {
                                    // Separate integers (IDs) and strings (names)
                                    $ids = array_filter($search_val, 'is_int');
                                    $names = array_diff($search_val, $ids);

                                    if ($ids || $names) {
                                        $query->whereHas('model', function ($query) use ($ids, $names) {
                                            Asset::whereHasMatchItemArray($query, 'manufacturer', $ids, $names, 'manufacturers.id', 'manufacturers.name');
                                        });
                                    }
                                }
                            } else {
                                // If $search_val is a single value
                                $query->whereHas('model', function ($query) use ($search_val) {
                                    Asset::whereHasMatchSingleItem($query, 'manufacturer', $search_val, 'manufacturers.id', 'manufacturers.name');
                                });
                            }
                        });
                    }



                    if ($fieldname == 'category') {
                        $query->where(function ($query) use ($search_val) {
                            if (is_array($search_val)) {
                                // Check if the array is empty
                                if (!empty($search_val)) {
                                    // Separate integers (IDs) and strings (names)
                                    $ids = array_filter($search_val, 'is_int');
                                    $names = array_filter($search_val, 'is_string');

                                    $query->whereHas('model', function ($query) use ($ids, $names) {
                                        Asset::whereHasMatchItemArray($query, 'category', $ids, $names, 'categories.id', 'categories.name');
                                    });
                                }

                            } else {
                                // If $search_val is a single value
                                $query->whereHas('model', function ($query) use ($search_val) {
                                    Asset::whereHasMatchSingleItem($query, 'category', $search_val, 'categories.id', 'categories.name');
                                });
                            }
                        });
                    }

                    // For the 'model' field
                    if ($fieldname == 'model') {
                        $query->where(function ($query) use ($search_val) {
                            if (is_array($search_val)) {
                                // Check if the array is empty
                                if (!empty($search_val)) {
                                    // Separate integers (IDs) and strings (names)
                                    $ids = array_filter($search_val, fn($val) => is_numeric($val) && (int) $val == $val);
                                    $names = array_filter($search_val, fn($val) => is_string($val) && trim($val) !== '');

                                    Asset::whereHasMatchItemArray($query, 'model', $ids, $names, 'models.id', 'models.name');

                                }
                            } else {
                                Asset::whereHasMatchSingleItem($query, 'model', $search_val, 'models.id', 'models.name');
                            }
                        });
                    }


                    if ($fieldname == 'model_number') {
                        $query->where(
                            function ($query) use ($search_val) {
                                if (is_array($search_val)) {
                                    $query->whereHas(
                                        'model',
                                        function ($query) use ($search_val) {
                                            $query->whereIn('models.model_number', $search_val);
                                        }
                                    );
                                } else {
                                    $query->whereHas(
                                        'model',
                                        function ($query) use ($search_val) {
                                            $query->where('models.model_number', 'LIKE', '%' . $search_val . '%');
                                        }
                                    );
                                }
                            }
                        );
                    }

                    if ($fieldname == 'company') {
                        $query->where(function ($query) use ($search_val) {
                            if (is_array($search_val)) {
                                // Check if the array is empty
                                if (!empty($search_val)) {
                                    // Separate integers (IDs) and strings (names)
                                    $ids = array_filter($search_val, 'is_int');
                                    $names = array_filter($search_val, 'is_string');

                                    if ($ids || $names) {
                                        Asset::whereHasMatchItemArray($query, 'company', $ids, $names, 'companies.id', 'companies.name');
                                    }
                                }

                            } else {
                                // If $search_val is a single value
                                Asset::whereHasMatchSingleItem($query, 'company', $search_val, 'companies.id', 'companies.name');
                            }
                        });
                    }

                    if ($fieldname == 'supplier') {
                        $query->where(function ($query) use ($search_val) {
                            if (is_array($search_val)) {
                                // Check if the array is empty
                                if (!empty($search_val)) {
                                    // Separate integers (IDs) and strings (names)
                                    $ids = array_filter($search_val, 'is_int');
                                    $names = array_filter($search_val, 'is_string');

                                    if ($ids || $names) {
                                        Asset::whereHasMatchItemArray($query, 'supplier', $ids, $names, 'suppliers.id', 'suppliers.name');
                                    }
                                }

                            } else {
                                // If $search_val is a single value
                                Asset::whereHasMatchSingleItem($query, 'supplier', $search_val, 'suppliers.id', 'suppliers.name');
                            }
                        });
                    }


                    /**
                     * THIS CLUNKY BIT IS VERY IMPORTANT
                     *
                     * Although inelegant, this section matters a lot when querying against fields that do not
                     * exist on the asset table. There's probably a better way to do this moving forward, for
                     * example using the Schema:: methods to determine whether or not a column actually exists,
                     * or even just using the $searchableRelations variable earlier in this file.
                     *
                     * In short, this set of statements tells the query builder to ONLY query against an
                     * actual field that's being passed if it doesn't meet known relational fields. This
                     * allows us to query custom fields directly in the assets table
                     * (regardless of their name) and *skip* any fields that we already know can only be
                     * searched through relational searches that we do earlier in this method.
                     *
                     * For example, we do not store "location" as a field on the assets table, we store
                     * that relationship through location_id on the assets table, therefore querying
                     * assets.location would fail, as that field doesn't exist -- plus we're already searching
                     * against those relationships earlier in this method.
                     *
                     * - snipe
                     */

                    $relationalFields = [
                        'category',
                        'model',
                        'model_number',
                        'rtd_location',
                        'location',
                        'supplier',
                        'status_label',
                        'assigned_to',
                        'assigned_type',
                        'company',
                        'manufacturer',
                        'purchase_date_start',
                        'purchase_date_end',
                        'asset_eol_date_start',
                        'asset_eol_date_end',
                        'created_at_start',
                        'created_at_end',
                        'updated_at_start',
                        'updated_at_end',
                        'jobtitle'
                    ];
                    
                    if (!in_array($fieldname, $relationalFields)) {
                        $query->where(function ($query) use ($search_val, $fieldname) {
                            if (is_array($search_val)) {
                                $query->whereIn('assets.' . $fieldname, $search_val);
                            } else {
                                if(DB::getDriverName() === "sqlite") {
                                    // SQLite doesn't support REGEXP without an extionsion
                                    $query->where('assets.' . $fieldname, 'LIKE', '%' . $search_val . '%');
                                } else {
                                    $query->where('assets.' . $fieldname, 'REGEXP', $search_val);
                                }
                            }
                        });
                    }
                }
            }
        );
    }

    private function whereHasMatchSingleItem($query, $relation, $searchValue, $idColumn = 'id', $nameColumn = 'name')
    {
        if (is_int($searchValue)) {
            $query->whereHas($relation, function ($query) use ($idColumn, $searchValue) {
                $query->where($idColumn, $searchValue); // Filter by status label ID
            });
        } else if (is_string($searchValue)) {
            $query->whereHas($relation, function ($query) use ($nameColumn, $searchValue) {
                $query->where($nameColumn, 'LIKE', '%' . $searchValue . '%'); // Filter by status label name
            });
        }
        return $query;
    }

    private function whereHasMatchItemArray($query, $relation, $ids, $names, $idColumn = 'id', $nameColumn = 'name')
    {
        return $query->whereHas($relation, function ($q) use ($ids, $names, $idColumn, $nameColumn) {
            $q->where(function ($sub) use ($ids, $names, $idColumn, $nameColumn) {
                if (!empty($ids)) {
                    $sub->whereIn($idColumn, $ids);
                }
                if (!empty($names)) {
                    $sub->orWhereIn($nameColumn, $names);
                }
            });
        });
    }

    public function scopeByFilter($query, array $filters)
    {
        // Check if the filters are in Snipe-IT's original format (key => value)
        if ($this->isLegacyFilterFormat($filters)) {
            return $this->applyLegacyFilters($query, $filters);
        }
        return $this->filterService()->searchByFilter($query, $filters);
    }

    private function isLegacyFilterFormat($filters)
    {
        // Snipe-IT filters are simple key/value (not arrays with 'field')
        return !isset($filters[0]['field']);
    }

    /**
     * Query builder scope to order on model
     *
     * @param \Illuminate\Database\Query\Builder $query Query builder instance
     * @param text                               $order Order
     *
     * @return \Illuminate\Database\Query\Builder          Modified query builder
     */
    public function scopeOrderModels($query, $order)
    {
        return $query->join('models as asset_models', 'assets.model_id', '=', 'asset_models.id')->orderBy('asset_models.name', $order);
    }

    /**
     * Query builder scope to order on model number
     *
     * @param \Illuminate\Database\Query\Builder $query Query builder instance
     * @param text                               $order Order
     *
     * @return \Illuminate\Database\Query\Builder          Modified query builder
     */
    public function scopeOrderModelNumber($query, $order)
    {
        return $query->leftJoin('models as model_number_sort', 'assets.model_id', '=', 'model_number_sort.id')->orderBy('model_number_sort.model_number', $order);
    }


    /**
     * Query builder scope to order on created_by name
     *
     * @param \Illuminate\Database\Query\Builder $query Query builder instance
     * @param text                               $order Order
     *
     * @return \Illuminate\Database\Query\Builder          Modified query builder
     */
    public function scopeOrderByCreatedByName($query, $order)
    {
        return $query->leftJoin('users as admin_sort', 'assets.created_by', '=', 'admin_sort.id')->select('assets.*')->orderBy('admin_sort.first_name', $order)->orderBy('admin_sort.last_name', $order);
    }


    /**
     * Query builder scope to order on assigned user
     *
     * @param \Illuminate\Database\Query\Builder $query Query builder instance
     * @param text                               $order Order
     *
     * @return \Illuminate\Database\Query\Builder          Modified query builder
     */
    public function scopeOrderAssigned($query, $order)
    {
        return $query->leftJoin('users as users_sort', 'assets.assigned_to', '=', 'users_sort.id')->select('assets.*')->orderBy('users_sort.first_name', $order)->orderBy('users_sort.last_name', $order);
    }

    /**
     * Query builder scope to order on status
     *
     * @param \Illuminate\Database\Query\Builder $query Query builder instance
     * @param text                               $order Order
     *
     * @return \Illuminate\Database\Query\Builder          Modified query builder
     */
    public function scopeOrderStatus($query, $order)
    {
        return $query->join('status_labels as status_sort', 'assets.status_id', '=', 'status_sort.id')->orderBy('status_sort.name', $order);
    }

    /**
     * Query builder scope to order on company
     *
     * @param \Illuminate\Database\Query\Builder $query Query builder instance
     * @param text                               $order Order
     *
     * @return \Illuminate\Database\Query\Builder          Modified query builder
     */
    public function scopeOrderCompany($query, $order)
    {
        return $query->leftJoin('companies as company_sort', 'assets.company_id', '=', 'company_sort.id')->orderBy('company_sort.name', $order);
    }


    /**
     * Query builder scope to return results of a category
     *
     * @param \Illuminate\Database\Query\Builder $query Query builder instance
     * @param text                               $order Order
     *
     * @return \Illuminate\Database\Query\Builder          Modified query builder
     */
    public function scopeInCategory($query, $category_id)
    {
        return $query->join('models as category_models', 'assets.model_id', '=', 'category_models.id')
            ->join('categories', 'category_models.category_id', '=', 'categories.id')
            ->whereIn('category_models.category_id', (!is_array($category_id) ? explode(',', $category_id) : $category_id));
        //->whereIn('category_models.category_id', $category_id);
    }

    /**
     * Query builder scope to return results of a manufacturer
     *
     * @param \Illuminate\Database\Query\Builder $query Query builder instance
     * @param text                               $order Order
     *
     * @return \Illuminate\Database\Query\Builder          Modified query builder
     */
    public function scopeByManufacturer($query, $manufacturer_id)
    {
        return $query->join('models', 'assets.model_id', '=', 'models.id')
            ->join('manufacturers', 'models.manufacturer_id', '=', 'manufacturers.id')->whereIn('models.manufacturer_id', (!is_array($manufacturer_id) ? explode(',', $manufacturer_id) : $manufacturer_id));
    }



    /**
     * Query builder scope to order on category
     *
     * @param \Illuminate\Database\Query\Builder $query Query builder instance
     * @param text                               $order Order
     *
     * @return \Illuminate\Database\Query\Builder          Modified query builder
     */
    public function scopeOrderCategory($query, $order)
    {
        return $query->join('models as order_model_category', 'assets.model_id', '=', 'order_model_category.id')
            ->join('categories as category_order', 'order_model_category.category_id', '=', 'category_order.id')
            ->orderBy('category_order.name', $order);
    }


    /**
     * Query builder scope to order on manufacturer
     *
     * @param \Illuminate\Database\Query\Builder $query Query builder instance
     * @param text                               $order Order
     *
     * @return \Illuminate\Database\Query\Builder          Modified query builder
     */
    public function scopeOrderManufacturer($query, $order)
    {
        return $query->join('models as order_asset_model', 'assets.model_id', '=', 'order_asset_model.id')
            ->leftjoin('manufacturers as manufacturer_order', 'order_asset_model.manufacturer_id', '=', 'manufacturer_order.id')
            ->orderBy('manufacturer_order.name', $order);
    }

    /**
     * Query builder scope to order on location
     *
     * @param \Illuminate\Database\Query\Builder $query Query builder instance
     * @param text                               $order Order
     *
     * @return \Illuminate\Database\Query\Builder          Modified query builder
     */
    public function scopeOrderLocation($query, $order)
    {
        return $query->leftJoin('locations as asset_locations', 'asset_locations.id', '=', 'assets.location_id')->orderBy('asset_locations.name', $order);
    }

    /**
     * Query builder scope to order on default
     *
     * @param \Illuminate\Database\Query\Builder $query Query builder instance
     * @param text                               $order Order
     *
     * @return \Illuminate\Database\Query\Builder          Modified query builder
     */
    public function scopeOrderRtdLocation($query, $order)
    {
        return $query->leftJoin('locations as rtd_asset_locations', 'rtd_asset_locations.id', '=', 'assets.rtd_location_id')->orderBy('rtd_asset_locations.name', $order);
    }


    /**
     * Query builder scope to order on supplier name
     *
     * @param \Illuminate\Database\Query\Builder $query Query builder instance
     * @param text                               $order Order
     *
     * @return \Illuminate\Database\Query\Builder          Modified query builder
     */
    public function scopeOrderSupplier($query, $order)
    {
        return $query->leftJoin('suppliers as suppliers_assets', 'assets.supplier_id', '=', 'suppliers_assets.id')->orderBy('suppliers_assets.name', $order);
    }

    /**
     * Query builder scope to order on supplier name
     *
     * @param \Illuminate\Database\Query\Builder $query Query builder instance
     * @param text                               $order Order
     *
     * @return \Illuminate\Database\Query\Builder          Modified query builder
     */
    public function scopeOrderByJobTitle($query, $order)
    {
        return $query->leftJoin('users as users_sort', 'assets.assigned_to', '=', 'users_sort.id')->select('assets.*')->orderBy('users_sort.jobtitle', $order);
    }

    /**
     * Query builder scope to search on location ID
     *
     * @param \Illuminate\Database\Query\Builder $query  Query builder instance
     * @param text                               $search Search term
     *
     * @return \Illuminate\Database\Query\Builder          Modified query builder
     */
    public function scopeByLocationId($query, $search)
    {
        return $query->where(
            function ($query) use ($search) {
                $query->whereHas(
                    'location',
                    function ($query) use ($search) {
                        $query->where('locations.id', '=', $search);
                    }
                );
            }
        );

    }


    /**
     * Query builder scope to search on depreciation name
     *
     * @param \Illuminate\Database\Query\Builder $query  Query builder instance
     * @param text                               $search Search term
     *
     * @return \Illuminate\Database\Query\Builder          Modified query builder
     */
    public function scopeByDepreciationId($query, $search)
    {
        return $query->join('models', 'assets.model_id', '=', 'models.id')
            ->join('depreciations', 'models.depreciation_id', '=', 'depreciations.id')->where('models.depreciation_id', '=', $search);

    }

    public function calendarEventDefinitions(): array
    {
        // Most entries are marked all_day: true because they represent
        // date-only obligations (an audit due on 2026-09-15, an EOL
        // date, a warranty expiration). The mixed cast metadata on
        // Asset (next_audit_date is 'datetime:m-d-Y', expected_checkin
        // and last_checkout are 'datetime', asset_eol_date has no cast)
        // means cast-based auto-detection wouldn't catch them
        // uniformly, so the flag is explicit per entry.
        //
        // last_checkout is the one exception. Checkout happens at a
        // specific moment in time, so the calendar shows it at that
        // hour rather than as an all-day marker. The transformer's
        // isAllDayField() reads all_day directly from this array, so
        // flipping the flag here is all that's needed to switch the
        // rendered event's shape.
        return [
            [
                'field' => 'next_audit_date',
                'event_type' => 'asset.audit_due',
                'all_day' => true,
            ],
            [
                'field' => 'expected_checkin',
                'event_type' => 'asset.expected_checkin',
                'all_day' => true,
            ],
            [
                'field' => 'last_checkout',
                'event_type' => 'asset.checkout',
                'all_day' => false,
            ],
            [
                'field' => 'asset_eol_date',
                'event_type' => 'asset.eol',
                'all_day' => true,
            ],
            [
                'field' => 'warranty_expires',
                'event_type' => 'asset.warranty_expiration',
                'trigger_fields' => ['purchase_date', 'warranty_months'],
                'all_day' => true,
            ],
        ];
    }

    public function newEloquentBuilder($query): AssetQueryBuilder
    {
        return new AssetQueryBuilder($query);
    }

    protected function eolFormattedDate(): Attribute
    {
        return Attribute::make(
            get: fn (mixed $value, array $attributes) => $this->eolDate ? Helper::getFormattedDateObject($this->eolDate, 'date', false) : null,
        );
    }

    protected function eolDiffInDays(): Attribute
    {
        return Attribute::make(
            get: fn (mixed $value, array $attributes) => $this->eolDate ? round((Carbon::now()->diffInDays(Carbon::parse($this->eolDate), false, 1))) : null,
        );
    }

    protected function eolDiffForHumans(): Attribute
    {
        return Attribute::make(
            get: fn (mixed $value, array $attributes) => $this->eolDate ? Carbon::parse($this->eolDate)->diffForHumans() : null,
        );
    }

    protected function expectedCheckinFormattedDate(): Attribute
    {
        return Attribute::make(
            get: fn (mixed $value, array $attributes) => array_key_exists('expected_checkin', $attributes) ? Helper::getFormattedDateObject($attributes['expected_checkin'], 'datetime', false) : null,
        );
    }

    protected function expectedCheckinDiffForHumans(): Attribute
    {
        return Attribute::make(
            get: fn (mixed $value, array $attributes) => array_key_exists('expected_checkin', $attributes) ? Carbon::parse($this->expected_checkin)->diffForHumans() : null,
        );
    }

    public function isDeletable()
    {
        return Gate::allows('delete', $this) && ($this->deleted_at == '');
    }

    public function availableForCheckIn()
    {
        if ($this->assigned_to == '') {
            return false;
        }

        if ($this->deleted_at != '') {
            return true;
        }

        return $this->status
            && ($this->status->archived == '0')
            && ($this->status->deployable == '1');
    }

    public function accessories()
    {
        return $this->hasManyThrough(
            Accessory::class,
            AccessoryCheckout::class,
            'assigned_to',
            'id',
            'id',
            'accessory_id'
        )->where('assigned_type', self::class);
    }

    public function maintenances()
    {
        return $this->morphMany(Maintenance::class, 'item')->orderBy('created_at', 'desc');
    }

    public function eolProgressPercent(): float
    {
        if (! $this->purchase_date || ! $this->asset_eol_date) {
            return 0.0;
        }

        return $this->calculateProgressPercent(
            start: Carbon::parse($this->purchase_date),
            end: Carbon::parse($this->asset_eol_date),
        );
    }

    public function warrantyProgressPercent(): float
    {
        if (! $this->purchase_date || ! $this->warranty_expires) {
            return 0.0;
        }

        return $this->calculateProgressPercent(
            start: Carbon::parse($this->purchase_date),
            end: $this->warranty_expires,
        );
    }

    public function getAccessoryCost()
    {
        return (float) $this->accessories()
            ->get()
            ->sum(fn ($accessory) => (float) ($accessory->lastOrderDefaults()['unit_cost'] ?? 0));
    }

    public function journal()
    {
        return $this->assetlog()->where('action_type', '=', 'note added')->withTrashed();
    }

    public function hasOrphanedAssignment(): bool
    {
        return ($this->assigned_to && ! $this->assigned_type)
            || ($this->assigned_to && $this->assigned_type && ! $this->assignedTo);
    }

    /**
     * Query builder scope to filter by a date range on a given field
     *
     * @param \Illuminate\Database\Eloquent\Builder $query      Query builder instance
     * @param string                                $field      Database column name
     * @param string                                $startKey   Filter array key for start date
     * @param string                                $endKey     Filter array key for end date
     * @param array                                 $filter     Filter array
     *
     * @return \Illuminate\Database\Eloquent\Builder            Modified query builder
     */
    public function scopeDateRangeFilter($query, $field, $startKey, $endKey, $filters)
    {
        $start = null;
        $end = null;

        foreach ($filters as $filter) {
            if (!isset($filter['field'], $filter['value'])) {
                continue;
            }

            if ($filter['field'] === $startKey) {
                $start = $filter['value'];
            }

            if ($filter['field'] === $endKey) {
                $end = $filter['value'];
            }
        }

        if (!empty($start)) {
            $query->whereDate($field, '>=', $start);
        }

        if (!empty($end)) {
            $query->whereDate($field, '<=', $end);
        }

        return $query;
    }

}