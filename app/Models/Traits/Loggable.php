<?php

namespace App\Models\Traits;

use App\Enums\ActionType;
use App\Exceptions\MissingLogTarget;
use App\Models\Actionlog;
use App\Models\Asset;
use App\Models\Contracts\CompanyableChild;
use App\Models\Contracts\HasCustomFields;
use App\Models\Group;
use App\Models\License;
use App\Models\LicenseSeat;
use App\Models\Location;
use App\Models\Maintenance;
use App\Models\OrderItem;
use App\Models\SCIMGroup;
use App\Models\SCIMUser;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\AuditNotification;
use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Exception\ServerException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Osama\LaravelTeamsNotification\TeamsNotification;
use Throwable;

trait Loggable
{
    public const FIELD_CHANGE_MASK = '*************';

    // an attribute for setting whether or not the item was imported
    public ?bool $imported = false;

    /**
     * Lifecycle log written by the latest save, if any.
     */
    protected ?Actionlog $currentActionLog = null;

    protected ?OrderItem $order_item = null;

    /**
     * Per-request memoization slot for historyCount(). Declared on the
     * trait so Eloquent's attribute-magic path does not intercept
     * reads/writes to it as a dynamic attribute.
     */
    protected ?int $cachedHistoryCount = null;

    protected ?ActionType $action_type = null;

    protected ?string $log_note = null;

    protected ?Location $log_location = null;

    protected ?int $log_quantity = null;

    protected ?Model $log_target = null;

    protected ?string $log_filename = null;

    protected mixed $log_action_date = null;

    /** @var array<string, mixed> Originals that SoftDeletes syncs before the deleted event. */
    protected array $deletionLogOriginalValues = [];

    public function setOrderItem(?OrderItem $order_item): self
    {
        $this->order_item = $order_item;

        return $this;
    }

    /**
     * Canonical class name for an `action_logs.item_type` /
     * `action_logs.target_type` column. `SCIMUser` and `SCIMGroup`
     * are subclasses of `User` and `Group` that share the same
     * table and exist only to route SCIM library stuff. Logging
     * them as their SCIM subclass names leaves `action_logs` rows
     * the frontend cannot link and potentally missing data when
     * filtered by target_type User, etc. Normalize these so the stored
     * type is always the correct canonical model.
     */
    protected static function normalizeLoggableClass(mixed $modelOrClass): string
    {
        if ($modelOrClass === null) {
            return '';
        }

        $class = is_object($modelOrClass) ? $modelOrClass::class : (string) $modelOrClass;

        return match ($class) {
            SCIMUser::class => User::class,
            SCIMGroup::class => Group::class,
            default => $class,
        };
    }

    public static function bootLoggable(): void
    {
        self::saving(function (self $item): void {
            $item->validateLogTarget();
        });

        self::updating(function (self $item) {
            if (! $item->action_type) {
                \Log::debug('UPDATING! Because action_type was blank');
                $item->action_type = ActionType::Update;
            } else {
                \Log::debug('NOT updating because action_type is: '.$item->action_type->name);
            }
        });

        self::creating(function (self $item) {
            $item->action_type = ActionType::Create;
        });

        self::deleting(function (self $item) {
            if ($item->action_type === null) {
                $item->action_type = ActionType::Delete;
            }

            if (! $item->isForceDeleting()) {
                $column = $item->getDeletedAtColumn();
                $item->deletionLogOriginalValues[$column] = $item->getRawOriginal($column);
            }
        });

        self::restoring(function (self $item) {
            if ($item->action_type === null) {
                $item->action_type = ActionType::Restore;
            }
        });

        self::deleted(function (self $item) {
            $item->log_lifecycle_events();
        });

        self::saved(function (self $item) {
            $item->log_lifecycle_events();
        });
    }

