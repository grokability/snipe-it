<?php

namespace App\Http\Controllers\Licenses;

use App\Enums\ActionType;
use App\Events\CheckoutableCheckedIn;
use App\Helpers\Helper;
use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Models\License;
use App\Models\LicenseSeat;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Validator;

class LicenseCheckinController extends Controller
{
    /**
     * Makes the form view to check a license seat back into inventory.
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     *
     * @since [v1.0]
     *
     * @param  string  $backTo
     * @return View
     *
     * @throws AuthorizationException
     */
    public function create(LicenseSeat $licenseSeat, $backTo = null)
    {
        // Check if the asset exists
        $license = License::find($licenseSeat->license_id);
        $this->authorize('checkin', $license);

        $checkoutLog = $licenseSeat->checkouts()->first();

        return view('licenses/checkin', compact('licenseSeat'))
            ->with('backto', $backTo)
            ->with('checkoutLog', $checkoutLog);
    }

    /**
     * Validates and stores the license checkin action.
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     *
     * @see LicenseCheckinController::create() method that provides the form view
     * @since [v1.0]
     *
     * @param  int  $seatId
     * @param  string  $backTo
     * @return RedirectResponse
     *
     * @throws AuthorizationException
     */
    public function store(Request $request, $seatId = null, $backTo = null)
    {
        // Check if the asset exists
        if (is_null($licenseSeat = LicenseSeat::find($seatId))) {
            // Redirect to the asset management page with error
            return redirect()->route('licenses.index')->with('error', trans('admin/licenses/message.not_found'));
        }

        $license = License::find($licenseSeat->license_id);

        // LicenseSeat is not assigned, it can't be checked in
        if (is_null($licenseSeat->assigned_to) && is_null($licenseSeat->asset_id)) {
            return redirect()->route('licenses.index')->with('error', trans('admin/licenses/message.checkin.error'));
        }

        $this->authorize('checkin', $license);

        // Declare the rules for the form validation
        $rules = [
            'notes' => 'string|nullable',
        ];

        // Create a new validator instance from our validation rules
        $validator = Validator::make($request->all(), $rules);

        // If validation fails, we'll exit the operation now.
        if ($validator->fails()) {
            // Ooops.. something went wrong
            return redirect()->back()->withInput()->withErrors($validator);
        }

        if ($licenseSeat->assigned_to != null) {
            $return_to = User::withTrashed()->find($licenseSeat->assigned_to);
            if ($return_to) {
                session()->put('checkedInFrom', $return_to->id);
            }
        } else {
            $return_to = Asset::find($licenseSeat->asset_id);
        }

        // Update the asset data
        $licenseSeat->assigned_to = null;
        $licenseSeat->asset_id = null;
        $licenseSeat->notes = $request->input('notes');
        if (! $licenseSeat->license->reassignable) {
            $licenseSeat->unreassignable_seat = true;
        }

        session()->put(['redirect_option' => $request->input('redirect_option')]);
        if ($request->input('redirect_option') === 'target') {
            session()->put(['checkout_to_type' => 'user']);
        }

        $licenseSeat->setLogActionType(ActionType::CheckinFrom);
        $licenseSeat->setLogTarget($return_to);
        $licenseSeat->setLogNote($licenseSeat->notes);

        // Was the asset updated?
        if ($licenseSeat->save()) {
            event(new CheckoutableCheckedIn($licenseSeat, $return_to, auth()->user(), $licenseSeat->notes));

            return Helper::getRedirectOption($request, $license->id, 'Licenses')
                ->with('success', trans('admin/licenses/message.checkin.success'));
        }

        // Redirect to the license page with error
        return redirect()->route('licenses.index')->with('error', trans('admin/licenses/message.checkin.error'));
    }

    /**
     * Render the bulk-checkin confirmation interstitial
     *
     * @throws AuthorizationException
     */
    public function bulkCheckinShow(Request $request): View|RedirectResponse
    {
        $this->authorize('checkin', License::class);

        $seatIds = $request->input('ids', []);

        if (empty($seatIds)) {
            return redirect()->back()->with('warning', trans('admin/licenses/general.bulk.checkin_selected.no_seats_selected'));
        }

        $seats = $this->scopedSeatsForBulkCheckin($seatIds);

        if ($seats->isEmpty()) {
            return redirect()->back()->with('warning', trans('admin/licenses/general.bulk.checkin_selected.no_seats_selected'));
        }

        return view('licenses.bulk-checkin', [
            'seats' => $seats,
            'ids' => $seats->pluck('id')->all(),
            'return_url' => Helper::sameOriginUrl(URL::previous()) ?? route('licenses.index'),
        ]);
    }

