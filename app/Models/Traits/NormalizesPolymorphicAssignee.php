<?php

namespace App\Models\Traits;

/**
 * Keeps the (assigned_to, assigned_type) polymorphic pair in a
 * consistent state at assignment time. Either both are populated or
 * both are null. A half-cleared pair fails the model's own
 * `required_with` validation at save time and leaves soft-deleted
 * rows that can't be restored.
 *
 * Mutators fire at assignment, before any saving hook (Watson's
 * ValidatingTrait included), so the normalization lands ahead of
 * validation.
 *
 * Catches Eloquent-path writes. Raw `DB::table('assets')->update(...)`
 * bypasses this, so it's not bulletproof, but it covers the common cases.
 */
trait NormalizesPolymorphicAssignee
{
    public function setAssignedToAttribute($value): void
    {
        $this->attributes['assigned_to'] = $value;
        if ($value === null) {
            $this->attributes['assigned_type'] = null;
        }
    }

    public function setAssignedTypeAttribute($value): void
    {
        $this->attributes['assigned_type'] = $value;
        if ($value === null) {
            $this->attributes['assigned_to'] = null;
        }
    }
}