    public function log_lifecycle_events(): void
    {
        $this->currentActionLog = null;
        if ($this->action_type === null) {
            return;
        }
        $this->validateLogTarget();

        if ($this->action_type === ActionType::Update && $this instanceof Asset
            && $this->isDirty(['assigned_to', 'last_checkout', 'checkout_counter', 'checkin_counter', 'requests_counter', 'deleted_at'])) {
            $this->resetLogHelpers();

            return;
        }

        $changed = $this->customizeLogMetadata($this->action_type, $this->get_changes());
        if ($changed === [] && $this->action_type === ActionType::Update) {
            $this->resetLogHelpers();

            return;
        }

        $log = $this->makeLifecycleLog($changed);
        if (! $log->logaction($this->action_type)) {
            throw new \RuntimeException('Could not save action log.');
        }
        $this->currentActionLog = $log;
        $this->resetLogHelpers();
    }

    /**
     * @param  array<string, mixed>  $changed
     */
    protected function makeLifecycleLog(array $changed): Actionlog
    {
        $logAction = new Actionlog;
        $logAction->item_type = self::normalizeLoggableClass($this);
        $logAction->item_id = $this->id;
        $logAction->action_date = $this->log_action_date ?? date('Y-m-d H:i:s');
        if (in_array($this->action_type, [ActionType::Checkout, ActionType::CheckinFrom, ActionType::Audit], true)) {
            $logAction = $this->determineLogItemType($logAction);
            $logAction->company_id = $this->resolveLoggableCompanyId();
        }
        $logAction->created_at = now();
        $logAction->created_by = auth()->id();
        $this->setLifecycleLogTarget($logAction);
        if ($this->log_note !== null || ! ($this instanceof Maintenance)) {
            $logAction->note = $this->log_note;
        }
        $logAction->filename = $this->log_filename;
        $location = $this->log_location;
        if ($location === null && $this->action_type === ActionType::Checkout) {
            $target = $this->log_target;
            $location = $target instanceof Location ? $target : $target?->getAttribute('location');
        }
        $logAction->location()->associate($location);
        // Fallback to the model's own created_by so seeder / artisan
        // paths (no authenticated user) still attribute the create log
        // to a real user. On web requests auth()->id() is always set,
        // so the fallback never engages there.
        if ($this->action_type === ActionType::Create) {
            $logAction->created_by = auth()->id() ?? $this->created_by;
        }
        if ($this->imported) {
            $logAction->setActionSource('importer');
        }
        $logAction->log_meta = json_encode($changed);

        $this->setLifecycleLogQuantity($logAction);

        return $logAction;
    }

    protected function setLifecycleLogTarget(Actionlog $logAction): void
    {
        if ($this->log_target !== null) {
            $logAction->target_type = self::normalizeLoggableClass($this->log_target);
            $logAction->target_id = $this->log_target->getKey();

            return;
        }
        if ($this instanceof User && $this->action_type !== ActionType::Create) {
            // Users are a weird exception where they target themselves on changes (but not on Create)
            $logAction->target()->associate($this);
        }
        if ($this instanceof Maintenance) {
            // a Maintenance action has a *real* target of whatever is being maintained (->item)
            $logAction->target()->associate($this->item);
            if (in_array($this->action_type, [ActionType::Create, ActionType::Delete], true)) {
                // Another oddity - actionlog 'note' apparently propagates the maintenance note on Create/Delete?
                $logAction->note = $this->notes;
            }
        }
    }

    protected function setLifecycleLogQuantity(Actionlog $logAction): void
    {
        // if we have an *explicitly* set Quantity, use that:
        if ($this->log_quantity !== null) {
            $logAction->quantity = $this->log_quantity;

            return;
        }
        if ($this->order_item) {
            $logAction->order_item_id = $this->order_item->id;
            $logAction->quantity = $this->order_item->qty;
            $this->order_item = null;
        } elseif ($this->action_type === ActionType::Create
            && array_key_exists('qty', $this->getAttributes())) {
            $logAction->quantity = (int) $this->getAttributes()['qty'];
        }
    }

    /**
     * @return list<string>
     */
    protected function maskedLogFields(): array
    {
        return [];
    }

