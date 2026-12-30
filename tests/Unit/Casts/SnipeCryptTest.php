<?php

/**
 * Coverage for App\Casts\SnipeCrypt's encrypt/decrypt static helpers,
 * which replace direct Illuminate\Support\Facades\Crypt use across the
 * codebase. The write side serializes before encrypting, matching
 * Laravel's default so scalar types round-trip. The read side runs
 * decryptString() and then unserialize(..., ['allowed_classes' => false]),
 * so every object payload materializes as an inert
 * __PHP_Incomplete_Class instance that has no method dispatch path.
 *
 * The regression this protects against lets an actor with SQL-write
 * capability on an encrypted column (via a backup restore that pipes
 * raw dump SQL, a planted file at bootstrap/cache, etc.) encrypt a
 * crafted object payload under the install's APP_KEY and have it
 * execute code the next time any read decrypts the column.
 */

namespace Tests\Unit\Casts;

use App\Casts\SnipeCrypt;
use Illuminate\Support\Facades\Crypt;

class DestructorProbe
{
    public static int $destructed = 0;

    public string $marker = 'probe';

    public function __destruct()
    {
        self::$destructed++;
    }
}

beforeEach(function () {
    DestructorProbe::$destructed = 0;
});

test('new ciphertext round trips a plain string', function () {
    $cipher = SnipeCrypt::encrypt('super-secret');

    expect(SnipeCrypt::decrypt($cipher))->toBe('super-secret');
});

test('legacy serialized ciphertext decrypts to the inner string', function () {
    $legacy = Crypt::encrypt('old-secret');

    expect(SnipeCrypt::decrypt($legacy))->toBe('old-secret');
});

test('scalar types round trip through encrypt and decrypt', function () {
    expect(SnipeCrypt::decrypt(SnipeCrypt::encrypt(true)))->toBeTrue();
    expect(SnipeCrypt::decrypt(SnipeCrypt::encrypt(false)))->toBeFalse();
    expect(SnipeCrypt::decrypt(SnipeCrypt::encrypt(0)))->toBe(0);
    expect(SnipeCrypt::decrypt(SnipeCrypt::encrypt(null)))->toBeNull();
});

test('ciphertext wrapping an object cannot fire its destructor', function () {
    // Hand-construct the serialized bytes so the PHP VM never instantiates
    // a DestructorProbe. The counter must stay at zero through the full
    // round-trip. Under the pre-fix Crypt::decrypt() this would call
    // unserialize() on the plaintext and construct a live probe whose
    // destructor would fire when the result went out of scope. Through
    // SnipeCrypt::decrypt, allowed_classes => false materializes an
    // __PHP_Incomplete_Class instance that has no method dispatch path.
    $cls = DestructorProbe::class;
    $payload = 'O:'.strlen($cls).':"'.$cls.'":1:{s:6:"marker";s:5:"probe";}';
    $cipher = Crypt::encryptString($payload);

    SnipeCrypt::decrypt($cipher);

    expect(DestructorProbe::$destructed)->toBe(0);
});

test('legacy ciphertext wrapping an object decrypts without instantiating', function () {
    $cls = DestructorProbe::class;
    $innerPayload = 'O:'.strlen($cls).':"'.$cls.'":1:{s:6:"marker";s:5:"probe";}';
    $cipher = Crypt::encrypt($innerPayload);

    SnipeCrypt::decrypt($cipher);

    expect(DestructorProbe::$destructed)->toBe(0);
});

test('plaintext that is not valid serialization is returned verbatim', function () {
    // A ciphertext whose decrypted bytes are not a valid PHP serialization
    // must come back as the raw string rather than being silently
    // coerced to false.
    $cipher = Crypt::encryptString('not-a-serialized-value');

    expect(SnipeCrypt::decrypt($cipher))->toBe('not-a-serialized-value');
});

test('malformed ciphertext throws DecryptException', function () {
    SnipeCrypt::decrypt('not-a-real-ciphertext');
})->throws(\Illuminate\Contracts\Encryption\DecryptException::class);
