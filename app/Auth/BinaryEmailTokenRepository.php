<?php

namespace App\Auth;

use Illuminate\Auth\Passwords\DatabaseTokenRepository;
use Illuminate\Contracts\Auth\CanResetPassword as CanResetPasswordContract;

/**
 * Laravel's DatabaseTokenRepository looks up stored reset tokens via
 * `WHERE email = ?` against the `password_resets` table. On MySQL and
 * MariaDB with the default `utf8mb4_unicode_ci` collation, that match
 * is case-folded AND accent-folded, so `jose@example.com` and
 * `josé@example.com` are treated as the same key for lookup purposes
 * even though they are two different mailboxes owned by two different
 * people.
 *
 * Combined with the fact that `password_resets` has no user-id column,
 * that lets an actor who can set an email address on any account
 * they control (users.create / users.edit / import) plant a token row
 * whose stored email collates equal to a higher-privilege user's email
 * on an attacker-registered domain (e.g. IDN `acmé-lab.test`), request
 * a legitimate reset for THAT account, and then submit the resulting
 * token against `username=<superuser>` on `/password/reset`. The
 * broker resolves the victim by username, looks up the token by the
 * VICTIM'S email (collation-folded), returns the attacker's row, the
 * hash check passes, and the victim's password is set to the
 * attacker's value.
 *
 * This repository overrides `exists()` to walk every candidate row
 * the collation-folded WHERE returns and only accept a row whose
 * stored email is byte-identical (hash_equals) to the submitting
 * user's email. Non-matching collation-folded rows are skipped even
 * if their hashed token matches the submitted plaintext.
 */
class BinaryEmailTokenRepository extends DatabaseTokenRepository
{
    public function exists(CanResetPasswordContract $user, #[\SensitiveParameter] $token)
    {
        $email = (string) $user->getEmailForPasswordReset();
        if ($email === '') {
            return false;
        }

        foreach ($this->getTable()->where('email', $email)->get() as $record) {
            $record = (array) $record;
            if (! hash_equals((string) $record['email'], $email)) {
                continue;
            }
            if ($this->tokenExpired($record['created_at'])) {
                continue;
            }
            if ($this->hasher->check($token, $record['token'])) {
                return true;
            }
        }

        return false;
    }

    public function recentlyCreatedToken(CanResetPasswordContract $user)
    {
        $email = (string) $user->getEmailForPasswordReset();
        if ($email === '') {
            return false;
        }

        foreach ($this->getTable()->where('email', $email)->get() as $record) {
            $record = (array) $record;
            if (! hash_equals((string) $record['email'], $email)) {
                continue;
            }
            if ($this->tokenRecentlyCreated($record['created_at'])) {
                return true;
            }
        }

        return false;
    }
}