    /**
     * @param  list<string>|null  $limit_keys
     * @return array<string, array{old: mixed, new: mixed}>
     */
    public function get_changes(?array $limit_keys = null): array
    {
        $masked_fields_hash = array_flip($this->maskedLogFields());
        $changed = [];

        $originalValues = $this->getLoggableOriginalValues($limit_keys);
        foreach ($originalValues as $key => $oldValue) {
            $newValue = $this->getAttributes()[$key];

            // special-case handling for 'permissions' key of Users
            if ($key === 'permissions' and $this instanceof User) {
                $permissionChanges = $this->getPermissionChanges($oldValue, $newValue);
                if ($permissionChanges !== null) {
                    $changed['permissions'] = $permissionChanges;
                }

                continue;
            }

            if (array_key_exists($key, $this->getAttributes()) && $oldValue != $this->getAttributes()[$key]) {
                if (array_key_exists($key, $masked_fields_hash)) {
                    // Do not store the hashed password (or any other 'masked' field) in changes
                    $changed[$key]['old'] = self::FIELD_CHANGE_MASK;
                    $changed[$key]['new'] = self::FIELD_CHANGE_MASK;
                } else {
                    $changed[$key]['old'] = $oldValue;
                    $changed[$key]['new'] = $newValue;
                }
            }
            // NOTE - if the attribute exists in $originalValues, but *not* in ->getAttributes(), it isn't added to $changed
        }

        return $changed;
    }

    /**
     * @param  list<string>|null  $limitKeys
     * @return array<string, mixed>
     */
    protected function getLoggableOriginalValues(?array $limitKeys): array
    {
        $originalValues = array_replace($this->getRawOriginal(), $this->deletionLogOriginalValues);

        if ($limitKeys) {
            // key limited at the *call site* - for checkin, checkout
            // - things where you want to limit the changeable fields
            $originalValues = array_intersect_key($originalValues, array_flip($limitKeys));
        }

        // Eloquent bumps updated_at automatically on every save. Drop it so timestamps
        // aren't part of the change the history shows.
        unset($originalValues[$this->getUpdatedAtColumn()]);

        return $originalValues;
    }

    /**
     * @return array{old: string|false, new: string|false}|null
     */
    protected function getPermissionChanges(?string $oldValue, ?string $newValue): ?array
    {
        // Compare decoded to avoid spurious diffs from key reordering or type coercion.
        $oldDecoded = json_decode($oldValue ?? '{}', true) ?: [];
        $newDecoded = json_decode($newValue ?? '{}', true) ?: [];
        if ($oldDecoded == $newDecoded) {
            return null;
        }

        // Only log the permission keys that actually changed.
        $diffOld = [];
        $diffNew = [];
        foreach (array_unique(array_merge(array_keys($oldDecoded), array_keys($newDecoded))) as $permKey) {
            $oldPerm = $oldDecoded[$permKey] ?? null;
            $newPerm = $newDecoded[$permKey] ?? null;
            $normalizedOld = $this->normalizePermissionForLog($oldPerm);
            $normalizedNew = $this->normalizePermissionForLog($newPerm);
            if ($normalizedOld !== $normalizedNew) {
                $diffOld[$permKey] = $oldPerm;
                $diffNew[$permKey] = $newPerm;
            }
        }

        if (! empty($diffOld) || ! empty($diffNew)) {
            return ['old' => json_encode($diffOld), 'new' => json_encode($diffNew)];
        }

        return null;
    }

    protected function normalizePermissionForLog(mixed $value): mixed
    {
        // null and "0" are both "inherit" — treat them as equivalent
        return in_array($value, [null, '0', 0], true) ? null : $value;
    }

    /**
     * @return MorphMany
     *
     * @since  [v3.4]
     *
     * @author Daniel Meltzer <dmeltzer.devel@gmail.com>
     */
    public function log()
    {
        return $this->morphMany(Actionlog::class, 'item');
    }

