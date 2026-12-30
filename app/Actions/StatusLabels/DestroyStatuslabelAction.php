<?php

namespace App\Actions\StatusLabels;

use App\Exceptions\ItemStillHasAssets;
use App\Models\CompanyableScope;
use App\Models\Statuslabel;
use Illuminate\Support\Facades\DB;

class DestroyStatuslabelAction
{
    /**
     * @throws ItemStillHasAssets
     */
    public static function run(Statuslabel $statuslabel): bool
    {
        return DB::transaction(function () use ($statuslabel): bool {
            $locked = Statuslabel::whereKey($statuslabel->getKey())->lockForUpdate()->first();
            if (! $locked || $locked->trashed()) {
                return false;
            }

            $locked->loadCount(['assets as assets_count' => fn ($q) => $q->withoutGlobalScope(CompanyableScope::class)]);

            if ($locked->assets_count > 0) {
                throw new ItemStillHasAssets($locked);
            }

            if ($locked->delete() !== true) {
                throw new \RuntimeException('Failed to delete statuslabel '.$locked->id);
            }

            return true;
        });
    }
}
