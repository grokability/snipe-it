<?php

namespace App\Actions\Users;

use App\Enums\ActionType;
use App\Models\AccessoryCheckout;
use App\Models\Actionlog;
use App\Models\Company;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

class MergeUsersAction
{
    /**
     * Transfer a source user's relationships and retire it in one transaction.
     * Callers authorize the source and target before invoking this operation.
     */
    public static function run(User $target, User $source): Actionlog
    {
        if (! $target->exists || ! $source->exists || $target->is($source)) {
            throw new InvalidArgumentException('A user merge requires two distinct persisted users.');
        }

        return $source->logAndPerform('delete', ActionType::Merged, static function (User $lockedSource) use ($target): void {
            $lockedTarget = User::whereKey($target->id)->lockForUpdate()->firstOrFail();

            self::transferAssignments($lockedSource, $lockedTarget);
            self::transferHistory($lockedSource, $lockedTarget);
            self::transferManagement($lockedSource, $lockedTarget);
            self::transferCompanies($lockedSource, $lockedTarget);

            $lockedSource->setLogTarget($lockedTarget)
                ->setLogNote(trans('general.merged_log_this_user_into', [
                    'to_id' => $lockedSource->id,
                    'to_username' => $lockedSource->username,
                    'from_id' => $lockedTarget->id,
                    'from_username' => $lockedTarget->username,
                ]));
            $lockedTarget->setLogActionType(ActionType::Merged)->setLogTarget($lockedSource)
                ->setLogNote(trans('general.merged_log_this_user_from', [
                    'from_id' => $lockedSource->id,
                    'from_username' => $lockedSource->username,
                    'to_id' => $lockedTarget->id,
                    'to_username' => $lockedTarget->username,
                ]));
            if (! $lockedTarget->save()) {
                throw new RuntimeException('Could not record the merge on the surviving user.');
            }
        });
    }

    protected static function transferAssignments(User $source, User $target): void
    {
        // Reassignment retains checkout dates and other checkout metadata.
        foreach ($source->assets as $asset) {
            $asset->assigned_to = $target->id;
            if (! $asset->save()) {
                throw new RuntimeException('Could not transfer an asset during the user merge.');
            }
        }

        foreach (['licenses', 'consumables'] as $relationship) {
            foreach ($source->{$relationship} as $item) {
                $source->{$relationship}()->updateExistingPivot($item->id, ['assigned_to' => $target->id]);
            }
        }

        AccessoryCheckout::where('assigned_to', $source->id)
            ->where('assigned_type', User::class)
            ->whereIn('accessory_id', $source->accessories()->pluck('accessories.id'))
            ->update(['assigned_to' => $target->id]);
    }

    protected static function transferHistory(User $source, User $target): void
    {
        // Acceptance logs move with userlog; their item still identifies the accepted asset.
        $source->load('userlog', 'uploads');
        foreach (['userlog' => 'target_id', 'uploads' => 'item_id'] as $relationship => $column) {
            foreach ($source->{$relationship} as $log) {
                $log->{$column} = $target->id;
                if (! $log->save()) {
                    throw new RuntimeException('Could not transfer history during the user merge.');
                }
            }
        }
    }

    protected static function transferManagement(User $source, User $target): void
    {
        User::where('manager_id', $source->id)->where('id', '!=', $target->id)->update(['manager_id' => $target->id]);
        if ((int) $target->manager_id === (int) $source->id) {
            $target->manager_id = null;
            if (! $target->save()) {
                throw new RuntimeException('Could not update the surviving user manager.');
            }
        }
        foreach ($source->managedLocations as $location) {
            $location->manager_id = $target->id;
            if (! $location->save()) {
                throw new RuntimeException('Could not transfer a managed location during the user merge.');
            }
        }
    }

    protected static function transferCompanies(User $source, User $target): void
    {
        // Carry over company pivot memberships from the merged user into the target.
        // Preserve the FMCS boundary for shared users with foreign memberships.
        $companyIds = Company::getIdsForCurrentUser(DB::table('company_user')->where('user_id', $source->id)->pluck('company_id')->all());
        $target->companies()->syncWithoutDetaching($companyIds);
        $target->syncLegacyCompanyIdMirror();
    }
}
