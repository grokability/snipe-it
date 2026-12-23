<?php

namespace App\Http\Controllers\Users;

use App\Enums\ActionType;
use App\Events\CheckoutableCheckedIn;
use App\Events\CheckoutableCheckedOut;
use App\Http\Controllers\Controller;
use App\Http\Requests\TransferUserItemsRequest;
use App\Models\Accessory;
use App\Models\AccessoryCheckout;
use App\Models\Asset;
use App\Models\CheckoutAcceptance;
use App\Models\License;
use App\Models\LicenseSeat;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class UserItemTransferController extends Controller
{
    public function show(User $user): View|RedirectResponse
    {
        $this->authorize('view', $user);
        $this->authorize('checkin', Asset::class);
        $this->authorize('checkout', Asset::class);

        $assets = $user->assets()
            ->with(['model.category', 'company'])
            ->whereNull('deleted_at')
            ->get();

        // Gate each section independently. An asset-focused operator without
        // accessories.view or licenses.view can still legitimately use the
        // page to transfer hardware, but should not see accessory or license
        // metadata belonging to the source user.
        $accessoryCheckouts = Gate::allows('view', Accessory::class)
            ? AccessoryCheckout::with(['accessory.category', 'accessory.company'])
                ->where('assigned_to', $user->id)
                ->where('assigned_type', User::class)
                ->get()
            : collect();

        $licenseSeats = Gate::allows('view', License::class)
            ? LicenseSeat::with(['license.category', 'license.company'])
                ->where('assigned_to', $user->id)
                ->whereNull('asset_id')
                ->get()
            : collect();

        if ($assets->isEmpty() && $accessoryCheckouts->isEmpty() && $licenseSeats->isEmpty()) {
            return redirect()->route('users.show', $user)
                ->with('error', trans('admin/users/general.transfer.nothing_to_transfer'));
        }

        return view('users.transfer', [
            'sourceUser' => $user,
            'assets' => $assets,
            'accessoryCheckouts' => $accessoryCheckouts,
            'licenseSeats' => $licenseSeats,
        ]);
    }

    public function store(TransferUserItemsRequest $request, User $user): RedirectResponse
    {
        $validated = $request->validated();
        $target = User::findOrFail($validated['target_user_id']);
        $note = $validated['note'];

        $result = DB::transaction(fn (): array => [
            'assets' => $this->transferAssets($validated['asset_ids'] ?? [], $user, $target, $note),
            'accessories' => $this->transferAccessories($validated['accessory_checkout_ids'] ?? [], $user, $target, $note),
            'licenses' => $this->transferLicenseSeats($validated['license_seat_ids'] ?? [], $user, $target, $note),
        ]);

        $flash = trans('admin/users/general.transfer.success', [
            'assets' => $result['assets']['count'],
            'accessories' => $result['accessories']['count'],
            'licenses' => $result['licenses']['count'],
            'target' => $target->display_name,
        ]);

        $redirect = redirect()->route('users.show', $target)->with('success', $flash);

        $skipped = array_merge(
            $result['assets']['skipped'],
            $result['accessories']['skipped'],
            $result['licenses']['skipped'],
        );

        if (! empty($skipped)) {
            $redirect->with('warning', trans('admin/users/general.transfer.some_skipped', [
                'count' => count($skipped),
            ]));
        }

        return $redirect;
    }

    /**
     * @return array{count: int, skipped: array<int, string>}
     */
    private function transferAssets(array $ids, User $source, User $target, ?string $note): array
    {
        $count = 0;
        $skipped = [];

        foreach ($ids as $assetId) {
            // Concurrency guard, same shape as Api\AssetsController::checkout.
            // Transfer walks source-owned assets and re-checks them out to the
            // target user. The checkinAsset + checkOut pair opens a window
            // where another operator's checkout could claim the asset between
            // the check-in and the target's re-checkout. Lock the row for the
            // duration of the transfer and re-verify source ownership + target
            // eligibility against the locked snapshot. Assets that have moved
            // since the caller loaded the transfer form are skipped.
            $asset = Asset::whereKey($assetId)->lockForUpdate()->first();
            if (! $asset || ! $this->assetBelongsToSource($asset, $source) || ! $asset->canCheckoutTo($target)) {
                $skipped[] = 'asset:'.$assetId;

                continue;
            }

            $seatsMovable = $asset->licenseseats->every(fn (LicenseSeat $seat): bool => ! $seat->unreassignable_seat
                && $seat->license?->reassignable
                && $seat->license->canCheckoutTo($target));
            if (! $seatsMovable) {
                $skipped[] = 'asset:'.$assetId;

                continue;
            }

            $this->checkInAsset($asset, $source, $note);
            $asset->checkOut($target, auth()->user(), date('Y-m-d H:i:s'), null, $note, $asset->name);
            $asset->licenseseats->each(function (LicenseSeat $seat) use ($target): void {
                $seat->update(['assigned_to' => $target->id]);
            });
            $count++;
        }

        return ['count' => $count, 'skipped' => $skipped];
    }

    /**
     * @return array{count: int, skipped: array<int, string>}
     */
    private function transferAccessories(array $ids, User $source, User $target, ?string $note): array
    {
        $count = 0;
        $skipped = [];

        foreach ($ids as $checkoutId) {
            // Lock the checkout row for the duration of the outer
            // transaction so two concurrent transfers of the same
            // AccessoryCheckout can't both pass the source-ownership
            // check and each create a replacement checkout. Rows that
            // have moved since the caller loaded the transfer form are
            // skipped. Mirrors the asset branch above.
            $checkout = AccessoryCheckout::with('accessory')
                ->whereKey($checkoutId)
                ->lockForUpdate()
                ->first();
            $accessory = $checkout?->accessory;
            if (! $this->accessoryCheckoutBelongsToSource($checkout, $source) || ! $accessory?->canCheckoutTo($target)) {
                $skipped[] = 'accessory:'.$checkoutId;

                continue;
            }

            $this->checkInAccessory($checkout, $accessory, $note);
            $this->checkOutAccessory($accessory, $target, $note);
            $count++;
        }

        return ['count' => $count, 'skipped' => $skipped];
    }

    /**
     * Non-reassignable licenses stay with the original assignee. Transferring
     * one would defeat the whole point of the flag, so we drop it into the
     * skipped bucket and surface a warning.
     *
     * @return array{count: int, skipped: array<int, string>}
     */
    private function transferLicenseSeats(array $ids, User $source, User $target, ?string $note): array
    {
        $count = 0;
        $skipped = [];

        foreach ($ids as $seatId) {
            // Lock the seat row for the duration of the outer transaction
            // so two concurrent transfers of the same license seat can't
            // both pass the source-ownership check. Same shape as the
            // asset and accessory branches above.
            $seat = LicenseSeat::with('license')
                ->whereKey($seatId)
                ->lockForUpdate()
                ->first();
            $license = $seat?->license;
            if (! $this->licenseSeatBelongsToSource($seat, $source) || ! $license?->reassignable || ! $license->canCheckoutTo($target)) {
                $skipped[] = 'license:'.$seatId;

                continue;
            }

            $this->transferLicenseSeat($seat, $source, $target, $note);
            $count++;
        }

        return ['count' => $count, 'skipped' => $skipped];
    }

    private function assetBelongsToSource(?Asset $asset, User $source): bool
    {
        return $asset !== null
            && (int) $asset->assigned_to === (int) $source->id
            && $asset->assigned_type === User::class;
    }

    private function accessoryCheckoutBelongsToSource(?AccessoryCheckout $checkout, User $source): bool
    {
        return $checkout !== null
            && (int) $checkout->assigned_to === (int) $source->id
            && $checkout->assigned_type === User::class;
    }

    private function licenseSeatBelongsToSource(?LicenseSeat $seat, User $source): bool
    {
        return $seat !== null
            && (int) $seat->assigned_to === (int) $source->id
            && $seat->asset_id === null;
    }

    private function checkInAsset(Asset $asset, User $source, ?string $note): void
    {

        $checkinAt = date('Y-m-d H:i:s');

        $asset->expected_checkin = null;
        $asset->last_checkin = $checkinAt;
        $asset->accepted = null;
        $asset->assignedTo()->dissociate();

        $asset->licenseseats->each(function (LicenseSeat $seat): void {
            $seat->update(['assigned_to' => null]);
        });

        $asset->setLogActionType(ActionType::CheckinFrom);
        $asset->setLogTarget($source);
        $asset->setLogNote($note);
        $asset->setLogActionDate($checkinAt);
        $asset->checkin_counter++;
        $asset->saveOrFail();

        event(new CheckoutableCheckedIn($asset, $source, auth()->user(), $note, $checkinAt));
    }

    private function checkInAccessory(AccessoryCheckout $checkout, Accessory $accessory, ?string $note): void
    {
        $source = $checkout->assignedTo;

        // You might think you need to clean up acceptances here but that
        // is going to be handled in the CheckoutableListener that
        // is run when the event below is fired.
        $checkout->delete();

        $accessory->logCheckin($source, $note);
        event(new CheckoutableCheckedIn($accessory, $source, auth()->user(), $note, date('Y-m-d H:i:s')));
    }

    private function checkOutAccessory(Accessory $accessory, User $target, ?string $note): void
    {
        $newCheckout = new AccessoryCheckout([
            'accessory_id' => $accessory->id,
            'assigned_to' => $target->id,
            'assigned_type' => User::class,
            'note' => $note,
        ]);
        $newCheckout->created_by = auth()->id();
        $newCheckout->save();

        $accessory->logCheckout($note, $target);
        event(new CheckoutableCheckedOut($accessory, $target, auth()->user(), $note, 1, false));
    }

    private function transferLicenseSeat(LicenseSeat $seat, User $source, User $target, ?string $note): void
    {
        CheckoutAcceptance::pending()
            ->where('checkoutable_type', LicenseSeat::class)
            ->where('checkoutable_id', $seat->id)
            ->where('assigned_to_id', $source->id)
            ->get()
            ->each(fn ($a) => $a->delete());

        $seat->assigned_to = null;
        $seat->setLogActionType(ActionType::CheckinFrom);
        $seat->setLogTarget($source);
        $seat->setLogNote($note);
        $seat->saveOrFail();
        event(new CheckoutableCheckedIn($seat, $source, auth()->user(), $note));

        $seat->assigned_to = $target->id;
        $seat->setLogActionType(ActionType::Checkout);
        $seat->setLogTarget($target);
        $seat->setLogNote($note);
        $seat->setLogQuantity(1);
        $seat->saveOrFail();
        event(new CheckoutableCheckedOut($seat, $target, auth()->user(), $note, 1, false));
    }
}
