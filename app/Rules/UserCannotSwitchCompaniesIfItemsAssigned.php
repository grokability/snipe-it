<?php

namespace App\Rules;

use App\Models\Setting;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class UserCannotSwitchCompaniesIfItemsAssigned implements ValidationRule
{
    /**
     * Run the validation rule.
     *
     * User-to-company membership lives ONLY in the company_user
     * pivot.
     *
     * A legacy scalar `company_id` payload is still accepted on the REST
     * surface for back-compat and normalized into a single-element
     * array before it reaches the pivot. This rule can be attached
     * to either attribute and will read $value as scalar or array.
     *
     * Checks all three of assets, licenses, and accessories. The
     * pre-fix rule only walked assets, so moving a license-only or
     * accessory-only holder across companies slipped through even
     * when the rule did fire. GHSA-vm72-j3v4-469p.
     *
     * @param  \Closure(string): \Illuminate\Translation\PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $user = request()->route('user');

        if (!$user) {
            return;
        }

        if (empty($value)) {
            return;
        }

        if (Setting::getSettings()->full_multiple_companies_support != '1') {
            return;
        }

        if ($user->allAssignedCount() === 0) {
            return;
        }

        // Normalize scalar or array payloads into a list of permitted
        // company ids that the target user will still belong to after
        // this edit.
        $targetCompanyIds = is_array($value)
            ? array_values(array_filter(array_map(intval(...), $value)))
            : [(int) $value];

        $hasOrphanedItem = $user->assets()
                ->whereNotIn('assets.company_id', $targetCompanyIds)
                ->exists()
            || $user->licenses()
                ->whereNotIn('licenses.company_id', $targetCompanyIds)
                ->exists()
            || $user->accessories()
                ->whereNotIn('accessories.company_id', $targetCompanyIds)
                ->exists();

        if ($hasOrphanedItem) {
            $fail(trans('admin/users/message.error.multi_company_items_assigned'));
        }
    }
}
