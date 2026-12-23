<?php

namespace App\Models;

use App\Enums\ActionSource;
use App\Enums\ActionType;
use App\Enums\FileStorage;
use App\Models\Builders\ActionlogQueryBuilder;
use App\Models\Contracts\CompanyableChild;
use App\Models\Traits\CompanyableTrait;
use App\Models\Traits\Searchable;
use App\Presenters\ActionlogPresenter;
use App\Presenters\Presentable;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Model for the Actionlog (the table that keeps a historical log of
 * checkouts, checkins, and updates).
 *
 * @version v1.0
 *
 * @mixin IdeHelperActionlog
 */
class Actionlog extends SnipeModel
{
    use CompanyableTrait;
    use HasFactory;

    // This is to manually set the source (via setActionSource()) for determineActionSource()
    protected ?string $source = null;

    /**
     * Action-source for every action_log written inside a
     * long-running operation (LDAP sync, sync-adapter pulls) that has
     * no HTTP context (`gui` / `api`) from and that kicks off many
     * observer-driven writes we can't see individually.
     */
    protected static ?string $ambientSource = null;

    /**
     * `user_agent` for every action_log written inside a
     * context where `request()->header('User-Agent')` would record
     * the wrong thing. The MCP middleware sets this to `Snipe-IT MCP`
     * so tool-driven writes show up as MCP activity instead of the
     * triggering HTTP client's UA. Sync-adapter pulls set it to the
     * adapter slug so "Sync Now" writes aren't attributed to the
     * admin's browser.
     */
    protected static ?string $ambientUserAgent = null;

    protected $with = ['adminuser'];

    /**
     * Process-wide cache for scalarCompanyItemTables().
     *
     * @var array<class-string, string>|null
     */
    private static ?array $scalarCompanyItemTablesCache = null;

    /**
     * Process-wide cache for companyableChildItemTables().
     *
     * @var array<class-string, string>|null
     */
    private static ?array $companyableChildItemTablesCache = null;

    /**
     * Mask the diff blob on read when it carries license-key values the
     * current user is not permitted to see.
     */
    protected function logMeta(): Attribute
    {
        return Attribute::get(function ($value) {
            if ($value === null || $value === '') {
                return $value;
            }

            // Decide mask status by item_type, not by whether $this->item
            // resolves to a License instance. CompanyableScope filters a
            // cross-tenant license to null, which would otherwise bypass
            // the mask via `null instanceof License === false` and return
            // the raw product-key diff. Fail-closed. When item_type says
            // License, apply the mask unless the viewer is explicitly
            // granted viewKeys on the underlying row.
            // GHSA-m955-p5pg-78mv.
            if ($this->item_type !== License::class) {
                return $value;
            }

            $license = License::withoutGlobalScopes()
                ->whereKey($this->item_id)
                ->first();

            if ($license && Gate::allows('viewKeys', $license)) {
                return $value;
            }

            $decoded = json_decode($value, true);
            if (! is_array($decoded) || ! isset($decoded['serial']) || ! is_array($decoded['serial'])) {
                return $value;
            }

            if (array_key_exists('old', $decoded['serial'])) {
                $decoded['serial']['old'] = License::PRODUCT_KEY_MASK;
            }
            if (array_key_exists('new', $decoded['serial'])) {
                $decoded['serial']['new'] = License::PRODUCT_KEY_MASK;
            }

            return json_encode($decoded);
        });
    }