    /**
     * Apply the bulk checkin after the admin confirms on the
     * interstitial. The shared `note` from the form rides every
     * CheckoutableCheckedIn event.
     *
     * @throws AuthorizationException
     */
    public function bulkCheckinStore(Request $request): RedirectResponse
    {
        $this->authorize('checkin', License::class);

        $redirectTo = Helper::sameOriginUrl($request->input('return_url')) ?? route('licenses.index');

        $seatIds = $request->input('ids', []);

        if (empty($seatIds)) {
            return redirect($redirectTo)->with('warning', trans('admin/licenses/general.bulk.checkin_selected.no_seats_selected'));
        }

        $seats = $this->scopedSeatsForBulkCheckin($seatIds);

        if ($seats->isEmpty()) {
            return redirect($redirectTo)->with('warning', trans('admin/licenses/general.bulk.checkin_selected.no_seats_selected'));
        }

        $note = $request->input('note');

        $count = 0;
        foreach ($seats as $seat) {
            if (! $seat->license || ! Gate::allows('checkin', $seat->license)) {
                continue;
            }
            $target = $seat->user ?? $seat->asset;
            $seat->assigned_to = null;
            $seat->asset_id = null;
            if (! $seat->license->reassignable) {
                $seat->unreassignable_seat = true;
            }
            $seat->setLogActionType(ActionType::CheckinFrom);
            $seat->setLogTarget($target);
            $seat->setLogNote($note);
            if ($seat->save()) {
                event(new CheckoutableCheckedIn($seat, $target, auth()->user(), $note));
                $count++;
            }
        }

        return redirect($redirectTo)->with('success', trans_choice('admin/licenses/general.bulk.checkin_selected.success', $count, ['count' => $count]));
    }

    /**
     * Narrow the lookup to seats actually assigned to someone or
     * something. Unassigned seats posted via a stale selection just
     * get skipped. The eager-loaded license + user + asset relations
     * are reused for the auth check, event target, and interstitial.
     *
     * @param  array<int, mixed>  $seatIds
     * @return \Illuminate\Database\Eloquent\Collection<int, LicenseSeat>
     */
    protected function scopedSeatsForBulkCheckin(array $seatIds)
    {
        return LicenseSeat::whereIn('id', $seatIds)
            ->where(function ($query): void {
                $query->whereNotNull('assigned_to')->orWhereNotNull('asset_id');
            })
            ->with('license', 'user', 'asset')
            ->get();
    }

    public function bulkCheckin(Request $request, $licenseId)
    {

        $license = License::findOrFail($licenseId);
        $this->authorize('checkin', $license);

        $licenseSeatsByUser = LicenseSeat::where('license_id', '=', $licenseId)
            ->whereNotNull('assigned_to')
            ->with('user', 'license')
            ->get();

        $license = $licenseSeatsByUser->first()?->license;
        foreach ($licenseSeatsByUser as $user_seat) {
            $target = $user_seat->user;
            $user_seat->assigned_to = null;
            if ($license && ! $license->reassignable) {
                $user_seat->unreassignable_seat = true;
            }
            $user_seat->setLogActionType(ActionType::CheckinFrom);
            $user_seat->setLogTarget($target);
            $user_seat->setLogNote(trans('admin/licenses/general.bulk.checkin_all.log_msg'));
            if ($user_seat->save()) {
                Log::debug('Checking in '.$license->name.' from user '.$user_seat->username);
            }
        }

        $licenseSeatsByAsset = LicenseSeat::where('license_id', '=', $licenseId)
            ->whereNotNull('asset_id')
            ->with('asset')
            ->get();

        $count = 0;
        $license = $licenseSeatsByAsset->first()?->license;
        foreach ($licenseSeatsByAsset as $asset_seat) {
            $target = $asset_seat->asset;
            $asset_seat->asset_id = null;
            if ($license && ! $license->reassignable) {
                $asset_seat->unreassignable_seat = true;
            }
            $asset_seat->setLogActionType(ActionType::CheckinFrom);
            $asset_seat->setLogTarget($target);
            $asset_seat->setLogNote(trans('admin/licenses/general.bulk.checkin_all.log_msg'));
            if ($asset_seat->save()) {
                Log::debug('Checking in '.$license->name.' from asset '.$asset_seat->asset_tag);
                $count++;
            }
        }

        return redirect()->back()->with('success', trans_choice('admin/licenses/general.bulk.checkin_all.success', 2, ['count' => $count]));

    }
}
