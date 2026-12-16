<?php

namespace App\Actions\StatusLabels;

use App\Exceptions\ItemStillHasAssets;
use App\Models\CompanyableScope;
use App\Models\Statuslabel;

class DestroyStatuslabelAction
{
    /**
     * @throws ItemStillHasAssets
     */
    public static function run(Statuslabel $statuslabel): bool
    {
        // Status labels are global, so the still-in-use count must
        // walk every tenant's assets.
        $statuslabel->loadCount(['assets as assets_count' => fn($q) => $q->withoutGlobalScope(CompanyableScope::class)]);

        if ($statuslabel->assets_count > 0) {
            throw new ItemStillHasAssets($statuslabel);
        }

        $statuslabel->delete();

        return true;
    }
}