    /**
     * All App\Models classes that use CompanyableTrait AND whose
     * underlying table has a scalar company_id column, mapped to the
     * owning table. The authoritative "is this item tenant-scoped via
     * a scalar column" signal is the trait plus the schema. Hardcoding
     * the list drifts (a new Companyable model is easy to add without
     * remembering to update action_logs scoping).
     *
     * Users use the trait too but have no company_id column (pivot-
     * scoped via company_user), so they fall out of this map by the
     * schema check. They are still tenant-scoped and handled in a
     * parallel branch of applyCrossCompanyScope.
     *
     * Cached process-wide: the set of Companyable models and their
     * schemas is stable within a request lifecycle.
     *
     * @return array<class-string, string>
     */
    public static function scalarCompanyItemTables(): array
    {
        if (self::$scalarCompanyItemTablesCache !== null) {
            return self::$scalarCompanyItemTablesCache;
        }

        $map = [];
        foreach (glob(app_path('Models/*.php')) ?: [] as $file) {
            $class = 'App\\Models\\'.basename($file, '.php');

            // Action logs don't log themselves, so self-reference is a
            // dead branch. Skipping keeps the subquery list tight.
            if ($class === self::class) {
                continue;
            }

            if (! class_exists($class) || ! is_subclass_of($class, Model::class)) {
                continue;
            }

            if ((new \ReflectionClass($class))->isAbstract()) {
                continue;
            }

            if (! in_array(CompanyableTrait::class, class_uses_recursive($class), true)) {
                continue;
            }

            /** @var Model $instance */
            $instance = app($class);
            $table = $instance->getTable();

            $hasCompanyColumn = static::$companyColumnCache[$table]
                ??= Schema::hasColumn($table, 'company_id');

            if (! $hasCompanyColumn) {
                continue;
            }

            $map[$class] = $table;
        }

        return self::$scalarCompanyItemTablesCache = $map;
    }

    /**
     * All App\Models classes that implement CompanyableChild. These are
     * tenant-scoped via a parent relation (Maintenance -> Asset,
     * LicenseSeat -> License, AccessoryCheckout -> Accessory, etc.) and
     * carry no `company_id` column of their own, so NULL-company
     * action_logs rows written for these item_types historically fell
     * into the "safe global config" branch of applyCrossCompanyScope
     * and leaked cross-tenant. GHSA-q97p-vcgp-rpf5.
     *
     * Cached process-wide: the CompanyableChild set is stable within a
     * request lifecycle.
     *
     * @return array<class-string, string>
     */
    public static function companyableChildItemTables(): array
    {
        if (self::$companyableChildItemTablesCache !== null) {
            return self::$companyableChildItemTablesCache;
        }

        $map = [];
        foreach (glob(app_path('Models/*.php')) ?: [] as $file) {
            $class = 'App\\Models\\'.basename($file, '.php');

            if ($class === self::class) {
                continue;
            }

            if (! class_exists($class) || ! is_subclass_of($class, Model::class)) {
                continue;
            }

            if ((new \ReflectionClass($class))->isAbstract()) {
                continue;
            }

            if (! is_subclass_of($class, CompanyableChild::class)) {
                continue;
            }

            /** @var Model $instance */
            $instance = app($class);
            $map[$class] = $instance->getTable();
        }

        return self::$companyableChildItemTablesCache = $map;
    }

    /**
     * Apply tenant scoping to an action_logs query for the given caller
     * company IDs. Delegated to from Company::scopeCompanyables so every
     * reader of the action_logs table (API, UI, MCP, importer) flows
     * through the same rule set.
     *
     * Covers GHSA-mch3-g6rh-gj22 (User-item PII),
     * GHSA-m955-p5pg-78mv (scalar-column tenant-scoped NULL-company
     * historical rows), and GHSA-q97p-vcgp-rpf5 (Company + CompanyableChild
     * types: Maintenance notes, LicenseSeat lifecycle, Company diffs).
     */
    public static function applyCrossCompanyScope(Builder $query, array $companyIds): Builder
    {
        $userClass = User::class;
        $scalarCompanyItems = self::scalarCompanyItemTables();
        $companyableChildItems = self::companyableChildItemTables();
        $allTenantScopedTypes = array_merge(
            array_keys($scalarCompanyItems),
            array_keys($companyableChildItems),
            [$userClass, Company::class],
        );

        return $query->where(function ($q) use ($companyIds, $allTenantScopedTypes): void {
            $q->whereIn('action_logs.company_id', $companyIds)
                ->orWhere(function ($null) use ($allTenantScopedTypes): void {
                    $null->whereNull('action_logs.company_id')
                        ->where(function ($check) use ($allTenantScopedTypes): void {
                            // Tenant-scoped items (User + every scalar-company
                            // model): row is visible iff the item is visible
                            // through its OWN scope. Delegating to the model's
                            // scoped query honors floater, scope_locations_fmcs,
                            // company_user pivot share, parent-company
                            // hierarchy, and anything else the item's scope
                            // adds in future without this helper needing to
                            // change.
                            foreach ($allTenantScopedTypes as $itemType) {
                                /** @var class-string<\Illuminate\Database\Eloquent\Model> $itemType */
                                $check->orWhere(function ($scoped) use ($itemType): void {
                                    $scoped->where('action_logs.item_type', $itemType)
                                        ->whereIn(
                                            'action_logs.item_id',
                                            $itemType::query()->select((new $itemType)->getKeyName())
                                        );
                                });
                            }

                            // Safe global config: item_types that are not
                            // tenant-scoped at all (Category / Manufacturer /
                            // Statuslabel / ... and null item_type).
                            $check->orWhere(function ($global) use ($allTenantScopedTypes): void {
                                $global->whereNull('action_logs.item_type')
                                    ->orWhereNotIn('action_logs.item_type', $allTenantScopedTypes);
                            });
                        });
                });
        });
    }

