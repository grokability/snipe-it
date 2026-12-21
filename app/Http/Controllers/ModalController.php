<?php

namespace App\Http\Controllers;

use App\Helpers\Helper;
use App\Models\AssetModel;
use App\Models\Category;
use App\Models\Company;
use App\Models\Location;
use App\Models\MaintenanceType;
use App\Models\Manufacturer;
use App\Models\PredefinedKit;
use App\Models\Statuslabel;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class ModalController extends Controller
{
    /**
     * The one source of truth for which modal types this endpoint
     * serves AND the authorization gate each one requires. A `type`
     * not in this map is 404. Every entry is `[ability, target]` for
     * `$this->authorize($ability, $target)`, except the kit-* entries
     * which carry the string `'kit'` as a sentinel and resolve the
     * target from the URL's `itemId` (since the gate is "can update
     * THIS kit", not a class-level check).
     *
     * `upload-file` and `add-note` are intentionally NOT in this map:
     * their blades are components with required `@props`
     * (`['itemType', 'itemId']` and `['type', 'id']`).
     *
     * @var array<string, array{0: string, 1: class-string}|array{0: 'kit'}>
     */
    private const MODAL_GATES = [
        'category' => ['create', Category::class],
        'company' => ['create', Company::class],
        'location' => ['create', Location::class],
        'maintenance-type' => ['create', MaintenanceType::class],
        'manufacturer' => ['create', Manufacturer::class],
        'model' => ['create', AssetModel::class],
        'statuslabel' => ['create', Statuslabel::class],
        'supplier' => ['create', Supplier::class],
        'user' => ['create', User::class],
        'kit-model' => ['kit'],
        'kit-license' => ['kit'],
        'kit-consumable' => ['kit'],
        'kit-accessory' => ['kit'],
    ];

    /**
     * Load the modal views after confirming the requested type is in
     * the gates map and the caller passes the type-specific policy
     * check. The map keeps type registration and authorization gate
     * in lockstep so a new modal type cannot be added without a gate.
     *
     * @version    v5.3.7-pre
     *
     * @author [Brady Wetherington] [<uberbrady@gmail.com>]
     * @author [A. Gianotto] [<snipe@snipe.net]
     *
     * @return View
     */
    public function show(Request $request, $type, $itemId = null)
    {
        if (!array_key_exists($type, self::MODAL_GATES)) {
            abort(404, 'Page not found');
        }

        $gate = self::MODAL_GATES[$type];

        if ($gate[0] === 'kit') {
            if (empty($itemId)) {
                abort(404, 'Kit modal requires a kit id');
            }
            $kit = PredefinedKit::findOrFail((int) $itemId);
            $this->authorize('update', $kit);
        } else {
            $this->authorize($gate[0], $gate[1]);
        }

        $view = view("blade.modals.{$type}");

        if ($type === 'statuslabel') {
            $view->with('statuslabel_types', Helper::statusTypeList($request->query('scope')));
        }

        if ($gate[0] === 'kit') {
            $view->with('kitId', $itemId);
        }

        return $view;
    }
}
