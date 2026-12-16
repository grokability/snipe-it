<?php

namespace App\Http\Controllers\Users;

use App\Enums\ActionType;
use App\Events\UserMerged;
use App\Helpers\Helper;
use App\Http\Controllers\Controller;
use App\Models\Accessory;
use App\Models\AccessoryCheckout;
use App\Models\Asset;
use App\Models\CheckoutAcceptance;
use App\Models\Company;
use App\Models\Component;
use App\Models\Consumable;
use App\Models\ConsumableAssignment;
use App\Models\Group;
use App\Models\License;
use App\Models\LicenseSeat;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\CurrentInventory;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;

class BulkUsersController extends Controller
{
    /**
     * Returns a view that confirms the user's a bulk action will be applied to.
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     *
     * @since [v1.7]
     *
     * @return View | RedirectResponse
     *
     * @throws AuthorizationException
     */
    public function edit(Request $request)
    {
        $this->authorize('view', User::class);

        // Make sure there were users selected
        if (($request->filled('ids')) && (count($request->input('ids')) > 0)) {

            // Get the list of affected users
            $user_raw_array = request('ids');
            $users = User::whereIn('id', $user_raw_array)
                ->with('assets', 'manager', 'userlog', 'licenses', 'consumables', 'accessories', 'managedLocations', 'uploads', 'acceptances')->get();

            // bulk edit, display the bulk edit form
            if ($request->input('bulk_actions') == 'edit') {
                $this->authorize('update', User::class);

                return view('users/bulk-edit', compact('users'))
                    ->with('groups', Group::pluck('name', 'id'));

                // bulk send assigned inventory
            } elseif ($request->input('bulk_actions') == 'send_assigned') {
                $this->authorize('update', User::class);

                $users_without_email = 0;
                foreach ($users as $user) {
                    if (empty($user->email)) {
                        $users_without_email++;
                    } else {
                        $user->notify((new CurrentInventory($user)));
                    }
                }

                if ($users_without_email == 0) {
                    return redirect()->back()->with('success', trans_choice('admin/users/general.users_notified', $users->count()));
                } else {
                    return redirect()->back()->with('warning', trans_choice('admin/users/general.users_notified_warning', $users->count(), ['no_email' => $users_without_email]));
                }

                // bulk delete, display the bulk delete confirmation form
            } elseif ($request->input('bulk_actions') == 'delete') {
                $this->authorize('delete', User::class);

                return view('users/confirm-bulk-delete')->with('users', $users)->with('statuslabel_list', Helper::statusLabelList());

                // merge, confirm they have at least 2 users selected and display the merge screen
            } elseif ($request->input('bulk_actions') == 'merge') {
                $this->authorize('delete', User::class);
                if (($request->filled('ids')) && (count($request->input('ids')) > 1)) {
                    return view('users/confirm-merge')->with('users', $users);
                    // Not enough users selected, send them back
                } else {
                    return redirect()->back()->with('error', trans('general.not_enough_users_selected', ['count' => 2]));
                }

                // bulk password reset, just do the thing. The class-level
                // `view` gate above is deliberate for this branch: sending
                // a reset link does not mutate the user record, the target
                // must click their own link to actually reset.
            } elseif ($request->input('bulk_actions') == 'bulkpasswordreset') {
                foreach ($users as $user) {
                    if (($user->activated == '1') && ($user->email != '') && ($user->ldap_import != '1')) {
                        $credentials = ['email' => $user->email];
                        Password::sendResetLink($credentials/* , function (Message $message) {
                        $message->subject($this->getEmailSubject()); // TODO - I'm not sure if we still need this, but this second parameter is no longer accepted in later Laravel versions.
                        } */);                                      // TODO - so hopefully this doesn't give us generic password reset messages? But it at least _works_
                    }
                }

                return redirect()->back()->with('success', trans('admin/users/message.password_resets_sent'));

            } elseif ($request->input('bulk_actions') == 'print') {
                $actor = auth()->user();
                $canViewAssets = $actor->can('view', Asset::class);
                $canViewLicenses = $actor->can('view', License::class);
                $canViewAccessories = $actor->can('view', Accessory::class);
                $canViewConsumables = $actor->can('view', Consumable::class);
                $canViewComponents = $actor->can('view', Component::class);

                $users = collect($request->input('ids'))
                    ->map(fn ($id) => User::withInventoryRelations(
                        (int) $id,
                        $canViewAssets,
                        $canViewLicenses,
                        $canViewAccessories,
                        $canViewConsumables,
                        $canViewComponents,
                    )->first())
                    ->filter();

                $users->each(fn ($user) => $this->authorize('view', $user));

                return view('users.print')
                    ->with('users', $users)
                    ->with('settings', Setting::getSettings())
                    ->with('canViewAssets', $canViewAssets)
                    ->with('canViewLicenses', $canViewLicenses)
                    ->with('canViewAccessories', $canViewAccessories)
                    ->with('canViewConsumables', $canViewConsumables)
                    ->with('canViewComponents', $canViewComponents);
            }
        }

        return redirect()->back()->with('error', trans('general.no_users_selected'));
    }