    protected $presenter = ActionlogPresenter::class;

    use Presentable;
    use SoftDeletes;

    protected $table = 'action_logs';

    public $timestamps = true;

    protected $fillable = [
        'created_at',
        'item_type',
        'created_by',
        'item_id',
        'action_type',
        'note',
        'order_item_id',
        'target_id',
        'target_type',
        'stored_eula',
    ];

    use Searchable;

    /**
     * Cache whether a model table has a company_id column.
     *
     * @var array<string, bool>
     */
    protected static array $companyColumnCache = [];

    /**
     * The attributes that should be included when searching the model.
     *
     * @var array
     */
    /*
     * 'log_meta' is intentionally not listed here. The column IS text-
     * searchable for every non-License row via advancedTextSearch() below,
     * which carries an explicit `item_type != License::class` guard. On
     * License rows log_meta carries the raw product-key diff and must
     * never be a search target, since the result-count differential
     * would otherwise be a timing oracle on the masked serial.
     * GHSA-68gh-qwvc-qccg.
     */
    protected $searchableAttributes = [
        'action_type',
        'note',
        'created_by',
        'remote_ip',
        'user_agent',
        'item_type',
        'target_type',
        'action_source',
        'created_at',
        'action_date',
    ];

    /**
     * The relations and their attributes that should be included when searching the model.
     *
     * @var array
     */
    protected $searchableRelations = [
        'company' => ['name'],
        'location' => ['name'],
        'adminuser' => ['first_name', 'last_name', 'username', 'email', 'employee_num'],
        'user' => ['first_name', 'last_name', 'username', 'email', 'employee_num'],
        // Free-text search on QuantityAdjust logs walks through the
        // OrderItem line to its parent Order so an order-number
        // string still finds the right log rows after the parent
        // action_logs.order_number column moved to Orders.
        'orderItem.order' => ['order_number'],
        'assets' => ['asset_tag', 'name', 'serial', 'notes', 'purchase_date'],
        'assets.model' => ['name', 'model_number', 'eol', 'notes'],
        'assets.model.category' => ['name', 'notes'],
        'assets.location' => ['name'],
        'assets.defaultLoc' => ['name'],
        'assets.model.manufacturer' => ['name', 'notes'],
        // 'serial' intentionally omitted: the activity-report search would
        // otherwise be a timing / result-count oracle on the real product
        // key for callers without licenses.keys. GHSA-68gh-qwvc-qccg.
        'licenses' => ['name', 'notes', 'license_email', 'license_name', 'purchase_order', 'purchase_date'],
        'licenses.category' => ['name', 'notes'],
        'licenses.supplier' => ['name'],
        // consumables / components / accessories no longer expose a
        // supplier() or purchase_date accessor on the parent — those
        // moved to the Orders / OrderItems polymorphic data model per
        // acquisition event. The "default_supplier" template lives on
        // defaultSupplier() and is safe to walk for search.
        'consumables' => ['name', 'notes', 'model_number', 'item_no'],
        'consumables.category' => ['name', 'notes'],
        'consumables.location' => ['name', 'notes'],
        'consumables.defaultSupplier' => ['name', 'notes'],
        'components' => ['name', 'notes'],
        'components.category' => ['name', 'notes'],
        'components.location' => ['name', 'notes'],
        'components.defaultSupplier' => ['name', 'notes'],
        'accessories' => ['name'],
        'accessories.category' => ['name'],
        'accessories.location' => ['name', 'notes'],
        'accessories.defaultSupplier' => ['name', 'notes'],
    ];

