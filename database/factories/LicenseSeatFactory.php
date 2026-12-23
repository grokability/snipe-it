<?php

namespace Database\Factories;

use App\Models\Asset;
use App\Models\License;
use App\Models\LicenseSeat;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class LicenseSeatFactory extends Factory
{
    public function definition()
    {
        return [
            'license_id' => License::factory(),
            'unreassignable_seat' => false,
        ];
    }

    public function assignedToAsset(?Asset $asset = null)
    {
        return $this->state(function () use ($asset): array {
            return [
                'asset_id' => $asset->id ?? Asset::factory(),
            ];
        });
    }

    public function assignedToUser(?User $user = null)
    {
        return $this->state(function () use ($user): array {
            return [
                'assigned_to' => $user->id ?? User::factory(),
            ];
        });
    }

    public function reassignable()
    {
        return $this->afterMaking(function (LicenseSeat $seat): void {
            $seat->license->update(['reassignable' => true]);
        });
    }

    public function unreassignable()
    {
        return $this->afterMaking(function (LicenseSeat $seat): void {
            $seat->license->update(['reassignable' => false]);
        });
    }

    public function notReassignable()
    {
        return $this->afterMaking(function (LicenseSeat $seat): void {
            $seat->license->update(['reassignable' => false]);
        });
    }

    public function requiringAcceptance()
    {
        return $this->afterCreating(function ($seat): void {
            $seat->license->category->update(['require_acceptance' => 1]);
        });
    }
}