    /**
     * Save bulk-edited users
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     *
     * @since [v1.0]
     *
     * @return RedirectResponse
     *
     * @throws AuthorizationException
     */
    public function update(Request $request)
    {
        $this->authorize('update', User::class);

        if ((! $request->filled('ids')) || $request->input('ids') <= 0) {
            return redirect()->back()->with('error', trans('general.no_users_selected'));
        }

        // Fail-fast FMCS scope check on the three cross-tenant FKs the
        // bulk form accepts.
        $bulkFmcsValidator = \Validator::make($request->all(), [
            'manager_id' => 'nullable|integer|exists:users,id|fmcs_manager',
            'department_id' => 'nullable|integer|exists:departments,id|fmcs_department',
            'location_id' => 'nullable|integer|exists:locations,id|fmcs_location',
        ]);
        if ($bulkFmcsValidator->fails()) {
            return redirect()->back()->withInput()->withErrors($bulkFmcsValidator);
        }

        $user_raw_array = $request->input('ids');

        // Remove the user from any updates.
        $user_raw_array = array_diff($user_raw_array, [auth()->id()]);
        $manager_conflict = false;
        $users = User::whereIn('id', $user_raw_array)->where('id', '!=', auth()->id())->get();

        $return_array = [
            'success' => trans('admin/users/message.success.update_bulk'),
        ];

        $this->conditionallyAddItem('location_id')
            ->conditionallyAddItem('department_id')
            ->conditionallyAddItem('locale')
            ->conditionallyAddItem('remote')
            ->conditionallyAddItem('display_name')
            ->conditionallyAddItem('start_date')
            ->conditionallyAddItem('end_date')
            ->conditionallyAddItem('city')
            ->conditionallyAddItem('autoassign_licenses')
            ->conditionallyAddItem('phone')
            ->conditionallyAddItem('jobtitle')
            ->conditionallyAddItem('address')
            ->conditionallyAddItem('state')
            ->conditionallyAddItem('country')
            ->conditionallyAddItem('zip')
            ->conditionallyAddItem('website')
            ->conditionallyAddItem('notes');

        // If the manager_id is one of the users being updated, generate a warning.
        if (array_search($request->input('manager_id'), $user_raw_array)) {
            $manager_conflict = true;
            $return_array = [
                'warning' => trans('admin/users/message.bulk_manager_warn'),
            ];
        }

        /**
         * Check to see if the user wants to actually blank out the values vs skip them
         */
        if ($request->input('null_location_id') == '1') {
            $this->update_array['location_id'] = null;
        }

        if ($request->input('null_department_id') == '1') {
            $this->update_array['department_id'] = null;
        }

        if ($request->input('null_manager_id') == '1') {
            $this->update_array['manager_id'] = null;
        }

        if ($request->input('null_start_date') == '1') {
            $this->update_array['start_date'] = null;
        }

        if ($request->input('null_end_date') == '1') {
            $this->update_array['end_date'] = null;
        }

        if ($request->input('null_locale') == '1') {
            $this->update_array['locale'] = null;
        }

        if ($request->input('null_display_name') == '1') {
            $this->update_array['display_name'] = null;
        }

        if ($request->input('null_city') == '1') {
            $this->update_array['city'] = null;
        }

        if ($request->input('null_phone') == '1') {
            $this->update_array['phone'] = null;
        }

        if ($request->input('null_jobtitle') == '1') {
            $this->update_array['jobtitle'] = null;
        }

        if ($request->input('null_employee_num') == '1') {
            $this->update_array['employee_num'] = null;
        }

        if ($request->input('null_address') == '1') {
            $this->update_array['address'] = null;
        }

        if ($request->input('null_state') == '1') {
            $this->update_array['state'] = null;
        }

        if ($request->input('null_country') == '1') {
            $this->update_array['country'] = null;
        }

        if ($request->input('null_zip') == '1') {
            $this->update_array['zip'] = null;
        }

        if ($request->input('null_website') == '1') {
            $this->update_array['website'] = null;
        }

        if ($request->input('null_notes') == '1') {
            $this->update_array['notes'] = null;
        }

        if (! $manager_conflict) {
            $this->conditionallyAddItem('manager_id');
        }
        $bulkCompanyIds = array_filter(array_map('intval', (array) $request->input('company_ids', [])));
        $clearCompanies = $request->input('null_company_ids') == '1';
        $allowedIds = [];

        if ($bulkCompanyIds || $clearCompanies) {
            $allowedIds = Company::getIdsForCurrentUser($bulkCompanyIds);
        }

        $wouldClear = $clearCompanies || ($bulkCompanyIds && empty($allowedIds));

        // Strict-FMCS #19192 gate — mirrors the branch in SaveUserRequest
        // so bulk-editing a batch to clear all company memberships in
        // strict mode is blocked for companied non-superusers. Fires
        // before the older floater-mode gate so its more specific error
        // wins when both apply. Skips uncompanied actors because they
        // legitimately operate in the null pseudo-company namespace in
        // strict mode; nulling pivots there is their normal workflow,
        // not a self-escalation attempt.
        $settings = Setting::getSettings();
        $strictFmcs = $settings->full_multiple_companies_support && ! $settings->null_company_is_floater;
        $actor = auth()->user();
        if ($wouldClear && $strictFmcs && ! $actor->isSuperUser() && $actor->companies()->exists()) {
            return redirect()->route('users.index')
                ->with('error', trans('validation.fmcs_company', ['attribute' => trans('general.company')]));
        }

        // Floater-mode self-elevation guard (#19200). See User::canGrantFloaterStatus.
        if ($wouldClear && ! auth()->user()->canGrantFloaterStatus()) {
            return redirect()->route('users.index')
                ->with('error', trans('admin/users/general.cannot_make_floater'));
        }

        // Collect display names of users whose company sync was skipped
        // because they still hold assigned items in a company that
        // would be removed by this bulk edit. Surfaced after the loop
        // so the operator sees exactly which rows were untouched.
        $skippedCompanySync = [];

        // Save per-user so Loggable writes field changes to the Activity Report.
        // A mass update() bypasses model lifecycle events entirely.
        foreach ($users as $user) {
            $canEditAuth = auth()->user()->can('canEditAuthFields', $user) && auth()->user()->can('editableOnDemo');
            $userUpdate = $this->update_array;

            if ($canEditAuth) {
                if ($request->filled('activated')) {
                    $userUpdate['activated'] = $request->input('activated');
                }
                if ($request->filled('ldap_import')) {
                    $userUpdate['ldap_import'] = $request->input('ldap_import');
                }
                if ($request->filled('email')) {
                    $userUpdate['email'] = $request->input('email');
                } elseif ($request->input('null_email') == '1') {
                    $userUpdate['email'] = null;
                }
            }

            if (! empty($userUpdate)) {
                $user->fill($userUpdate)->save();
            }

            if (array_key_exists('location_id', $this->update_array)) {
                Asset::where('assigned_type', User::class)
                    ->where('assigned_to', $user->id)
                    ->update(['location_id' => $this->update_array['location_id']]);
            }

            if ($bulkCompanyIds || $clearCompanies) {
                // Mirror UserCannotSwitchCompaniesIfItemsAssigned for the
                // bulk edit path. SaveUserRequest covers the single-user
                // REST and web surfaces but bulk does not run through
                // that form request. Skip the company sync for any
                // target who would be orphaned from an assigned asset,
                // license, or accessory by the resulting company set.
                // GHSA-vm72-j3v4-469p.
                $resultingCompanyIds = $clearCompanies ? [] : $bulkCompanyIds;
                $wouldOrphan = Setting::getSettings()->full_multiple_companies_support == '1'
                    && $user->allAssignedCount() > 0
                    && (
                        $user->assets()->whereNotIn('assets.company_id', $resultingCompanyIds)->exists()
                        || $user->licenses()->whereNotIn('licenses.company_id', $resultingCompanyIds)->exists()
                        || $user->accessories()->whereNotIn('accessories.company_id', $resultingCompanyIds)->exists()
                    );

                if ($wouldOrphan) {
                    $skippedCompanySync[] = $user->display_name;
                } elseif ($clearCompanies && ! auth()->user()->isSuperUser() && Company::isFullMultipleCompanySupportEnabled()) {
                    // Non-superusers can only detach companies they belong to. A raw
                    // sync([]) would also wipe memberships for companies outside their
                    // scope.
                    $user->companies()->detach(Company::getIdsForCurrentUser(
                        $user->companies()->pluck('companies.id')->toArray()
                    ));
                    $user->syncLegacyCompanyIdMirror();
                } else {
                    // GHSA-wwp4-qx8p-62g8: route through the FMCS-safe helper so a
                    // scoped editor cannot strip the target's memberships in
                    // companies the editor cannot see. Raw sync() treats its
                    // argument as the full new pivot set and deletes anything
                    // else. The helper reads the target's current pivot
                    // unscoped, splits into visible + invisible-to-editor,
                    // and merges the invisible slice back before syncing.
                    $user->syncCompaniesPreservingInvisibleTo(auth()->user(), $bulkCompanyIds);
                }
            }

            if ($canEditAuth && $request->filled('groups') && auth()->user()->isSuperUser()) {
                $user->syncGroupsWithLogging((array) $request->input('groups'));
            }
        }

        if (! empty($skippedCompanySync)) {
            $return_array['warning'] = trans('admin/users/message.error.multi_company_items_assigned')
                .' ('.implode(', ', $skippedCompanySync).')';
        }

        return redirect()->route('users.index')
            ->with($return_array);
    }

