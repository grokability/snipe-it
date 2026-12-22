<?php

namespace App\Actions\Manufacturers;

use App\Models\Manufacturer;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Wipe and repopulate the manufacturers table with the canonical
 * demo set (Apple, Microsoft, Dell, etc.) and copy the matching
 * logo images into the public uploads disk.
 *
 * Shared by the admin-driven "seed" button on the manufacturers
 * index and the CLI DatabaseSeeder entry. The web path passes
 * auth()->id() directly for `created_by`, which replaces the
 * pre-fix behavior where a seeder-side User lookup could fall back
 * to minting an activated admin account with the factory default
 * password. GHSA-v6xm-784v-76gg.
 */
class PopulateDefaultManufacturersAction
{
    public static function run(int $createdBy): void
    {
        Manufacturer::truncate();

        foreach (self::manufacturerStates() as $state) {
            Manufacturer::factory()->count(1)->{$state}()->create(['created_by' => $createdBy]);
        }

        self::replaceDemoImages();
    }

    /**
     * @return list<string>
     */
    private static function manufacturerStates(): array
    {
        return [
            'apple',
            'microsoft',
            'dell',
            'asus',
            'hp',
            'lenovo',
            'lg',
            'polycom',
            'adobe',
            'avery',
            'crucial',
            'samsung',
            'google',
            'huawei',
            'sony',
        ];
    }

    private static function replaceDemoImages(): void
    {
        $src = public_path('/img/demo/manufacturers/');
        $dst = 'manufacturers/';

        // Wipe every manufacturer-image file in the public uploads
        // dir before copying the demo set in.
        $disk = Storage::disk('public');
        foreach ($disk->files(rtrim($dst, '/')) as $del_file) {
            Log::debug('Deleting: '.$del_file);
            try {
                $disk->delete($del_file);
            } catch (\Exception $e) {
                Log::debug($e);
            }
        }

        $add_files = glob($src.'/*.*') ?: [];
        foreach ($add_files as $add_file) {
            $file_to_copy = str_replace($src, '', $add_file);
            Log::debug('Copying: '.$file_to_copy);
            try {
                Storage::disk('public')->put($dst.$file_to_copy, file_get_contents($src.$file_to_copy));
            } catch (\Exception $e) {
                Log::debug($e);
            }
        }
    }
}