    /**
     * Advanced-search filterable fields for the activity report.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function filterableFields(): array
    {
        $typeOptions = array_map(
            fn (\App\Enums\ActivityItemType $case): array => [
                'value' => $case->value,
                'label' => $case->label(),
            ],
            \App\Enums\ActivityItemType::cases()
        );

        $actionTypeOptions = array_map(
            fn (\App\Enums\ActionType $case): array => [
                'value' => $case->value,
                'label' => ucwords($case->value),
            ],
            \App\Enums\ActionType::cases()
        );

        return [
            [
                'field' => 'item',
                'type' => 'enum',
                'options' => $typeOptions,
                'label' => trans('general.item_type_label'),
            ],
            [
                'field' => 'target',
                'type' => 'enum',
                'options' => $typeOptions,
                'label' => trans('general.target_type_label'),
            ],
            [
                'field' => 'action_type',
                'type' => 'enum',
                'column' => 'action_type',
                'options' => $actionTypeOptions,
                'label' => trans('general.action_type_label'),
            ],
            [
                'field' => 'action_source',
                'type' => 'enum',
                'column' => 'action_source',
                'options' => [
                    ['value' => 'gui', 'label' => 'GUI'],
                    ['value' => 'api', 'label' => 'API'],
                    ['value' => 'cli/unknown', 'label' => 'CLI'],
                ],
                'label' => trans('general.action_source'),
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
                'field' => 'action_date',
                'type' => 'date-range',
                'label' => trans('general.action_date'),
            ],
        ];
    }

    /**
     * Override hook from Searchable. The `item` and `target` filters
     * carry ActivityItemType short-name tokens from the modal widgets
     * (asset, accessory, user, ...). action_logs stores the FQCN,
     * so resolve each short name to its class string before the
     * whereIn against item_type / target_type.
     */
    protected function applyCustomFilter(\Illuminate\Database\Eloquent\Builder $query, string $filterKey, string $filterValue, string $boolean = 'and'): ?\Illuminate\Database\Eloquent\Builder
    {
        if ($filterKey !== 'item' && $filterKey !== 'target') {
            return null;
        }

        $tokens = array_values(array_filter(array_map('trim', explode(',', $filterValue)), 'strlen'));
        if ($tokens === []) {
            return null;
        }

        $classes = [];
        foreach ($tokens as $token) {
            $case = \App\Enums\ActivityItemType::tryFromAny($token);
            if ($case !== null) {
                $classes[] = $case->class();
            }
        }
        if ($classes === []) {
            return null;
        }

        $column = $filterKey === 'item' ? 'item_type' : 'target_type';
        $method = $boolean === 'or' ? 'orWhereIn' : 'whereIn';
        $query->{$method}('action_logs.'.$column, array_values(array_unique($classes)));

        return $query;
    }

    /**
     * Override from Builder to automatically add the company
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     *
     * @since  [v3.0]
     *
     * @return Relation
     */
    public static function boot()
    {
        parent::boot();
        static::creating(function (self $actionlog): void {
            // Only resolve company_id if it was never explicitly set by the caller.
            // Using array_key_exists on getRawOriginal() / getAttributes() lets us
            // distinguish "was set to null intentionally" from "was never set at all".
            if (! array_key_exists('company_id', $actionlog->getAttributes())) {
                $actionlog->company_id = static::resolveCompanyIdFromAttributes(
                    $actionlog->target_type,
                    $actionlog->target_id,
                    $actionlog->item_type,
                    $actionlog->item_id,
                );
            }

            if ($actionlog->action_date == '') {
                $actionlog->action_date = Carbon::now();
            }
        });
    }

    /**
     * Resolve the company_id for a new action log by querying the item model
     * directly, bypassing all global scopes to avoid FMCS filtering issues.
     *
     * We intentionally prefer the item (asset, license, etc.) over the target
     * (user, location) because FMCS visibility is based on who *owns* the item,
     * not who it was checked out to.  If the item has no company_id we fall back
     * to the target so that logs on unowned items still get a company stamp where
     * possible.
     *
     * This has to include an exception for the asset models table, since they are
     * not company-constrained (on purpose.)
     */
    protected static function resolveCompanyIdFromAttributes(
        ?string $targetType,
        ?int $targetId,
        ?string $itemType,
        ?int $itemId,
    ): ?int {
        // Prefer the item (the thing being acted upon) for FMCS ownership.
        $companyId = static::resolveCompanyIdFromModelClass($itemType, $itemId);

        if ($companyId !== null) {
            return $companyId;
        }

        // Fall back to target only when the item has no company_id.
        return static::resolveCompanyIdFromModelClass($targetType, $targetId);

    }