    /**
     * Item-side action log relation. Returns a MorphMany so dynamic
     * attribute access ($model->history) still works and Eloquent's
     * relation contract (eager loading, with() etc.) is preserved.
     *
     * The UI history tab wants rows where $this is EITHER item or
     * target (see historyIncludingAsTarget below). Callers who want
     * that composite view must use that method explicitly. GHSA-qgxp
     * was specifically about the composite view leaking cross-company
     * rows, so the target-side branch is kept gated inside that
     * builder-returning method and out of the Relation contract.
     */
    public function history()
    {
        return $this->morphMany(Actionlog::class, 'item');
    }

    /**
     * Builder for the history tab UI, which lists rows where $this is
     * EITHER item or target. Both branches are wrapped in a single
     * sub-group so the outer CompanyableScope AND clause wraps both
     * branches. Without that grouping the OR defeats operator
     * precedence and the target-side branch leaks cross-company rows
     * about shared users or shared locations.
     *
     * CompanyableScope on action_logs dispatches to
     * Actionlog::applyCrossCompanyScope, which already handles the
     * null-company-id case for safe global-config item_types
     * (AssetModel, Category, Statuslabel, etc.) through its
     * whereNull(company_id) AND item_type NOT IN tenant-scoped branch.
     * No manual withoutGlobalScope needed.
     */
    public function historyIncludingAsTarget()
    {
        $class = static::class;
        $id = $this->getKey();

        return Actionlog::where(function ($q) use ($class, $id) {
            $q->where(function ($item) use ($class, $id) {
                $item->where('item_type', $class)->where('item_id', $id);
            })->orWhere(function ($target) use ($class, $id) {
                $target->where('target_type', $class)->where('target_id', $id);
            });
        });
    }

    /**
     * Recent history entries for the Timeline blade component, with the
     * morph relations eager-loaded so rendering does not N+1 on the
     * item / target / asset-model lookups each presenter triggers.
     */
    public function recentHistory(int $limit = 8)
    {
        return $this->historyIncludingAsTarget()
            ->with([
                'item' => function ($morphTo) {
                    $morphTo->morphWith([
                        Asset::class => ['model'],
                        Maintenance::class => ['asset.model'],
                    ]);
                },
                'target' => function ($morphTo) {
                    $morphTo->morphWith([
                        Asset::class => ['model'],
                    ]);
                },
            ])
            ->latest()
            ->limit($limit)
            ->get();
    }

    /**
     * Total history-entry count, memoized per model instance so the
     * tab badge, the timeline's "+N more" footer, and anything else
     * that asks for this count share one SQL query per request.
     */
    public function historyCount(): int
    {
        if (! isset($this->cachedHistoryCount)) {
            $this->cachedHistoryCount = $this->historyIncludingAsTarget()->count();
        }

        return $this->cachedHistoryCount;
    }

    /**
     * How many history entries exist beyond the timeline's visible
     * `$limit` window, for the "+N more" footer link.
     */
    public function additionalHistoryCount(int $limit): int
    {
        return max(0, $this->historyCount() - $limit);
    }

    public function getHistory(Request $request)
    {
        $allowed_columns = [
            'id',
            'created_at',
            'target_id',
            'created_by',
            'accept_signature',
            'action_type',
            'note',
            'remote_ip',
            'user_agent',
            'target_type',
            'item_type',
            'action_source',
            'action_date',
        ];

        // Start with the polymorphic history relation so all filters and
        // ordering are applied to the same query instance.
        //
        // 'orderItem.order' eager-loaded because ActionlogsTransformer
        // renders order_number / purchase_order via the OrderItem line
        // to its parent Order. Without this the transformer fires an
        // N+1 subquery per row in the history tab.
        $history = $this->historyIncludingAsTarget()->with('orderItem.order');

        if ($request->filled('search')) {
            $history = $history->TextSearch(e($request->input('search')));
        }

        if ($request->filled('action_type')) {
            $history = $history->where('action_type', '=', $request->input('action_type'));
        }

        if ($request->filled('created_by')) {
            $history = $history->where('created_by', '=', $request->input('created_by'));
        }

        if ($request->filled('action_source')) {
            $history = $history->where('action_source', '=', $request->input('action_source'));
        }

        if ($request->filled('remote_ip')) {
            $history = $history->where('remote_ip', '=', $request->input('remote_ip'));
        }

        if ($request->filled('uploads')) {
            $history = $history->whereNotNull('filename');
        }

        $order = ($request->input('order') == 'asc') ? 'asc' : 'desc';

        switch ($request->input('sort')) {
            case 'created_by':
                $history = $history->OrderByCreatedBy($order);
                break;
            default:
                $sort = in_array($request->input('sort'), $allowed_columns) ? e($request->input('sort')) : 'action_logs.created_at';
                $history = $history->orderBy($sort, $order);
                break;
        }

        return $history->forApiHistory();

    }