    /**
     * Array to store update data per item
     *
     * @var array
     */
    private $update_array = [];

    /**
     * Adds parameter to update array for an item if it exists in request
     *
     * @param  string  $field  field name
     * @return BulkUsersController Model for Chaining
     */
    protected function conditionallyAddItem($field)
    {
        if (request()->filled($field)) {
            $this->update_array[$field] = request()->input($field);
        }

        return $this;
    }

    /**
     * Soft-delete bulk users
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     *
     * @since [v1.0]
     *
     * @return RedirectResponse
     *
     * @throws AuthorizationException
     */
    public function destroy(Request $request)
    {
        $this->authorize('update', User::class);

        if ((! $request->filled('ids')) || (count($request->input('ids')) == 0)) {
            return redirect()->back()->with('error', trans('general.no_users_selected'));
        }

        if (config('app.lock_passwords')) {
            return redirect()->route('users.index')->with('error', trans('general.feature_disabled'));
        }

        $user_raw_array = request('ids');

        $key = array_search(auth()->id(), $user_raw_array);
        if ($key !== false) {
            unset($user_raw_array[$key]);
        }

        $users = User::whereIn('id', $user_raw_array)->get();
        $assets = Asset::whereIn('assigned_to', $user_raw_array)->where('assigned_type', User::class)->get();
        $accessoryUserRows = DB::table('accessories_checkout')->where('assigned_type', User::class)->whereIn('assigned_to', $user_raw_array)->get();
        $licenseSeats = LicenseSeat::whereIn('assigned_to', $user_raw_array)->get();
        $consumableUserRows = DB::table('consumables_users')->whereIn('assigned_to', $user_raw_array)->get();

        if ((($assets->count() > 0) && ((! $request->filled('status_id')) || ($request->input('status_id') == '')))) {
            return redirect()->route('users.index')->with('error', 'No status selected');
        }

        // Enforce per-item checkin permissions before touching anything (catches FMCS company scoping).
        foreach ($assets as $asset) {
            if (auth()->user()->cannot('checkin', $asset)) {
                return redirect()->route('users.index')->with('error', trans('general.insufficient_permissions'));
            }
        }

        $licenseModels = License::whereIn('id', $licenseSeats->pluck('license_id')->unique())->get();
        foreach ($licenseModels as $license) {
            if (auth()->user()->cannot('checkin', $license)) {
                return redirect()->route('users.index')->with('error', trans('general.insufficient_permissions'));
            }
        }

        $accessoryModels = Accessory::whereIn('id', $accessoryUserRows->pluck('accessory_id')->unique())->get();
        foreach ($accessoryModels as $accessory) {
            if (auth()->user()->cannot('checkin', $accessory)) {
                return redirect()->route('users.index')->with('error', trans('general.insufficient_permissions'));
            }
        }

        // Company-scoped consumable set: the CompanyableTrait's global
        // scope filters this to consumables the caller can actually
        // see. Used to fence the ConsumableAssignment delete below to
        // the caller's tenant, closing the FMCS bypass reported in
        // GHSA-m647-5cjf-gf92 while leaving the existing permission
        // model (editUsers alone can bulk-remove consumable pivots)
        // intact for same-company operations.
        $scopedConsumableIds = Consumable::whereIn('id', $consumableUserRows->pluck('consumable_id')->unique())->pluck('id');

        // Filter the checkouts down to the scoped-parent id sets
        // computed above.
        $scopedAccessoryUserRows = $accessoryUserRows->whereIn('accessory_id', $accessoryModels->pluck('id'));
        $scopedLicenseSeats = $licenseSeats->whereIn('license_id', $licenseModels->pluck('id'));

        if ($request->input('delete_user') == '1' && $users->isNotEmpty() && auth()->user()->cannot('delete', User::class)) {
            return redirect()->route('users.index')->with('error', trans('general.insufficient_permissions'));
        }

        $this->logItemCheckinAndDelete($assets);
        $this->logAccessoriesCheckin($scopedAccessoryUserRows);
        $this->logItemCheckinAndDelete($scopedLicenseSeats);

        Asset::whereIn('id', $assets->pluck('id'))->update([
            'status_id' => e(request('status_id')),
            'assigned_to' => null,
            'assigned_type' => null,
            'expected_checkin' => null,
        ]);

        LicenseSeat::whereIn('id', $scopedLicenseSeats->pluck('id'))->update(['assigned_to' => null]);

        $scopedConsumableRowIds = $consumableUserRows
            ->whereIn('consumable_id', $scopedConsumableIds)
            ->pluck('id');
        ConsumableAssignment::whereIn('id', $scopedConsumableRowIds)->delete();

        // Delete only the pivot rows we already permission-checked and
        // audit-logged.
        AccessoryCheckout::whereIn('id', $scopedAccessoryUserRows->pluck('id'))->delete();

        // Delete only pending acceptances whose underlying checkoutable is in scope.
        $scopedAcceptanceIds = CheckoutAcceptance::pending()
            ->whereIn('assigned_to_id', $user_raw_array)
            ->get(['id', 'checkoutable_type', 'checkoutable_id'])
            ->filter(fn ($acceptance) => match ($acceptance->checkoutable_type) {
                Asset::class => $assets->pluck('id')->contains($acceptance->checkoutable_id),
                Accessory::class => $scopedAccessoryUserRows->pluck('accessory_id')->contains($acceptance->checkoutable_id),
                LicenseSeat::class => $scopedLicenseSeats->pluck('id')->contains($acceptance->checkoutable_id),
                Consumable::class => $scopedConsumableIds->contains($acceptance->checkoutable_id),
                default => false,
            })
            ->pluck('id');

        CheckoutAcceptance::whereIn('id', $scopedAcceptanceIds)->delete();

        foreach ($users as $user) {
            if ($request->input('delete_user') == '1') {
                if (auth()->user()->cannot('delete', $user)) {
                    return redirect()->route('users.index')->with('error', trans('general.insufficient_permissions'));
                }
                if (auth()->user()->can('canEditAuthFields', $user) && auth()->user()->can('editableOnDemo')) {
                    $user->delete();
                }
            }
        }

        $msg = trans('general.bulk_checkin_success');
        if ($request->input('delete_user') == '1') {
            $msg = trans('general.bulk_checkin_delete_success');
        }

        return redirect()->route('users.index')->with('success', $msg);
    }