    /**
     * Resolve company_id from a model class and ID.
     *
     * Two paths:
     *
     * 1. The model's table has a scalar `company_id` column: read it directly.
     * 2. The model class IS `Company`: the row *is* the company, so `id` is
     *    the company_id. Without this branch Company action_logs stamp NULL
     *    and leak to every tenant via the "safe global config" fallback in
     *    applyCrossCompanyScope. GHSA-q97p-vcgp-rpf5.
     *
     * CompanyableChild models (Maintenance, LicenseSeat, AccessoryCheckout,
     * ...) intentionally return null here. Their tenant visibility is
     * inherited dynamically from the parent via CompanyableChildScope,
     * so a NULL-company action_log row follows the parent on transfer.
     * applyCrossCompanyScope handles those rows through the NULL-company
     * path by delegating to the child model's own scope. Stamping a
     * parent snapshot at write time would freeze the row to today's
     * owner and break inheritance after an asset transfer.
     */
    protected static function resolveCompanyIdFromModelClass(?string $modelClass, ?int $id): ?int
    {
        if (! $modelClass || ! $id || ! class_exists($modelClass) || ! is_subclass_of($modelClass, Model::class)) {
            return null;
        }

        if (is_subclass_of($modelClass, Company::class) || $modelClass === Company::class) {
            return Company::withoutGlobalScopes()
                ->whereKey($id)
                ->value('id');
        }

        /** @var Model $instance */
        $instance = app($modelClass);
        $table = $instance->getTable();

        $hasCompanyColumn = static::$companyColumnCache[$table]
            ??= Schema::hasColumn($table, 'company_id');

        if ($hasCompanyColumn) {
            return $modelClass::withoutGlobalScopes()
                ->whereKey($id)
                ->value('company_id');
        }

        return null;
    }

    /**
     * Establishes the actionlog -> item relationship
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     *
     * @since  [v3.0]
     *
     * @return MorphTo<Model, $this>
     */
    public function item(): MorphTo
    {
        return $this->morphTo('item')->withTrashed();
    }

    /**
     * Establishes the actionlog -> company relationship
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     *
     * @since  [v3.0]
     *
     * @return Relation
     */
    public function company()
    {
        return $this->hasMany(Company::class, 'id', 'company_id');
    }

    /**
     * Establishes the actionlog -> asset relationship
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     *
     * @since  [v3.0]
     *
     * @return Relation
     */
    public function assets()
    {
        return $this->hasMany(Asset::class, 'id', 'item_id');
    }

    /**
     * Establishes the actionlog -> license relationship
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     *
     * @since  [v3.0]
     *
     * @return Relation
     */
    public function licenses()
    {
        return $this->hasMany(License::class, 'id', 'item_id');
    }

    /**
     * Establishes the actionlog -> consumable relationship
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     *
     * @since  [v3.0]
     *
     * @return Relation
     */
    public function consumables()
    {
        return $this->hasMany(Consumable::class, 'id', 'item_id');
    }

    /**
     * Establishes the actionlog -> consumable relationship
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     *
     * @since  [v3.0]
     *
     * @return Relation
     */
    public function accessories()
    {
        return $this->hasMany(Accessory::class, 'id', 'item_id');
    }

    /**
     * Establishes the actionlog -> components relationship
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     *
     * @since  [v3.0]
     *
     * @return Relation
     */
    public function components()
    {
        return $this->hasMany(Component::class, 'id', 'item_id');
    }

    /**
     * Establishes the actionlog -> item type relationship
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     *
     * @since  [v3.0]
     *
     * @return Relation
     */
    public function itemType()
    {
        if ($this->item_type == AssetModel::class) {
            return 'model';
        }

        return camel_case(class_basename($this->item_type));
    }

    /**
     * Establishes the actionlog -> target type relationship
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     *
     * @since  [v3.0]
     *
     * @return Relation
     */
    public function targetType()
    {
        if ($this->target_type == User::class) {
            return 'user';
        }

        return camel_case(class_basename($this->target_type));
    }

