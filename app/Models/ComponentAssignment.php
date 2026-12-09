<?php

namespace App\Models;

use App\Exceptions\CheckinNotAllowed;
use App\Models\Builders\ComponentAssignmentQueryBuilder;
use App\Models\Contracts\Checkoutable;
use App\Models\Traits\Searchable;
use App\Presenters\ComponentPresenter;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Watson\Validating\ValidatingTrait;

/**
 * Model for Accessories.
 *
 * @version v1.0
 *
 * @mixin IdeHelperComponentAssignment
 */
class ComponentAssignment extends Model implements Checkoutable
{
    use HasFactory;
    use Searchable;
    use ValidatingTrait;

    public static function allowedCheckoutTargetTypes(): array
    {
        return [Asset::class];
    }

    /**
     * Rule::in can't live in a property default (PHP forbids method
     * calls in property initializers), so the Checkoutable contract's
     * assigned_type whitelist gets spliced into $rules here.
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
        'assigned_type' => ['required'],
    ];

    protected $fillable = [
        'accessory_id',
        'assigned_to',
        'assigned_type',
        'note',
    ];

    protected $presenter = ComponentPresenter::class;

    protected $table = 'components_assets';

    /**
     * Establishes the accessory checkout -> accessory relationship
     *
     * @author [A. Kroeger]
     *
     * @since  [v7.0.9]
     *
     * @return Relation
     */
    public function component()
    {
        return $this->belongsTo(Component::class)->withTrashed();
    }

    public function components()
    {
        return $this->hasMany(Component::class, 'id', 'component_id')->withTrashed();
    }

    public function assets()
    {
        return $this->hasMany(Asset::class, 'id', 'asset_id')->withTrashed();
    }

    /**
     * Establishes the accessory checkout -> user relationship
     *
     * @author [A. Kroeger]
     *
     * @since  [v7.0.9]
     *
     * @return Relation
     */
    public function adminuser()
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function newEloquentBuilder($query): ComponentAssignmentQueryBuilder
    {
        return new ComponentAssignmentQueryBuilder($query);
    }

    /**
     * Check in $qty units of this pivot row. Wraps the
     * SELECT, validate, and UPDATE / DELETE in a single transaction
     * with lockForUpdate on the pivot row so two concurrent checkin
     * requests cannot both pass the "qty <= assigned_qty" validator
     * and both write the same remainder (which would show more units
     * returned in the audit trail than were checked out).
     *
     * @return array{remaining: int, asset_id: ?int}
     *
     * @throws CheckinNotAllowed
     */
    public static function checkIn(int $pivotId, int $qty): array
    {
        return DB::transaction(function () use ($pivotId, $qty) {
            // assigned_qty is not in $fillable, so write through the
            // raw query builder rather than $locked->update(['assigned_qty' => ...])
            // which would silently skip the mass-assignment.
            $locked = DB::table('components_assets')->where('id', $pivotId)->lockForUpdate()->first();
            if (!$locked) {
                throw new CheckinNotAllowed('No matching checkouts for that component join record');
            }

            $max = (int) $locked->assigned_qty;
            if ($qty < 1 || $qty > $max) {
                throw new CheckinNotAllowed('Checkin quantity must be between 1 and ' . $max, max: $max);
            }

            $remaining = $max - $qty;
            if ($remaining === 0) {
                DB::table('components_assets')->where('id', $pivotId)->delete();
            } else {
                DB::table('components_assets')->where('id', $pivotId)->update(['assigned_qty' => $remaining]);
            }

            return [
                'remaining' => $remaining,
                'asset_id' => $locked->asset_id,
            ];
        });
    }
}
