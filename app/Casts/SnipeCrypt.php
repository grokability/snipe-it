<?php

namespace App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

class SnipeCrypt implements CastsAttributes
{
    /**
     * Encrypt a scalar (or null) for storage.
     *
     * Laravel's Crypt::encrypt() serializes before encrypting, and its
     * Crypt::decrypt() unserializes after decrypting. That second step
     * is a gadget-chain sink the moment an attacker can get a chosen
     * ciphertext into the column (via a backup restore that pipes raw
     * dump SQL, a SQL-write primitive, or a direct file write under
     * bootstrap/cache). This helper and its decrypt() counterpart keep
     * the serialize-on-write shape so scalar types round-trip, but
     * route the read through allowed_classes => false so no object
     * can ever be instantiated from a stored ciphertext.
     */
    public static function encrypt(mixed $value): string
    {
        return Crypt::encrypt($value);
    }

    /**
     * Decrypt a stored ciphertext without instantiating any class.
     *
     * The decryption itself does not unserialize (decryptString).
     * The plaintext is then safely re-materialized via
     * unserialize(..., ['allowed_classes' => false]). That flag
     * tells PHP to deserialize scalars normally but to replace every
     * object payload with an __PHP_Incomplete_Class instance, which
     * has no destructor or magic-method path to the loaded Laravel
     * gadget chains. For plaintexts that are not valid PHP
     * serializations at all (a legacy encryptString() value, or an
     * attacker-planted raw blob), the raw string is returned so the
     * caller sees inert bytes rather than a type coercion to false.
     */
    public static function decrypt(string $cipher): mixed
    {
        $raw = Crypt::decryptString($cipher);

        $deserialized = @unserialize($raw, ['allowed_classes' => false]);

        // unserialize() returns false on parse failure AND for the
        // valid payload "b:0;" (serialized false). Disambiguate by
        // matching the one serialized-form that produces false.
        if ($deserialized === false && $raw !== 'b:0;') {
            return $raw;
        }

        return $deserialized;
    }

    /**
     * Cast the given value.
     *
     * Unused parameters are required by Laravel's CastsAttributes contract.
     *
     * @SuppressWarnings("PHPMD.UnusedFormalParameter")
     *
     * @param  array<string, mixed>  $attributes
     */
    public function get(Model $model, string $key, mixed $value, array $attributes): mixed
    {
        if ($value === null || $value === '') {
            return $value;
        }

        try {
            return self::decrypt($value);
        } catch (\Illuminate\Contracts\Encryption\DecryptException $exception) {
            return 'Error Decrypting: '.$exception->getMessage();
        }
    }

    /**
     * Prepare the given value for storage.
     *
     * Unused parameters are required by Laravel's CastsAttributes contract.
     *
     * @SuppressWarnings("PHPMD.UnusedFormalParameter")
     *
     * @param  array<string, mixed>  $attributes
     */
    public function set(Model $model, string $key, mixed $value, array $attributes): mixed
    {
        $value = is_array($value) ? implode(', ', $value) : $value;

        if (isset($attributes[$key]) && $attributes[$key] !== '') {
            try {
                $original = self::decrypt($attributes[$key]);
                if ($original === $value) {
                    return $attributes[$key];
                }
            } catch (\Illuminate\Contracts\Encryption\DecryptException) {
                // A replacement value can repair an unreadable encrypted field.
            }
        }

        return $value === null || $value === '' ? $value : self::encrypt($value);
    }
}