    /**
     * Establishes the actionlog -> userlog relationship
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     *
     * @since  [v3.0]
     *
     * @return Relation
     */
    public function userlog()
    {
        return $this->target();
    }

    /**
     * Establishes the actionlog -> admin user relationship
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     *
     * @since  [v3.0]
     *
     * @return Relation
     */
    public function adminuser()
    {
        return $this->belongsTo(User::class, 'created_by')
            ->withTrashed();
    }

    /**
     * QuantityAdjust log rows carry the specific OrderItem line this
     * replenishment produced via the order_item_id column. The parent
     * Order (with order_number, purchase_order, supplier, currency,
     * purchase_date) is reachable via `$log->orderItem->order`.
     *
     * Points at order_items rather than orders because a single Order
     * deduped across staggered receipts carries multiple lines, and the
     * log entry has to identify the exact line for its event.
     */
    public function orderItem()
    {
        return $this->belongsTo(OrderItem::class, 'order_item_id');
    }

    /**
     * Establishes the actionlog -> user relationship
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     *
     * @since  [v3.0]
     *
     * @return Relation
     */
    public function user()
    {
        return $this->belongsTo(User::class, 'target_id')
            ->withTrashed();
    }

    /**
     * Establishes the actionlog -> target relationship
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     *
     * @since  [v3.0]
     *
     * @return MorphTo<Model, $this>
     */
    public function target(): MorphTo
    {
        return $this->morphTo('target')->withTrashed();
    }

    /**
     * Extend the Searchable trait to also LIKE-search across the
     * polymorphic target column. The trait's built-in
     * searchRelations walks $searchableRelations, all of which are
     * keyed on item_id (Actionlog::assets, ::users, ::licenses etc.
     * hasMany the related model where id = item_id). That misses
     * every log where the row's TARGET carries the identifier the
     * caller is searching for, notably component checkouts whose
     * item is the Component and whose target is the Asset it was
     * checked out to.
     *
     * Mirrors the trait's searchAssignedToRelation helper: iterate
     * the same three assignee morph types (User, Asset, Location)
     * and LIKE across each type's identifier columns.
     */
    public function advancedTextSearch(Builder $outer, Builder $nested, array $terms): void
    {
        // log_meta is a JSON diff blob that admins legitimately search
        // across (who changed status to Lost, when the seat count moved),
        // so dropping it from search entirely is too destructive. On
        // License rows the same column carries the raw product-key diff
        // though, so matching log_meta there turns the result count into
        // a timing oracle on the masked serial. Scope the LIKE to
        // item_type != License to keep the admin workflows while shutting
        // the oracle. GHSA-68gh-qwvc-qccg.
        $nested->orWhere(function (Builder $metaQuery) use ($terms): void {
            $metaQuery->where('action_logs.item_type', '!=', License::class)
                ->where(function (Builder $likeQuery) use ($terms): void {
                    foreach ($terms as $term) {
                        $likeQuery->orWhere('action_logs.log_meta', 'LIKE', '%'.$term.'%');
                    }
                });
        });

        $nested->orWhereHasMorph(
            'target',
            [User::class, Asset::class, Location::class],
            function (Builder $targetQuery, string $targetType) use ($terms): void {
                $columns = match ($targetType) {
                    User::class => ['first_name', 'last_name', 'username', 'email', 'employee_num'],
                    Asset::class => ['asset_tag', 'name', 'serial'],
                    Location::class => ['name'],
                    default => [],
                };

                if (empty($columns)) {
                    return;
                }

                $table = (new $targetType)->getTable();
                $firstConditionAdded = false;

                foreach ($columns as $column) {
                    foreach ($terms as $term) {
                        if (! $firstConditionAdded) {
                            $targetQuery->where($table.'.'.$column, 'LIKE', '%'.$term.'%');
                            $firstConditionAdded = true;

                            continue;
                        }

                        $targetQuery->orWhere($table.'.'.$column, 'LIKE', '%'.$term.'%');
                    }
                }

                // First+last concat so "John Smith" matches a
                // targeted user split across the two columns, same
                // treatment the trait applies for adminuser / user
                // relations and searchAssignedToRelation.
                if ($targetType === User::class) {
                    foreach ($terms as $term) {
                        $targetQuery->orWhereRaw(
                            $this->buildMultipleColumnSearch(['users.first_name', 'users.last_name']),
                            ["%{$term}%"]
                        );
                    }
                }
            }
        );
    }

