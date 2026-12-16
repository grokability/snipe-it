<?php

namespace Database\Seeders;

use App\Actions\Manufacturers\PopulateDefaultManufacturersAction;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * CLI entry point for the canonical manufacturer demo set. Called
 * from DatabaseSeeder. The web-admin "seed" button on the
 * manufacturers index uses the shared Action directly and does not
 * go through this seeder.
 */
class ManufacturerSeeder extends Seeder
{
    public function run(): void
    {
        // CLI seeding runs without an authenticated user, so resolve
        // a superuser from the DB without the FMCS scope. Fail
        // closed if none exists rather than minting a known-password
        // account (the pre-fix fallback shape).
        $admin = User::withoutGlobalScopes()
            ->where('permissions->superuser', '1')
            ->first();

        if (! $admin) {
            throw new \RuntimeException('ManufacturerSeeder requires an existing superuser. Create one through the setup wizard first.');
        }

        PopulateDefaultManufacturersAction::run($admin->id);
    }
}
