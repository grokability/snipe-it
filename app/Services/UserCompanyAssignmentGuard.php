<?php

namespace App\Services;

use App\Exceptions\CannotMakeFloaterException;
use App\Models\Setting;
use App\Models\User;

/**
 * Single source of truth for "can this actor cause the target user to
 * end up with an empty `company_user` pivot". Keeps the FMCS + floater
 * mode gate in one place so every write surface that touches user
 * company membership (web, REST, MCP, bulk edit, importer) checks the
 * same conditions.
 *
 * The companion sync methods on User (`syncCompaniesWithLogging`,
 * `syncCompaniesPreservingInvisibleTo`) call `assertCanAssign` so a
 * caller that forgets the pre-save validator cannot silently empty
 * the pivot. The service is static because the inputs are pure: the
 * actor, the resolved set of permitted company IDs, and the install's
 * FMCS settings.
 *
 * Callers typically call `reasonCannotAssign` pre-save to produce a
 * nice error response, and the sync method's internal assertion acts
 * as a final backstop against drift.
 */
class UserCompanyAssignmentGuard
{
    /**
     * Returns the translation key identifying which gate would fire
     * if the actor tried to assign the given resolved company set to
     * a user, or null when the assignment is permitted.
     *
     * A null actor represents a system context (no auth: console
     * command, seeder, scheduled job) and is always permitted. Callers
     * that run in authenticated request contexts must pass the acting
     * user so the gate runs.
     *
     * @param  array<int, int|string>  $resolvedCompanyIds  The final set
     *                                                      of company IDs the target would end up linked to after the write.
     */
    public static function reasonCannotAssign(?User $actor, array $resolvedCompanyIds): ?string
    {
        // A non-empty resolved set means the target will still have at
        // least one pivot row. No floater promotion is happening, so
        // no gate applies.
        if (! empty($resolvedCompanyIds)) {
            return null;
        }

        // No authenticated actor = system context (CLI, seeder, scheduler).
        // These paths are already superuser-equivalent by virtue of having
        // artisan / shell access.
        if ($actor === null) {
            return null;
        }

        // Superusers can always grant floater status.
        if ($actor->isSuperUser()) {
            return null;
        }

        $settings = Setting::getSettings();
        $actorHasCompanies = $actor->companies()->exists();
        $strictFmcs = $settings->full_multiple_companies_support && ! $settings->null_company_is_floater;

        // Strict FMCS: leaving a target with no pivot makes them
        // instantly invisible to the actor's own scope. #19192 landed
        // the gate on the create path.
        if ($strictFmcs && $actorHasCompanies) {
            return 'validation.fmcs_company';
        }

        // Floater grant: only users who were already floaters, or who
        // hold the explicit grant permission, may leave a target with
        // no pivot. #19200 landed the gate on the create path.
        if (! $actor->canGrantFloaterStatus()) {
            return 'admin/users/general.cannot_make_floater';
        }

        return null;
    }

    /**
     * @throws CannotMakeFloaterException when the actor is not permitted
     *                                    to leave the target with an empty pivot.
     */
    public static function assertCanAssign(?User $actor, array $resolvedCompanyIds): void
    {
        $reason = self::reasonCannotAssign($actor, $resolvedCompanyIds);

        if ($reason !== null) {
            throw new CannotMakeFloaterException($reason);
        }
    }
}