    /**
     * Establishes the actionlog -> location relationship
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     *
     * @since  [v3.0]
     *
     * @return Relation
     */
    public function location()
    {
        return $this->belongsTo(Location::class, 'location_id')->withTrashed();
    }

    /**
     * Check if the file exists, and if it does, force a download
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     *
     * @since  [v3.0]
     *
     * @return string | false
     */
    public function get_src($type = 'assets', $fieldname = 'filename')
    {
        if ($this->filename != '') {
            $file = config('app.private_uploads').'/'.$type.'/'.$this->{$fieldname};

            return $file;
        }

        return false;
    }

    /**
     * Saves the log record with the action type
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     *
     * @since  [v3.0]
     *
     * @return bool
     */
    public function logaction(string|ActionType $actiontype)
    {
        if (is_string($actiontype)) {
            $actiontype = ActionType::from($actiontype);
        }
        $this->action_type = $actiontype->value;
        $this->remote_ip = request()->ip();
        // Ambient value wins over the triggering HTTP request's UA.
        // A sync-adapter "Sync Now" click would otherwise attribute
        // every write to the admin's browser, and MCP tool calls
        // would carry the MCP client's UA instead of a clear
        // "Snipe-IT MCP" marker. See withActionSource().
        $this->user_agent = self::$ambientUserAgent ?? request()->header('User-Agent');
        $this->action_source = $this->determineActionSource();

        if ($this->save()) {
            return true;
        } else {
            return false;
        }
    }

    /**
     * Calculate the number of days until the next audit
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     *
     * @since  [v4.0]
     *
     * @return int
     */
    public function daysUntilNextAudit($monthInterval = 12, $asset = null)
    {
        $now = Carbon::now();
        $last_audit_date = $this->created_at; // this is the action log's created at, not the asset itself
        $next_audit = $last_audit_date->addMonth((int) $monthInterval); // this actually *modifies* the $last_audit_date
        $next_audit_days = (int) round($now->diffInDays($next_audit, true));
        $override_default_next = $next_audit;

        // Override the default setting for interval if the asset has its own next audit date
        if (($asset) && ($asset->next_audit_date)) {
            $override_default_next = Carbon::parse($asset->next_audit_date);
            $next_audit_days = (int) round($override_default_next->diffInDays($now, true));
        }

        // Show as negative number if the next audit date is before the audit date we're looking at
        if ($this->created_at->toDateString() > $override_default_next->toDateString()) {
            $next_audit_days = '-'.$next_audit_days;
        }

        return $next_audit_days;
    }

    /**
     * Calculate the date of the next audit
     *
     * @return Datetime | string
     *
     * @since  [v4.0]
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     */
    public function calcNextAuditDate($monthInterval = 12, $asset = null)
    {
        $last_audit_date = Carbon::parse($this->created_at);
        // If there is an asset-specific next date already given,
        if (($asset) && ($asset->next_audit_date)) {
            return Carbon::parse($asset->next_audit_date);
        }

        return Carbon::parse($last_audit_date)->addMonths($monthInterval)->toDateString();
    }

    /**
     * Determines what the type of request is so we can log it to the action_log
     *
     * @author A. Gianotto <snipe@snipe.net>
     *
     * @since  v6.3.0
     */
    /**
     * Run $callback with every action_log it writes stamped as $source.
     * Previous ambient value is restored on exit (including on
     * exception) so nested wraps don't leak out of their scope. Used by
     * LdapSync + the sync-adapter pull entry points + the MCP
     * middleware to attribute observer-driven writes to the owning
     * operation.
     *
     * Pass `$userAgent` to additionally override `action_logs.user_agent`
     * for every write inside the callback. Needed for GUI-triggered
     * sync runs where `request()->header('User-Agent')` would otherwise
     * record the admin's browser instead of the adapter, and for the
     * MCP server which wants every tool-driven write tagged as
     * `Snipe-IT MCP` regardless of the triggering HTTP client.
     */
    public static function withActionSource(ActionSource|string $source, callable $callback, ActionSource|string|null $userAgent = null): mixed
    {
        $sourceValue = $source instanceof ActionSource ? $source->value : $source;

        // Convenience: when the caller passes an ActionSource case
        // without an explicit userAgent override, fall back to the
        // enum's canonical label (Snipe-IT MCP, Snipe-IT LDAP sync,
        // etc.). HTTP-driven sources (Gui / Api / Cli) return null
        // from defaultUserAgent() so the real request header stays.
        $resolvedUserAgent = $userAgent instanceof ActionSource
            ? $userAgent->defaultUserAgent()
            : $userAgent;
        if ($resolvedUserAgent === null && $source instanceof ActionSource) {
            $resolvedUserAgent = $source->defaultUserAgent();
        }

        $previousSource = self::$ambientSource;
        $previousUserAgent = self::$ambientUserAgent;
        self::$ambientSource = $sourceValue;
        if ($resolvedUserAgent !== null) {
            self::$ambientUserAgent = $resolvedUserAgent;
        }
        try {
            return $callback();
        } finally {
            self::$ambientSource = $previousSource;
            self::$ambientUserAgent = $previousUserAgent;
        }
    }