    public function setImported(bool $bool): void
    {
        $this->imported = $bool;
    }

    /**
     * @author Daniel Meltzer <dmeltzer.devel@gmail.com>
     *
     * @since  [v3.4]
     *
     * @throws MissingLogTarget When the caller couldn't hand us a valid
     *                          target. Deliberately typed so callers wrapping
     *                          their work in a DB::transaction can catch it
     *                          specifically, roll the transaction back, and
     *                          return a proper 4xx response body instead of
     *                          letting an unhandled 500 leak into the caller.
     */
    public function logCheckout(?string $note, ?Model $target, mixed $action_date = null, int $quantity = 1): Actionlog
    {
        return $this->runTransitionalLogAction(ActionType::Checkout, function (self $item) use ($target, $note, $quantity, $action_date): void {
            $item->setLogTarget($target);
            $item->setLogNote($note);
            $item->setLogQuantity($quantity);
            $item->setLogActionDate($action_date);
        });
    }

    /**
     * Helper method to determine the log item type
     */
    private function determineLogItemType($log)
    {
        // We need to special case licenses because of license_seat vs license.  So much for clean polymorphism :
        if (static::class == LicenseSeat::class) {
            $log->item_type = License::class;
            $log->item_id = $this->license_id;
        } else {
            $log->item_type = self::normalizeLoggableClass($this);
            $log->item_id = $this->id;
        }

        return $log;
    }

    /**
     * Resolve the company_id that should be stamped on an action log entry.
     *
     * LicenseSeat does not carry a company_id directly — it belongs to a License,
     * so we fetch the parent license's company_id in that case.  All other models
     * that use the Loggable trait have a company_id column directly.
     */
    private function resolveLoggableCompanyId(): ?int
    {
        if (static::class === LicenseSeat::class) {
            return $this->license?->company_id;
        }

        if (isset($this->company_id)) {
            return $this->company_id;
        }

        // Companyable children (like Maintenance) inherit company visibility from parents.
        if ($this instanceof CompanyableChild) {
            foreach ((array) $this->getCompanyableParents() as $parentRelation) {
                $parent = $this->{$parentRelation} ?? null;

                if (isset($parent?->company_id)) {
                    return $parent->company_id;
                }
            }
        }

        return null;
    }

    /**
     * @author Daniel Meltzer <dmeltzer.devel@gmail.com>
     *
     * @since  [v3.4]
     */
    public function logCheckin(?Model $target, ?string $note, mixed $action_date = null): Actionlog
    {
        return $this->runTransitionalLogAction(ActionType::CheckinFrom, function (self $item) use ($target, $note, $action_date): void {
            $item->setLogTarget($target);
            $item->setLogNote($note);
            $item->setLogLocation(null);
            $item->setLogActionDate($action_date);
        });
    }

    /**
     * Logs a force checkin action for orphaned assignments.
     *
     * Force checkin only records an explicit action log entry and intentionally
     * skips checkin counters and changed-field metadata.
     *
     * @return Actionlog
     */
    public function logForceCheckin($note = null)
    {
        $log = new Actionlog;

        $log = $this->determineLogItemType($log);
        $log->location_id = null;
        $log->note = $note;
        $log->action_date = date('Y-m-d H:i:s');

        if (auth()->user()) {
            $log->created_by = auth()->id();
        }

        $log->logaction('force checkin');

        return $log;
    }