    /**
     * Generate an action log entry for each of a group of items.
     *
     * @param  Collection<int, Asset|LicenseSeat>  $items
     */
    protected function logItemCheckinAndDelete(Collection $items): void
    {
        foreach ($items as $item) {
            $target = User::withTrashed()->find($item->assigned_to);
            $item->logAndSave(ActionType::CheckinFrom, function (Asset|LicenseSeat $logged) use ($target): void {
                $logged->setLogTarget($target);
                $logged->setLogNote('Bulk checkin items on user bulk edit/delete');
            });
        }
    }

    private function logAccessoriesCheckin(Collection $accessoryUserRows): void
    {
        foreach ($accessoryUserRows as $accessoryUserRow) {
            Accessory::find($accessoryUserRow->accessory_id)->logAndSave(ActionType::CheckinFrom, function ($accessory) use ($accessoryUserRow) {
                $accessory->setLogTarget(User::find($accessoryUserRow->assigned_to));
                $accessory->setLogNote('Bulk checkin accessory on user bulk edit/delete');
            });
        }
    }

    /**
     * Save bulk-edited users
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     *
     * @since [v1.0]
     *
     * @return RedirectResponse
     *
     * @throws AuthorizationException
     */
    public function merge(Request $request)
    {
        $this->authorize('delete', User::class);

        if (config('app.lock_passwords')) {
            return redirect()->route('users.index')->with('error', trans('general.feature_disabled'));
        }

        $user_ids_to_merge = $request->input('ids_to_merge');
        $user_ids_to_merge = array_diff($user_ids_to_merge, [$request->input('merge_into_id')]);

        if ((! $request->filled('merge_into_id')) || (count($user_ids_to_merge) < 1)) {
            return redirect()->back()->with('error', trans('general.no_users_selected'));
        }

        // Get the users
        $merge_into_user = User::find($request->input('merge_into_id'));
        $users_to_merge = User::whereIn('id', $user_ids_to_merge)->with('assets', 'manager', 'userlog', 'licenses', 'consumables', 'accessories', 'managedLocations', 'uploads', 'acceptances')->get();
        $admin = User::find(auth()->id());

        if (! auth()->user()->can('canEditAuthFields', $merge_into_user) || ! auth()->user()->can('editableOnDemo')) {
            return redirect()->route('users.index')->with('error', trans('general.insufficient_permissions'));
        }

        // Walk users
        foreach ($users_to_merge as $user_to_merge) {

            if (! auth()->user()->can('canEditAuthFields', $user_to_merge) || ! auth()->user()->can('editableOnDemo')) {
                return redirect()->route('users.index')->with('error', trans('general.insufficient_permissions'));
            }

            foreach ($user_to_merge->assets as $asset) {
                Log::debug('Updating asset: '.$asset->asset_tag.' to '.$merge_into_user->id);
                $asset->assigned_to = $request->input('merge_into_id');
                $asset->save();
            }

            foreach ($user_to_merge->licenses as $license) {
                Log::debug('Updating license pivot: '.$license->id.' to '.$merge_into_user->id);
                $user_to_merge->licenses()->updateExistingPivot($license->id, ['assigned_to' => $merge_into_user->id]);
            }

            foreach ($user_to_merge->consumables as $consumable) {
                Log::debug('Updating consumable pivot: '.$consumable->id.' to '.$merge_into_user->id);
                $user_to_merge->consumables()->updateExistingPivot($consumable->id, ['assigned_to' => $merge_into_user->id]);
            }

            foreach ($user_to_merge->accessories as $accessory) {
                $user_to_merge->accessories()->updateExistingPivot($accessory->id, ['assigned_to' => $merge_into_user->id]);
            }

            foreach ($user_to_merge->userlog as $log) {
                $log->target_id = $merge_into_user->id;
                $log->save();
            }

            foreach ($user_to_merge->uploads as $upload) {
                $upload->item_id = $merge_into_user->id;
                $upload->save();
            }

            foreach ($user_to_merge->acceptances as $acceptance) {
                $acceptance->item_id = $merge_into_user->id;
                $acceptance->save();
            }

            User::where('manager_id', '=', $user_to_merge->id)->update(['manager_id' => $merge_into_user->id]);

            foreach ($user_to_merge->managedLocations as $managedLocation) {
                $managedLocation->manager_id = $merge_into_user->id;
                $managedLocation->save();
            }

            // Carry over company pivot memberships from the merged
            // user into the target.
            $mergedCompanyIds = Company::getIdsForCurrentUser(
                DB::table('company_user')
                    ->where('user_id', $user_to_merge->id)
                    ->pluck('company_id')
                    ->map(fn ($id) => (int) $id)
                    ->all()
            );
            if (! empty($mergedCompanyIds)) {
                $now = now();
                DB::table('company_user')->insertOrIgnore(
                    array_map(fn ($companyId) => [
                        'company_id' => $companyId,
                        'user_id' => $merge_into_user->id,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ], $mergedCompanyIds)
                );
                $merge_into_user->syncLegacyCompanyIdMirror();
            }

            $user_to_merge->delete();

            event(new UserMerged($user_to_merge, $merge_into_user, $admin));

        }

        return redirect()->route('users.index')->with('success', trans('general.merge_success', ['count' => $users_to_merge->count(), 'into_username' => $merge_into_user->username]));

    }
}