    public function determineActionSource(): string
    {
        // Explicit per-log override, set via setActionSource() on the
        // Actionlog instance before save.
        if ($this->source) {
            return $this->source;
        }

        // Ambient source set by a surrounding withActionSource() wrap.
        // Catches observer-driven writes from LDAP sync and sync-adapter
        // pulls that we can't reach to tag individually.
        if (self::$ambientSource !== null) {
            return self::$ambientSource;
        }

        // This is an API call
        if (((request()->header('content-type') && (request()->header('accept')) == 'application/json'))
            && (starts_with(request()->header('authorization'), 'Bearer '))
        ) {
            return ActionSource::Api->value;
        }

        // This is probably NOT an API call
        if (request()->filled('_token')) {
            return ActionSource::Gui->value;
        }

        // We're not sure, probably cli
        return ActionSource::Cli->value;

    }

    /**
     * @author  Godfrey Martinez
     *
     * @since [v8.0.4]
     *
     * @return Actionlog
     */
    public function logUploadDelete($object, $filename)
    {
        $log = new Actionlog;
        $log->item_type = $object instanceof SnipeModel ? get_class($object) : $object;
        $log->item_id = $object->id;
        $log->created_by = auth()->id();
        $log->target_id = null;
        $log->filename = $filename;
        $log->created_at = date('Y-m-d H:i:s');
        $log->logaction('upload deleted');

        return $log;
    }

    public function uploads_file_url()
    {

        if (($this->action_type == 'accepted') || ($this->action_type == 'declined')) {
            return route('log.storedeula.download', ['filename' => $this->filename]);
        }

        $object = Str::snake(str_plural(str_replace("App\Models\\", '', $this->item_type)));

        if ($object == 'asset_models') {
            $object = 'models';
        }

        if ($this->action_type == 'audit') {
            $object = 'audits';
        }

        return route('ui.files.show', [
            'object_type' => $object,
            'id' => $this->item_id,
            'file_id' => $this->id,
        ]);

    }

    public function uploads_file_path()
    {

        if (($this->action_type == 'accepted') || ($this->action_type == 'declined')) {
            return FileStorage::EulaPdfs->privateStorageKey().$this->filename;
        }

        if ($this->action_type == 'audit') {
            return FileStorage::Audits->privateStorageKey().$this->filename;
        }

        $case = match ($this->item_type) {
            Accessory::class => FileStorage::Accessories,
            Asset::class => FileStorage::Assets,
            AssetModel::class => FileStorage::Models,
            Company::class => FileStorage::Companies,
            Consumable::class => FileStorage::Consumables,
            Department::class => FileStorage::Departments,
            Component::class => FileStorage::Components,
            License::class => FileStorage::Licenses,
            Location::class => FileStorage::Locations,
            Maintenance::class => FileStorage::Maintenances,
            Supplier::class => FileStorage::Suppliers,
            User::class => FileStorage::Users,
            default => null,
        };

        return $case ? $case->privateStorageKey().$this->filename : null;
    }

    // Manually sets $this->source for determineActionSource()
    public function setActionSource($source = null): void
    {
        $this->source = $source;
    }

    public function newEloquentBuilder($query): ActionlogQueryBuilder
    {
        return new ActionlogQueryBuilder($query);
    }
}
