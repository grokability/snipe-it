<?php

namespace App\Services\Google;

use App\Models\User;
use Illuminate\Support\Facades\Log;
use Laravel\Socialite\Two\User as SocialiteUser;

/**
 * Maps a Google Socialite callback to an existing Snipe-IT user. This class
 * grants no privileges of its own.
 *
 * Identity is set to Google's stable `sub` claim, NOT the email
 * string. An email can be reassigned to a different Google account
 * over time (lapsed domains re-registered, Workspace tenancy
 * changes), so matching by email alone lets the current owner of a
 * victim's old address log in as the victim. Once a Snipe-IT user
 * has signed in via Google even once, their `google_subject` is
 * locked in and subsequent sign-ins must match that same subject. The
 * email+verified fallback runs only for users whose subject hasn't
 * been pinned yet.
 *
 * A callback that resolves to no existing user is rejected. There
 * is no just-in-time provisioning.
 */
class GoogleUserResolver
{
    public function resolve(SocialiteUser $socialUser): ?User
    {
        $subject = (string) $socialUser->getId();
        $email = (string) $socialUser->getEmail();
        $raw = $socialUser->getRaw();
        $emailVerified = ($raw['email_verified'] ?? null) === true;

        if ($subject === '' || $email === '') {
            Log::warning('[Google SSO] Callback missing sub or email claim');

            return null;
        }

        $subjectMatch = $this->findBySubject($subject);
        if ($subjectMatch !== null) {
            return $subjectMatch;
        }

        if (!$emailVerified) {
            Log::warning('[Google SSO] Rejected fallback: email not verified by Google', [
                'email' => $email,
            ]);

            return null;
        }

        return $this->fallbackUsernameMatch($email, $subject);
    }

    protected function findBySubject(string $subject): ?User
    {
        return User::where('google_subject', '=', $subject)
            ->whereNull('deleted_at')
            ->where('activated', '=', '1')
            ->first();
    }

    /**
     * Username-match fallback for users whose google_subject hasn't been
     * populated yet. Only runs when the callback's email is verified.
     */
    protected function fallbackUsernameMatch(string $email, string $subject): ?User
    {
        $user = User::where('username', '=', $email)
            ->whereNull('deleted_at')
            ->first();

        $verified = User::verifyExactUsernameMatch($user, $email);
        if ($verified === null) {
            Log::warning('[Google SSO] No active Snipe-IT user for callback', [
                'email' => $email,
            ]);

            return null;
        }

        // The fallback exists for users whose google_subject has not
        // yet been populated. If the matched user already carries a
        // subject pin and the callback's subject does not match, the
        // callback belongs to a different Google account (a Google
        // account that was deleted and whose address was reassigned
        // to a different person). Refusing here keeps a reassigned
        // Google address from silently taking over an existing
        // Snipe-IT account.
        $pinnedSubject = $verified->google_subject;
        if (is_string($pinnedSubject) && $pinnedSubject !== '' && !hash_equals($pinnedSubject, $subject)) {
            Log::warning('[Google SSO] Rejected fallback: user already pinned to a different subject', [
                'username' => $verified->username,
            ]);

            return null;
        }

        $this->pinSubject($verified, $subject);

        return $verified;
    }

    /**
     * Write google_subject back to the user after a successful fallback
     * match so the next sign-in goes through the subject path and the
     * email fallback never fires again for this user.
     */
    protected function pinSubject(User $user, string $subject): void
    {
        if ($user->google_subject === $subject) {
            return;
        }

        // Defense in depth. The caller should have already refused a
        // subject rebind, but a future caller that skips the guard
        // must not silently overwrite an existing non-matching
        // subject.
        $existingSubject = $user->google_subject;
        if (is_string($existingSubject) && $existingSubject !== '' && !hash_equals($existingSubject, $subject)) {
            Log::warning('[Google SSO] Refused to overwrite existing subject binding', [
                'username' => $user->username,
            ]);

            return;
        }

        $user->google_subject = $subject;
        $user->saveQuietly();
    }
}
