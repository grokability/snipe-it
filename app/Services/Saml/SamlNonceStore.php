<?php

namespace App\Services\Saml;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * SAML assertion-replay protection storage.
 */
class SamlNonceStore
{
    /**
     * Record a SAML assertion ID as used. Returns true on success,
     * false if the nonce was already recorded (replay). Other database
     * errors propagate.
     */
    public function recordAsUsed(string $nonce, Carbon $notValidAfter): bool
    {
        $inserted = DB::table('saml_nonces')->insertOrIgnore([
            'nonce' => $nonce,
            'not_valid_after' => $notValidAfter->copy()->setTimezone('UTC')->format('Y-m-d H:i:s'),
        ]);

        return $inserted === 1;
    }

    /**
     * Prune every nonce whose NotOnOrAfter has passed. Compares in
     * UTC so APP_TIMEZONE does not skew the cutoff.
     *
     * Returns the number of rows deleted.
     */
    public function clearExpired(): int
    {
        return DB::table('saml_nonces')
            ->where('not_valid_after', '<=', now('UTC')->format('Y-m-d H:i:s'))
            ->delete();
    }
}
