<?php

namespace App\Models\Labels;

use App\Models\Asset;
use App\Models\User;
use App\Services\Placeholders\LabelPlaceholderAllowlist;
use App\Services\Placeholders\PlaceholderResolver;

class FieldOption
{
    protected string $label;

    public function getLabel()
    {
        return $this->label;
    }

    protected string $dataSource;

    public function getDataSource()
    {
        return $this->dataSource;
    }

    public function getValue(Asset $asset)
    {
        $allowlist = new LabelPlaceholderAllowlist;

        // Resolve the full path against the allowlist up front. A
        // dataSource not on the allowlist cannot reach the object
        // graph at all, so there is no path from a label2_fields
        // override to `status.adminuser.password`,
        // `status.adminuser.two_factor_secret`, `remember_token`,
        // etc.
        if (! $allowlist->isAllowed($this->dataSource)) {
            return null;
        }

        $dataPath = collect(explode('.', $this->dataSource));

        // assignedTo directly on the asset is a special case where
        // we want to avoid returning the property directly
        // and instead return the entity's presented name.
        if (in_array($dataPath[0], ['assignedTo', 'displayName'])) {
            $assigned = $asset->relationLoaded('assignedTo') ? $asset->assigned : $asset->assignedTo;

            if (! $assigned) {
                return null;
            }
            if ($dataPath[0] === 'displayName') {
                return $assigned->getRawOriginal('display_name') ?? $assigned->display_name;
            }
            if ($assigned instanceof User) {
                return $assigned->full_name;
            }

            return $assigned->name ?? $assigned->display_name ?? null;
        }

        // Handle Laravel's stupid Carbon datetime casting
        if ($dataPath[0] === 'purchase_date') {
            return $asset->purchase_date ? $asset->purchase_date->format('Y-m-d') : null;
        }
        if ($dataPath[0] === 'warranty_months') {

            return ($asset->warranty_months > 0) ? e($asset->warranty_months.' '.trans('admin/hardware/form.months')) : null;
        }
        if ($dataPath[0] === 'warranty_expires') {
            return ($asset->warranty_months > 0) ? $asset->warranty_expires->toDateString() : null;
        }

        return PlaceholderResolver::resolve($asset, $this->dataSource, $allowlist);
    }

    public function toArray(?Asset $asset = null)
    {
        return FieldOption::makeArray($this, $asset);
    }

    public function toString()
    {
        return FieldOption::makeString($this);
    }

    /* Statics */

    public static function makeArray(FieldOption $option, ?Asset $asset = null)
    {
        return [
            'label' => $option->getLabel(),
            'dataSource' => $option->getDataSource(),
            'value' => $asset ? $option->getValue($asset) : null,
        ];
    }

    public static function makeString(FieldOption $option)
    {
        return $option->getLabel().'='.$option->getDataSource();
    }

    public static function fromString(string $theString)
    {
        $parts = explode('=', $theString);
        if (count($parts) == 2) {
            $option = new FieldOption;
            $option->label = $parts[0];
            $option->dataSource = $parts[1];

            return $option;
        }
    }
}
