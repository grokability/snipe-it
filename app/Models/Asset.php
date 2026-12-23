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
use App\Models\Traits\ValidatesImageColumn;
use App\Presenters\AssetPresenter;
use App\Presenters\Presentable;
use App\Services\ImageUploadService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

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
    use ValidatesImageColumn;

    protected $presenter = AssetPresenter::class;

    public static function allowedCheckoutTargetTypes(): array
    {
        return [User::class, Asset::class, Location::class];
    }

    // protected $with = ['model', 'adminuser', 'location', 'company'];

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
        'expected_checkin' => 'datetime',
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
     * left `0` behind (empty select2 → '' → integer-cast → 0), which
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
            get: fn ($value): ?int => ($value === null || (int) $value === 0) ? null : (int) $value,
            set: fn ($value): ?int => ($value === '' || $value === null || (int) $value === 0) ? null : (int) $value,
        );
    }

    /**
     * @return Attribute<int|null, int|null>
     */
    protected function companyId(): Attribute
    {
        return Attribute::make(
            get: fn ($value): ?int => ($value === null || (int) $value === 0) ? null : (int) $value,
            set: fn ($value): ?int => ($value === '' || $value === null || (int) $value === 0) ? null : (int) $value,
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
        'company_id' => ['nullable', 'integer', 'exists:companies,id', 'fmcs_company'],
        'warranty_months' => ['nullable', 'numeric', 'digits_between:0,240'],
        'last_checkout' => ['nullable', 'date_format:Y-m-d H:i:s'],
        'last_checkin' => ['nullable', 'date_format:Y-m-d H:i:s'],
        'expected_checkin' => ['nullable', 'date'],
        'last_audit_date' => ['nullable', 'date_format:Y-m-d H:i:s'],
        'next_audit_date' => ['nullable', 'date'],
        'location_id' => ['nullable', 'exists:locations,id', 'fmcs_location'],
        'rtd_location_id' => ['nullable', 'exists:locations,id', 'fmcs_location'],
        'purchase_date' => ['nullable', 'date', 'date_format:Y-m-d'],
        'serial' => ['nullable', 'string', 'unique_undeleted:assets,serial'],
        'purchase_cost' => ['nullable', 'numeric', 'gte:0', 'max:99999999999999999.99'],
        'supplier_id' => ['nullable', 'exists:suppliers,id'],
        'asset_eol_date' => ['nullable', 'date'],
        'eol_explicit' => ['nullable', 'boolean'],
        'byod' => ['nullable', 'boolean'],
        'order_number' => ['nullable', 'string', 'max:191'],
        'notes' => ['nullable', 'string', 'max:65535'],
        'assigned_to' => ['nullable', 'integer', 'required_with:assigned_type'],
        // in: list is injected dynamically in getRules() from
        // allowedCheckoutTargetTypes() so this rule can't drift from
        // the Checkoutable contract.
        'assigned_type' => ['nullable', 'required_with:assigned_to'],
        'requestable' => ['nullable', 'boolean'],
        'assigned_user' => ['integer', 'nullable', 'exists:users,id,deleted_at,NULL'],
        'assigned_location' => ['integer', 'nullable', 'exists:locations,id,deleted_at,NULL', 'fmcs_location'],
        'assigned_asset' => ['integer', 'nullable', 'exists:assets,id,deleted_at,NULL'],
    ];

    /**
     * The attributes that are mass assignable.
     *
     * `image` is fillable with the ValidatesImageColumn trait enforcing the invariant at setter / save / bulk-update.
     *
     * @var list<string>
     */
    protected $fillable = [
        'asset_tag',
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
        static::forceDeleted(function (Asset $asset): void {
            $asset->requests()->forceDelete();

            // Image + Files-tab attachments wipe on hard-delete only, so
            // a restored soft-deleted asset keeps its image and files.
            // Attachment action_log rows get soft-deleted (not
            // hard-deleted) so the audit trail of what was attached-
            // and-when survives even after the parent is gone.
            if ($asset->image) {
                try {
                    Storage::disk('public')->delete(FileStorage::Assets->publicPath().ImageUploadService::safeFilename($asset->image));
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

        static::softDeleted(function (Asset $asset): void {
            $asset->requests()->delete();
        });

        // When an asset moves between companies, its own calendar
        // events pick up the new company_id through the HasCalendarEvents
        // trait's updated hook, but child Maintenances resolve their
        // calendar_events company_id from the parent asset and would
        // otherwise keep the stale value until they themselves are
        // touched. Cascade the re-sync here so FMCS filtering stays
        // accurate on both the asset's and the maintenance's rows.
        static::updated(function (Asset $asset): void {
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
            $query->{$outerBoolean}(function ($nested) use ($modelFkColumn, $ids, $includeNull): void {
                if (! empty($ids)) {
                    $nested->whereIn('assets.model_id', function ($q) use ($modelFkColumn, $ids): void {
                        $q->from('models')
                            ->whereIn('models.'.$modelFkColumn, $ids)
                            ->select('models.id');
                    });
                }
                if ($includeNull) {
                    $nullMatcher = function ($q) use ($modelFkColumn): void {
                        $q->whereIn('assets.model_id', function ($sub) use ($modelFkColumn): void {
                            $sub->from('models')
                                ->whereNull('models.'.$modelFkColumn)
                                ->select('models.id');
                        })->orWhereNull('assets.model_id');
                    };
                    if (empty($ids)) {
                        $nullMatcher($nested);
                    } else {
                        $nested->orWhereIn('assets.model_id', function ($sub) use ($modelFkColumn): void {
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
            $query->{$outerBoolean}(function ($nested) use ($expr, $start, $end): void {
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
            $query->{$outerBoolean}(function ($nested) use ($countSubqueryBuilders, $filterKey, $gt, $lt): void {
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
            $query->{$outerBoolean}(function ($nested) use ($expr, $gt, $lt): void {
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
                $query->{$outerBoolean}(function ($nested): void {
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
            $query->{$outerBoolean}(function ($nested) use ($assignedType, $ids, $includeNull): void {
                if (! empty($ids)) {
                    $nested->where(function ($q) use ($assignedType, $ids): void {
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
        // Normalise to Y-m-d H:i:s so date-only strings ("2026-07-17") end
        // up as valid datetime values in the DB. On MariaDB the DATETIME
        // column would widen automatically, but SQLite (used in tests) is
        // dynamically typed and stores the raw string, which then fails
        // datetime BETWEEN comparisons in the DueForCheckin scope.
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
            fn (): bool => (string) $this->model?->require_serial === '1',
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
            get: fn (mixed $value, array $attributes): ?float => $this->warrantyExpires ? round((Carbon::now()->diffInDays($this->warrantyExpires))) : null,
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
            get: fn (mixed $value, array $attributes): ?float => $this->warrantyExpires ? round((Carbon::now()->diffInDays($this->warrantyExpires))) : null,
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
     * @return Attribute<string|null, never>
     */
    protected function eolFormattedDate(): Attribute
    {
        return Attribute::make(
            get: fn (mixed $value, array $attributes) => $this->eolDate ? Helper::getFormattedDateObject($this->eolDate, 'date', false) : null,
        );
    }

    /**
     * @return Attribute<float|null, never>
     */
    protected function eolDiffInDays(): Attribute
    {
        return Attribute::make(
            get: fn (mixed $value, array $attributes): ?float => $this->eolDate ? round((Carbon::now()->diffInDays(Carbon::parse($this->eolDate), false, 1))) : null,
        );

    }

    /**
     * @return Attribute<string|null, never>
     */
    protected function eolDiffForHumans(): Attribute
    {

        return Attribute::make(
            get: fn (mixed $value, array $attributes) => $this->eolDate ? Carbon::parse($this->eolDate)->diffForHumans() : null,
        );

    }

    /**
     * @return Attribute<string|null, never>
     */
    protected function expectedCheckinFormattedDate(): Attribute
    {
        return Attribute::make(
            get: fn (mixed $value, array $attributes) => array_key_exists('expected_checkin', $attributes) ? Helper::getFormattedDateObject($attributes['expected_checkin'], 'datetime', false) : null,
        );
    }

    /**
     * @return Attribute<string|null, never>
     */
    protected function expectedCheckinDiffForHumans(): Attribute
    {
        return Attribute::make(
            get: fn (mixed $value, array $attributes) => array_key_exists('expected_checkin', $attributes) ? Carbon::parse($this->expected_checkin)->diffForHumans() : null,
        );
    }

    public function isDeletable()
    {

        return Gate::allows('delete', $this)
            && ($this->deleted_at == '');
    }

    /**
     * Establishes the asset -> company relationship
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     *
     * @since  [v3.0]
     *
     * @return Relation
     */
    public function company()
    {
        return $this->belongsTo(Company::class, 'company_id');
    }

    /**
     * Determines if an asset is available for checkout.
     * This checks to see if it's checked out to an invalid (deleted) user
     * OR if the assigned_to and deleted_at fields on the asset are empty AND
     * that the status is deployable
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     *
     * @since  [v3.0]
     *
     * @return bool
     */
    public function availableForCheckout()
    {

        // This asset is not currently assigned to anyone and is not deleted...
        if ((! $this->assigned_to) && (! $this->deleted_at)) {

            // The asset status is not archived and is deployable
            if (($this->status) && ($this->status->archived == '0')
                && ($this->status->deployable == '1')
            ) {
                return true;

            }

            return false;
        }

        return false;
    }

    public function availableForCheckIn()
    {
        if ($this->assigned_to == '') {
            return false;
        }

        // Deleted assets that are still checked out should always allow checkin
        if ($this->deleted_at != '') {
            return true;
        }

        return $this->status
            && ($this->status->archived == '0')
            && ($this->status->deployable == '1');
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
     * @return bool
     *
     *@since  [v3.0]
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     */
    public function checkOut($target, $admin = null, $checkout_at = null, $expected_checkin = null, $note = null, $name = null, $location = null, bool $signInPlace = false)
    {
        if (! $target) {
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

        if ($this->isValid()) {
            $checkoutLog = $this->logCheckout($note, $target, $checkout_at);
            // Numeric-string ids are returned by User::getAuthIdentifier().
            if (is_numeric($admin)) {
                $checkedOutBy = User::findOrFail((int) $admin);
            } elseif ($admin instanceof User) {
                $checkedOutBy = $admin;
            } else {
                $checkedOutBy = auth()->user();
            }
            $event = (new CheckoutableCheckedOut($this, $target, $checkedOutBy, $note, 1, $signInPlace))
                ->setCheckoutlog($checkoutLog);
            $this->getConnection()->afterCommit(fn () => event($event));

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
     * checkin_counter is incremented while saving the locked asset.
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

        $this->expected_checkin = null;
        $this->last_checkin = $checkin_at;
        $this->assignedTo()->dissociate();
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

        // Accept string ids from auth()->id(), as checkOut() does.
        if (is_numeric($admin)) {
            $checkedInBy = User::findOrFail((int) $admin);
        } elseif ($admin instanceof User) {
            $checkedInBy = $admin;
        } else {
            $checkedInBy = auth()->user();
        }

        return $this->saveCheckin($target, $checkedInBy, $note, $checkin_at);
    }

    /**
     * Save a prepared asset check-in and its related changes together.
     */
    public function saveCheckin(?Model $target, User $actor, ?string $note, string $checkinAt): bool
    {
        if ($this->isInvalid()) {
            return false;
        }

        $save = function () use ($target, $actor, $note, $checkinAt): bool {
            $asset = self::withTrashed()->whereKey($this->id)->lockForUpdate()->firstOrFail();
            // Compare stored keys: the original assignee may no longer exist.
            if ($asset->assigned_to != $this->getRawOriginal('assigned_to')
                || $asset->assigned_type !== $this->getRawOriginal('assigned_type')) {
                return false;
            }
            $asset->setRawAttributes(array_replace($asset->getAttributes(), $this->getDirty()));
            $asset->assignedTo()->dissociate();
            $asset->licenseseats()->get()->each(fn ($seat) => $seat->update(['assigned_to' => null]));
            // Get all pending Acceptances for this asset and delete them
            CheckoutAcceptance::pending()
                ->whereHasMorph('checkoutable', [self::class], fn (Builder $query) => $query->whereKey($asset->id))
                ->get()->each(fn ($acceptance) => $acceptance->delete());

            $asset->checkin_counter++;
            $asset->logCheckin($target, $note, $checkinAt);
            // Update the location of any child assets
            // Child-asset location propagation only fires on a real
            // checkin so a status-only update on an already-checked-in
            // parent does not drag children to its rtd_location.
            self::where('assigned_type', self::class)->where('assigned_to', $asset->id)
                ->update(['location_id' => $asset->location_id]);
            $asset->getConnection()->afterCommit(fn () => event(new CheckoutableCheckedIn($asset, $target, $actor, $note, $checkinAt)));
            $this->setRawAttributes($asset->getAttributes(), true);
            $this->currentActionLog = $asset->currentActionLog;
            $this->resetLogHelpers();

            return true;
        };

        return $this->getConnection()->transactionLevel() > 0
            ? $save()
            : $this->getConnection()->transaction($save);
    }

    /**
     * Sets the detailedNameAttribute
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     *
     * @since  [v3.0]
     *
     * @return string
     */
    public function getDetailedNameAttribute()
    {
        if ($this->assignedto) {
            $user_name = $this->assignedto->present()->name();
        } else {
            $user_name = 'Unassigned';
        }

        return $this->asset_tag.' - '.$this->name.' ('.$user_name.') '.($this->model) ? $this->model->name : '';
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
     * Establishes the asset -> depreciation relationship
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     *
     * @since  [v3.0]
     *
     * @return Relation
     */
    public function depreciation()
    {
        return $this->hasOneThrough(Depreciation::class, AssetModel::class, 'id', 'id', 'model_id', 'depreciation_id');
    }

    /**
     * Get components assigned to this asset
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     *
     * @since  [v4.0]
     *
     * @return Relation
     */
    public function components()
    {
        return $this->belongsToMany('\App\Models\Component', 'components_assets', 'asset_id', 'component_id')
            ->withPivot('id', 'assigned_qty', 'created_at', 'note', 'created_by');
    }

    /**
     * Get depreciation attribute from associated asset model
     *
     * @todo Is this still needed?
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     *
     * @since  [v4.0]
     *
     * @return Relation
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
     *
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

    /**
     * Get the target this asset is checked out to
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     *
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
     *
     * @since  [v4.0]
     *
     * @return Relation
     */
    public function assignedAssets()
    {
        return $this->morphMany(self::class, 'assigned', 'assigned_type', 'assigned_to')->withTrashed();
    }

    /**
     * Establishes the accessory -> asset assignment relationship
     *
     * @author A. Gianotto <snipe@snipe.net>
     *
     * @since  [v3.0]
     *
     * @return Relation
     */
    public function assignedAccessories()
    {
        return $this->morphMany(AccessoryCheckout::class, 'assigned', 'assigned_type', 'assigned_to')->with('accessory');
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

    // {
    //     return $this->morphMany(AccessoryCheckout::class, 'assigned', 'assigned_type', 'assigned_to')->withTrashed();
    // }

    /**
     * Get the asset's location based on the assigned user
     *
     * @todo Refactor this if possible. It's awful.
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     *
     * @since  [v4.0]
     */
    public function assetLoc($iterations = 1, $first_asset = null): ?Location
    {
        if (! empty($this->assignedType())) {
            if ($this->assignedType() == self::ASSET) {
                if (! $first_asset) {
                    $first_asset = $this;
                }
                if ($iterations > 10) {
                    throw new \Exception('Asset assignment Loop for Asset ID: '.e($first_asset->id));
                }
                $assigned_to = self::find($this->assigned_to); // have to do this this way because otherwise it errors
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

                // this makes no sense
                return $this->defaultLoc;

            }

        }

        return $this->defaultLoc;
    }

    /**
     * Gets the lowercased name of the type of target the asset is assigned to
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     *
     * @since  [v4.0]
     *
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
     *
     * @since  [v6.1.0]
     *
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
     *
     * @since  [v2.0]
     *
     * @return Relation
     */
    public function defaultLoc()
    {
        return $this->belongsTo(Location::class, 'rtd_location_id');
    }

    /**
     * Get the image URL of the asset.
     *
     * Check first to see if there is a specific image uploaded to the asset,
     * and if not, check for an image uploaded to the asset model.
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     *
     * @since  [v2.0]
     *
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
     *
     * @since  [v2.0]
     *
     * @return Relation
     */
    public function assetlog()
    {
        return $this->hasMany(Actionlog::class, 'item_id')
            ->where('item_type', '=', self::class)
            ->orderBy('created_at', 'desc')
            ->withTrashed();
    }

    /**
     * Get the list of checkouts for this asset
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     *
     * @since  [v2.0]
     *
     * @return Relation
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
     *
     * @since  [v2.0]
     *
     * @return Relation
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
     *
     * @since  [v2.0]
     *
     * @return Relation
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
     *
     * @since  [v2.0]
     *
     * @return Relation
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
     *
     * @since  1.0
     *
     * @return Relation
     */
    public function maintenances()
    {
        return $this->morphMany(Maintenance::class, 'item')
            ->orderBy('created_at', 'desc');
    }

    /**
     * Establishes the asset -> status relationship
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     *
     * @since  [v1.0]
     *
     * @return Relation
     */
    public function status()
    {
        return $this->belongsTo(Statuslabel::class, 'status_id');
    }

    /**
     * Establishes the asset -> model relationship
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     *
     * @since  [v1.0]
     *
     * @return BelongsTo<AssetModel, $this>
     */
    public function model(): BelongsTo
    {
        return $this->belongsTo(AssetModel::class, 'model_id')->withTrashed();
    }

    /**
     * Return the assets with a warranty expiring within x days
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     *
     * @since  [v2.0]
     *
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
            ->chunkById(500, function ($chunk) use ($expired_warranties, $now, $end): void {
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
     *
     * @since  [v4.0]
     *
     * @return Relation
     */
    public function licenses()
    {
        return $this->belongsToMany(License::class, 'license_seats', 'asset_id', 'license_id')->withPivot('notes', 'created_at', 'created_by');
    }

    /**
     * Establishes the asset -> license seats relationship
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     *
     * @since  [v4.0]
     *
     * @return Relation
     */
    public function licenseseats()
    {
        return $this->hasMany(LicenseSeat::class, 'asset_id');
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
     *
     * @since  [v2.0]
     *
     * @return Relation
     */
    public function supplier()
    {
        return $this->belongsTo(Supplier::class, 'supplier_id');
    }

    /**
     * Establishes the asset -> location relationship
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     *
     * @since  [v2.0]
     *
     * @return Relation
     */
    public function location()
    {
        return $this->belongsTo(Location::class, 'location_id');
    }

    /**
     * Get the next autoincremented asset tag
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     *
     * @since  [v4.0]
     *
     * @return string | false
     */
    public static function autoincrement_asset(int $additional_increment = 0)
    {
        $settings = Setting::getSettings();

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
     *
     * @since  [v4.0]
     *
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
     *
     * @since  [v4.0]
     *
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
     *
     * @since  [v4.0]
     *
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
     *
     * @since  [v4.0]
     *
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
     *
     * @since  [v6.4.1]
     *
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

    public function getComponentCost()
    {
        return (float) $this->components->sum('calculated_purchase_cost');
    }

    /**
     * Return EOL progress percentage (0-100), based on elapsed months since
     * purchase date over the configured EOL window.
     */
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

    /**
     * Return warranty progress percentage (0-100), based on elapsed months
     * since purchase date over the warranty window.
     */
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
        // purchase_cost no longer lives on the accessories parent —
        // per-unit cost is on the last OrderItem's price, with the
        // parent's default_purchase_cost as fallback. lastOrderDefaults()
        // encapsulates that fallback ladder.
        return (float) $this->accessories()
            ->get()
            ->sum(fn ($accessory): float => (float) ($accessory->lastOrderDefaults()['unit_cost'] ?? 0));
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
     * @return Attribute<string|null, string|null>
     */
    protected function nextAuditDate(): Attribute
    {
        return Attribute::make(
            get: fn ($value) => $value ? Carbon::parse($value)->format('Y-m-d') : null,
            set: fn ($value) => $value ? Carbon::parse($value)->format('Y-m-d') : null,
        );
    }

    /**
     * @return Attribute<string|null, string|null>
     */
    protected function lastAuditDate(): Attribute
    {
        return Attribute::make(
            get: fn ($value) => $value ? Carbon::parse($value)->format('Y-m-d H:i:s') : null,
            set: fn ($value) => $value ? Carbon::parse($value)->format('Y-m-d H:i:s') : null,
        );
    }

    /**
     * @return Attribute<string|null, string|null>
     */
    protected function lastCheckout(): Attribute
    {
        return Attribute::make(
            get: fn ($value) => $value ? Carbon::parse($value)->format('Y-m-d H:i:s') : null,
            set: fn ($value) => $value ? Carbon::parse($value)->format('Y-m-d H:i:s') : null,
        );
    }

    /**
     * @return Attribute<string|null, string|null>
     */
    protected function lastCheckin(): Attribute
    {
        return Attribute::make(
            get: fn ($value) => $value ? Carbon::parse($value)->format('Y-m-d H:i:s') : null,
            set: fn ($value) => $value ? Carbon::parse($value)->format('Y-m-d H:i:s') : null,
        );
    }

    /**
     * @return Attribute<string|null, string|null>
     */
    protected function assetEolDate(): Attribute
    {
        return Attribute::make(
            get: fn ($value) => $value ? Carbon::parse($value)->format('Y-m-d') : null,
            set: fn ($value) => $value ? Carbon::parse($value)->format('Y-m-d') : null,
        );
    }

    /**
     * This sets the requestable to a boolean 0 or 1. This accounts for forms or API calls that
     * explicitly pass the requestable field but it has a null or empty value.
     *
     * This will also correctly parse a 1/0 if "true"/"false" is passed.
     *
     * @param  $value
     * @return Attribute<int, mixed>
     */
    protected function requestable(): Attribute
    {
        return Attribute::make(
            get: fn ($value): int => (int) filter_var($value, FILTER_VALIDATE_BOOLEAN),
            set: fn ($value): int => (int) filter_var($value, FILTER_VALIDATE_BOOLEAN),
        );
    }

    public function journal()
    {
        return $this->assetlog()->where('action_type', '=', 'note added')
            ->withTrashed();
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
            'users as assets_users', function ($leftJoin): void {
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
            'locations as assets_locations', function ($leftJoin): void {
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
            'assets as assigned_assets', function ($leftJoin): void {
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

    /**
     * Determines if the asset has an orphaned assignment where the assigned target no longer exists.
     * This occurs when:
     * 1. assigned_to is set but assigned_type is missing/null
     * 2. assigned_to and assigned_type are both set, but the relationship cannot be resolved (target was hard-deleted)
     */
    public function hasOrphanedAssignment(): bool
    {
        return ($this->assigned_to && ! $this->assigned_type)
            || ($this->assigned_to && $this->assigned_type && ! $this->assignedTo);
    }
}