    /** @return array<string, mixed> */
    protected function customFieldValuesForLog(?Model $item, string $filter): array
    {
        if (! ($item instanceof HasCustomFields)) {
            return [];
        }

        $values = [];
        $attributes = $item->getAttributes();
        foreach ($item->custom_fieldset->fields ?? [] as $field) {
            if ($field->{$filter}) {
                $values[$field->db_column] = $attributes[$field->db_column] ?? null;
            }
        }

        return $values;
    }

    /**
     * @author A. Gianotto <snipe@snipe.net>
     *
     * @since  [v4.0]
     */
    public function logAudit(?string $note, ?int $location_id, ?string $filename = null): Actionlog
    {
        $location = Location::find($location_id);
        $log = $this->runTransitionalLogAction(ActionType::Audit, function ($item) use ($note, $location, $filename) {
            $item->setLogLocation($location);
            $item->setLogNote($note);
            $item->setLogFilename($filename);
        });

        $params = [
            'item' => $log->item,
            'filename' => $log->filename,
            'admin' => $log->adminuser,
            'location' => ($location) ? $location->name : '',
            'note' => $note,
        ];

        // TODO - this is weird. We should probably *not* do this here.
        if (Setting::getSettings()->webhook_selected === 'microsoft' && Str::contains(Setting::getSettings()->webhook_endpoint, 'workflows')) {

            $endpoint = Setting::getSettings()->webhook_endpoint;
            DB::afterCommit(function () use ($params, $endpoint) {
                try {
                    $message = AuditNotification::toMicrosoftTeams($params);
                    $notification = new TeamsNotification($endpoint);
                    $notification->success()->sendMessage($message[0], $message[1]);

                } catch (ConnectException $e) {
                    Log::warning('Teams webhook connection failed', [
                        'endpoint' => $endpoint,
                        'error' => $e->getMessage(),
                    ]);

                } catch (ServerException $e) {

                    Log::warning('Teams webhook server error', [
                        'endpoint' => $endpoint,
                        'status' => $e->getResponse()?->getStatusCode(),
                        'error' => $e->getMessage(),
                    ]);

                } catch (ClientException $e) {

                    Log::warning('Teams webhook client error', [
                        'endpoint' => $endpoint,
                        'status' => $e->getResponse()?->getStatusCode(),
                        'error' => $e->getMessage(),
                    ]);
                } catch (RequestException $e) {

                    Log::warning('Teams webhook request failure', [
                        'endpoint' => $endpoint,
                        'error' => $e->getMessage(),
                    ]);
                } catch (Throwable $e) {
                    Log::warning('Teams webhook failed unexpectedly', [
                        'endpoint' => $endpoint,
                        'exception' => get_class($e),
                        'error' => $e->getMessage(),
                    ]);
                }
            });
        } else {
            try {
                Setting::getSettings()->notify((new AuditNotification($params))->afterCommit());
            } catch (Throwable $e) {
                Log::warning('Audit webhook notification failed', [
                    'endpoint' => Setting::getSettings()->webhook_endpoint,
                    'channel' => Setting::getSettings()->webhook_selected,
                    'exception' => get_class($e),
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return $log;
    }

    /**
     * @author Daniel Meltzer <dmeltzer.devel@gmail.com>
     *
     * @since  [v3.4]
     *
     * @return Actionlog
     */
    public function logUpload($filename, $note)
    {
        $log = new Actionlog;
        if (static::class == LicenseSeat::class) {
            $log->item_type = License::class;
            $log->item_id = $this->license_id;
        } else {
            $log->item_type = self::normalizeLoggableClass($this);
            $log->item_id = $this->id;
        }
        $log->created_by = auth()->id();
        $log->note = $note;
        $log->target_id = null;
        $log->company_id = $this->resolveLoggableCompanyId();
        $log->created_at = now();
        $log->action_date = date('Y-m-d H:i:s');
        $log->filename = $filename;
        $log->logaction('uploaded');

        return $log;
    }

    /**
     * Get latest signature from a specific user
     *
     * This just makes the print view a bit cleaner
     * Returns the latest acceptance ActionLog that contains a signature
     * from $user or null if there is none
     *
     * @return null|Actionlog
     **/
    public function getLatestSignedAcceptance(User $user)
    {
        return $this->log->where('target_type', User::class)
            ->where('target_id', $user->id)
            ->where('action_type', 'accepted')
            ->where('accept_signature', '!=', null)
            ->sortByDesc('created_at')
            ->first();
    }

    protected function resetLogHelpers(): void
    {
        $this->order_item = null;
        $this->action_type = null;
        $this->log_note = null;
        $this->log_location = null;
        $this->log_quantity = null;
        $this->log_target = null;
        $this->log_filename = null;
        $this->log_action_date = null;
        $this->deletionLogOriginalValues = [];
    }

    protected function validateLogTarget(): void
    {
        $target = $this->log_target;
        if ($this->action_type === ActionType::Checkout && ($target === null || $target->getKey() === null)) {
            throw new MissingLogTarget('All checkout logs require a persisted target.');
        }
    }

    /** Select the action that the next save will log. */
    public function setLogActionType(ActionType $actionType): self
    {
        $currentAction = $this->action_type;
        if ($currentAction !== null && $currentAction !== ActionType::Update && $currentAction !== $actionType) {
            throw new \LogicException("Cannot perform {$actionType->name}; {$currentAction->name} is already pending.");
        }

        $this->action_type = $actionType;

        return $this;
    }

    public function setLogTarget(?Model $logTarget): self
    {
        $this->log_target = $logTarget;

        return $this;
    }

    public function setLogNote(?string $note): self
    {
        $this->log_note = $note;

        return $this;
    }

    public function setLogQuantity(?int $qty): self
    {
        $this->log_quantity = $qty;

        return $this;
    }

    public function setLogFilename(?string $filename): self
    {
        $this->log_filename = $filename;

        return $this;
    }

    public function setLogLocation(?Location $location): self
    {
        $this->log_location = $location;

        return $this;
    }

    public function setLogActionDate(mixed $actionDate): self
    {
        $this->log_action_date = $actionDate;

        return $this;
    }

    /**
     * @param  array<string, mixed>  $metadata
     * @return array<string, mixed>
     */
    protected function customizeLogMetadata(ActionType $action, array $metadata): array
    {
        $method = 'customize'.$action->name.'Metadata';

        return method_exists($this, $method) ? $this->{$method}($metadata) : $metadata;
    }

    /**
     * @param  array<string, mixed>  $metadata
     * @return array<string, mixed>
     */
    protected function customizeAuditMetadata(array $metadata): array
    {
        unset($metadata['last_audit_date']);
        $snapshot = $this->customFieldValuesForLog($this, 'display_audit');
        if ($snapshot !== []) {
            $metadata['_audit_snapshot'] = $snapshot;
        }

        return $metadata;
    }

    /**
     * @param  array<string, mixed>  $metadata
     * @return array<string, mixed>
     */
    protected function customizeCheckoutMetadata(array $metadata): array
    {
        return $this->filterCheckoutMetadata($metadata, 'display_checkout');
    }

    /**
     * @param  array<string, mixed>  $metadata
     * @return array<string, mixed>
     */
    protected function customizeCheckinFromMetadata(array $metadata): array
    {
        return $this->filterCheckoutMetadata($metadata, 'display_checkin');
    }

    /**
     * @param  array<string, mixed>  $metadata
     * @return array<string, mixed>
     */
    protected function filterCheckoutMetadata(array $metadata, string $customFieldFilter): array
    {
        $fields = array_merge(
            ['name', 'status_id', 'location_id', 'expected_checkin', 'requestable'],
            array_keys($this->customFieldValuesForLog($this, $customFieldFilter)),
        );

        $metadata = array_intersect_key($metadata, array_flip($fields));
        if ($this instanceof Asset && $this->log_action_date) {
            $actionDate = $this->fromDateTime($this->log_action_date);
            if (substr($actionDate, 0, 10) !== date('Y-m-d')) {
                $metadata['action_date'] = ['old' => date('Y-m-d H:i:s'), 'new' => $actionDate];
            }
        }

        return $metadata;
    }

    /** Return the checkout log produced by this instance's latest save. */
    public function getCheckoutLog(): ?Actionlog
    {
        $log = $this->currentActionLog;

        return $log !== null && in_array($log->action_type, [ActionType::Checkout, ActionType::Checkout->value], true)
            ? $log
            : null;
    }

    protected function savePendingLog(): bool
    {
        if ($this->isDirty()) {
            return $this->save();
        }

        $this->log_lifecycle_events();

        return true;
    }

    /**
     * @param  callable(self): void  $configure
     */
    protected function runTransitionalLogAction(ActionType $actionType, callable $configure): Actionlog
    {
        if ($this->getConnection()->transactionLevel() === 0) {
            $saved = $this;
            $log = $this->logAndSave($actionType, static function (self $item) use ($configure, &$saved): void {
                $saved = $item;
                $configure($item);
            });
            $this->setRawAttributes($saved->getAttributes(), true);
            $this->currentActionLog = $log;
            $this->resetLogHelpers();

            return $log;
        }

        $this->setLogActionType($actionType);
        try {
            $configure($this);
            if (! $this->savePendingLog()) {
                throw new \RuntimeException('Could not save the model.');
            }
            if ($this->currentActionLog === null) {
                throw new \RuntimeException('No action log was created.');
            }

            return $this->currentActionLog;
        } catch (Throwable $exception) {
            $this->currentActionLog = null;
            $this->resetLogHelpers();

            throw $exception;
        }
    }

    /**
     * @param  callable(self): void  $callback
     */
    public function logAndSave(ActionType $actionType, callable $callback): Actionlog
    {
        return $this->logAndPerform('save', $actionType, $callback);
    }

    /**
     * Configure changes on a freshly locked model, then perform persistence and
     * write its lifecycle log in the same transaction. The callback configures
     * changes; this method calls the selected persistence operation.
     * The original instance is not refreshed. An operation that produces no log throws.
     *
     * @param  callable(self): void  $callback
     */
    public function logAndPerform(string $persistence_method, ActionType $actionType, callable $callback): Actionlog
    {
        if (! in_array($persistence_method, ['save', 'delete', 'restore', 'forceDelete'], true)
            || ! method_exists($this, $persistence_method)) {
            throw new \InvalidArgumentException('Unsupported persistence method: '.$persistence_method);
        }

        $currentAction = $this->action_type;
        if ($currentAction !== null && $currentAction !== ActionType::Update && $currentAction !== $actionType) {
            throw new \LogicException("Cannot perform {$actionType->name}; {$currentAction->name} is already pending.");
        }
        $dirty = $this->getDirty();

        return $this->getConnection()->transaction(function () use ($persistence_method, $actionType, $callback, $dirty): Actionlog {
            $query = static::query();
            if ($persistence_method === 'restore') {
                $query->onlyTrashed();
            } elseif ($persistence_method === 'forceDelete') {
                $query->withTrashed();
            }
            $locked = $query->whereKey($this->getKey())->lockForUpdate()->firstOrFail();
            $locked->setRawAttributes(array_replace($locked->getAttributes(), $dirty));
            $locked->setLogActionType($actionType);
            $callback($locked);

            $persisted = $persistence_method === 'save'
                ? $locked->savePendingLog()
                : $locked->{$persistence_method}();
            if (! $persisted) {
                throw new \RuntimeException('Could not '.$persistence_method.' the model.');
            }
            if ($locked->currentActionLog === null) {
                throw new \RuntimeException('No action log was created.');
            }

            return $locked->currentActionLog;
        });
    }
}
