<?php

use App\Livewire\LdapSettings;
use App\Models\Group;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;

/**
 * Feature coverage for the multi-step LDAP wizard (App\Livewire\LdapSettings).
 *
 * Buckets covered:
 *  - authorization (superadmin gate)
 *  - mount state hydration + password non-round-trip guarantee
 *  - URL/session-backed wizard nav clamping
 *  - per-step syntax validation
 *  - password reuse-persisted logic on step 2
 *  - SSRF filter on step 1 (private IP rejection)
 *  - rate limiting on the test-network path
 *  - TLS pair validation
 *  - step 4 business logic (ldap_enabled forced true, group exists rule)
 *  - disableLdap / finishWizard
 *  - audit log routing to the 'admin' log channel (not action_logs)
 *  - trim-on-updated for whitespace-padded values
 *
 * Not covered here (out of scope for the offline suite):
 *  - real LDAP protocol chatter (bind + search against a live directory)
 */
function actAsSuperuser(): User
{
    $user = User::factory()->superuser()->create();
    test()->actingAs($user);

    return $user;
}

function ensureSetting(array $overrides = []): Setting
{
    // Reset the Setting singleton cache. Setting::getSettings()
    // memoizes into a public static \$_cache, and any prior test
    // (or the framework boot) that touched Setting::first() before
    // this test's factory ran will otherwise hand back a stale row.
    Setting::$_cache = null;

    $setting = Setting::first() ?? Setting::factory()->create();

    // Setting's \$fillable is restrictive (site_name, email_domain,
    // and a handful of others). LDAP fields are NOT fillable, so
    // fill() / factory create() would silently drop them. forceFill
    // + save writes them directly.
    if ($overrides) {
        $setting->forceFill($overrides)->save();
        $setting = $setting->fresh();
    }

    // Prime the singleton cache with the row we just wrote so any
    // in-test call to Setting::getSettings() picks up our values.
    Setting::$_cache = $setting;

    return $setting;
}

// === Authorization =====================================================

test('mount forbids non superadmin', function () {
    $this->actingAs(User::factory()->create());
    ensureSetting();

    // Livewire captures the abort(403) from mount() and surfaces it
    // as a 403 status on the testable rather than rethrowing the
    // HttpException. Match the wire test harness's shape, not the
    // raw exception class.
    Livewire::test(LdapSettings::class)
        ->assertStatus(403);
});

test('mount allows superadmin', function () {
    actAsSuperuser();
    ensureSetting();

    Livewire::test(LdapSettings::class)
        ->assertStatus(200);
});

// === Mount / initial state =============================================

test('mount hydrates persisted settings into props', function () {
    actAsSuperuser();
    ensureSetting([
        'ldap_enabled' => 1,
        'ldap_server' => 'ldaps://ldap.example.com',
        'is_ad' => 1,
        'ad_domain' => 'example.com',
        'ldap_uname' => 'cn=admin,dc=example,dc=com',
        'ldap_basedn' => 'ou=users,dc=example,dc=com',
        'ldap_username_field' => 'samaccountname',
        'ldap_fname_field' => 'givenname',
    ]);

    Livewire::test(LdapSettings::class)
        ->assertSet('ldap_enabled', true)
        ->assertSet('ldap_server', 'ldaps://ldap.example.com')
        ->assertSet('is_ad', true)
        ->assertSet('ad_domain', 'example.com')
        ->assertSet('ldap_uname', 'cn=admin,dc=example,dc=com')
        ->assertSet('ldap_basedn', 'ou=users,dc=example,dc=com')
        ->assertSet('ldap_username_field', 'samaccountname')
        ->assertSet('ldap_fname_field', 'givenname');
});

test('mount never hydrates persisted password', function () {
    actAsSuperuser();
    ensureSetting([
        'ldap_pword' => Crypt::encrypt('supersecret'),
        'ldap_uname' => 'cn=admin,dc=example,dc=com',
    ]);

    // Even with an encrypted password on disk, the Livewire prop
    // must be empty so the plaintext never crosses the wire.
    Livewire::test(LdapSettings::class)
        ->assertSet('ldap_pword', '');
});

// === Wizard navigation =================================================

test('go to step forward blocked past highest reached', function () {
    actAsSuperuser();
    ensureSetting();

    Livewire::test(LdapSettings::class)
        ->assertSet('currentStep', 1)
        ->call('goToStep', 3)
        ->assertSet('currentStep', 1);
});

test('go to step backward allowed', function () {
    actAsSuperuser();
    ensureSetting();

    Livewire::test(LdapSettings::class)
        ->set('highestStepReached', 3)
        ->set('currentStep', 3)
        ->call('goToStep', 2)
        ->assertSet('currentStep', 2);
});

test('go to step reverts dirty props to persisted', function () {
    actAsSuperuser();

    // Persisted state has the mapping fields filled in.
    ensureSetting([
        'ldap_username_field' => 'uid',
        'ldap_fname_field' => 'givenname',
        'ldap_email' => 'mail',
    ]);

    Livewire::test(LdapSettings::class)
        ->set('highestStepReached', 3)
        ->set('currentStep', 3)
        // Simulate the user clearing fields (this flips dirty=true
        // via the updated() hook).
        ->set('ldap_email', '')
        ->set('ldap_fname_field', '')
        ->assertSet('dirty', true)
        // User clicks the stepper to jump to step 1. The confirm
        // dialog is client-side, so the server-side goToStep call
        // is what actually fires.
        ->call('goToStep', 1)
        ->assertSet('currentStep', 1)
        ->assertSet('dirty', false)
        // Cleared fields should be restored from the persisted row
        // so walking back forward and saving does not silently
        // overwrite them with empties.
        ->assertSet('ldap_email', 'mail')
        ->assertSet('ldap_fname_field', 'givenname')
        ->assertSet('ldap_username_field', 'uid');
});

test('url step param clamps to highest reached on mount', function () {
    actAsSuperuser();
    ensureSetting();

    // Simulate ?step=4 with no session progress. Should clamp to 1.
    Livewire::withQueryParams(['step' => 4])
        ->test(LdapSettings::class)
        ->assertSet('currentStep', 1);
});

test('mount lands on step 5 when ldap already enabled', function () {
    actAsSuperuser();
    ensureSetting(['ldap_enabled' => 1]);

    // No URL step param. LDAP is on. Should land on the completion
    // screen (step 5) with the full wizard unlocked.
    Livewire::test(LdapSettings::class)
        ->assertSet('currentStep', 5)
        ->assertSet('highestStepReached', 5);
});

test('mount honors explicit url step when ldap enabled', function () {
    actAsSuperuser();
    ensureSetting(['ldap_enabled' => 1]);

    // Explicit ?step=2 with ldap_enabled=1 should NOT get bumped up
    // to step 5. Return visitors need to be able to jump back to
    // earlier steps to edit config.
    Livewire::withQueryParams(['step' => 2])
        ->test(LdapSettings::class)
        ->assertSet('currentStep', 2)
        ->assertSet('highestStepReached', 5);
});

test('mount starts at step 1 when ldap disabled', function () {
    actAsSuperuser();
    ensureSetting(['ldap_enabled' => 0]);

    Livewire::test(LdapSettings::class)
        ->assertSet('currentStep', 1)
        ->assertSet('highestStepReached', 1);
});

test('mount clamps highest step when persisted server is blank', function () {
    $user = actAsSuperuser();
    ensureSetting(['ldap_enabled' => 0, 'ldap_server' => '']);

    session()->put('ldap_wizard_highest_step:'.$user->id, 4);

    Livewire::test(LdapSettings::class)
        ->assertSet('currentStep', 1)
        ->assertSet('highestStepReached', 1);
});

test('mount clamps highest step when persisted basedn is blank', function () {
    $user = actAsSuperuser();
    ensureSetting(['ldap_enabled' => 0, 'ldap_server' => 'ldaps://ldap.example.com', 'ldap_basedn' => '']);

    session()->put('ldap_wizard_highest_step:'.$user->id, 4);

    Livewire::test(LdapSettings::class)
        ->assertSet('highestStepReached', 2);
});

// === Step 1 syntax =====================================================

test('step1 requires ldap server', function () {
    actAsSuperuser();
    ensureSetting();

    Livewire::test(LdapSettings::class)
        ->set('ldap_server', '')
        ->call('saveAndAdvance')
        ->assertHasErrors(['ldap_server' => 'required']);
});

test('step1 ldap server must start with ldap scheme', function () {
    actAsSuperuser();
    ensureSetting();

    Livewire::test(LdapSettings::class)
        ->set('ldap_server', 'https://example.com')
        ->call('saveAndAdvance')
        ->assertHasErrors(['ldap_server' => 'starts_with']);
});

test('step1 ad domain required when is ad checked', function () {
    actAsSuperuser();
    ensureSetting();

    Livewire::test(LdapSettings::class)
        ->set('ldap_server', 'ldap://ldap.example.com')
        ->set('is_ad', true)
        ->set('ad_domain', '')
        ->call('saveAndAdvance')
        ->assertHasErrors(['ad_domain']);
});

test('step1 unchecking is ad clears ad domain', function () {
    // Blade renders the ad_domain input inside @if ($is_ad), so once
    // the user unchecks the AD toggle the field disappears from the
    // page. The bound Livewire prop still carries the previously-
    // typed value though, and would write back to the persisted
    // Setting on save. Clear on toggle so component state matches
    // what the user sees.
    actAsSuperuser();
    ensureSetting();

    Livewire::test(LdapSettings::class)
        ->set('is_ad', true)
        ->set('ad_domain', 'example.com')
        ->assertSet('ad_domain', 'example.com')
        ->set('is_ad', false)
        ->assertSet('ad_domain', '');
});

test('step1 tls pair xor key without cert blocks advance', function () {
    actAsSuperuser();
    ensureSetting();

    Livewire::test(LdapSettings::class)
        ->set('ldap_server', 'ldap://ldap.example.com')
        ->set('ldap_client_tls_key', "-----BEGIN PRIVATE KEY-----\nfake\n-----END PRIVATE KEY-----")
        ->set('ldap_client_tls_cert', '')
        // canAdvance false because of the XOR rule, so no click reaches
        // saveStep1 anyway. Assert via canAdvance directly.
        ->assertSet('canAdvance', false);
});

test('step1 tls key junk pem rejected', function () {
    actAsSuperuser();
    ensureSetting();

    Livewire::test(LdapSettings::class)
        ->set('ldap_server', 'ldap://ldap.example.com')
        ->set('ldap_client_tls_key', 'not a real pem')
        ->set('ldap_client_tls_cert', 'also not a real pem')
        ->call('saveAndAdvance')
        ->assertHasErrors(['ldap_client_tls_key', 'ldap_client_tls_cert']);
});

// === Step 1 SSRF filter ================================================

test('step1 rejects localhost as private ip', function () {
    actAsSuperuser();
    ensureSetting();
    config(['app.test_allow_private_ips' => false]);

    Livewire::test(LdapSettings::class)
        ->set('ldap_server', 'ldap://localhost')
        ->call('saveAndAdvance')
        ->assertHasErrors(['ldap_server']);
});

test('step1 rejects rfc1918 address', function () {
    actAsSuperuser();
    ensureSetting();
    config(['app.test_allow_private_ips' => false]);

    Livewire::test(LdapSettings::class)
        ->set('ldap_server', 'ldap://192.168.1.10')
        ->call('saveAndAdvance')
        ->assertHasErrors(['ldap_server']);
});

test('step1 rejects cloud metadata address', function () {
    actAsSuperuser();
    ensureSetting();
    config(['app.test_allow_private_ips' => false]);

    Livewire::test(LdapSettings::class)
        ->set('ldap_server', 'ldap://169.254.169.254')
        ->call('saveAndAdvance')
        ->assertHasErrors(['ldap_server']);
});

// === Step 1 rate limit =================================================

test('step1 rate limit blocks after ten attempts', function () {
    $user = actAsSuperuser();
    ensureSetting();

    // Hit the same rate-limit key the wizard uses so we exhaust the
    // budget without needing to spam real save calls.
    $key = 'ldap-test-step1:'.$user->id;
    for ($i = 0; $i < 10; $i++) {
        RateLimiter::hit($key, 60);
    }

    // The 11th test would fail rate-limit. Use a routable-looking
    // public host so the code reaches the rate-limit check (it
    // runs after IP policy for private-IP-safe servers, but
    // rate limit is checked BEFORE the LDAP connect).
    Livewire::test(LdapSettings::class)
        ->set('ldap_server', 'ldap://ldap.forumsys.com')
        ->call('saveAndAdvance')
        ->assertSet('testStatus', 'error');
});

// === Step 2 syntax + password reuse ====================================

test('step2 requires bind username basedn and auth filter', function () {
    actAsSuperuser();
    ensureSetting();

    Livewire::test(LdapSettings::class)
        ->set('highestStepReached', 2)
        ->set('currentStep', 2)
        ->set('ldap_uname', '')
        ->set('ldap_pword', '')
        ->set('ldap_basedn', '')
        ->set('ldap_auth_filter_query', '')
        ->call('saveAndAdvance')
        ->assertHasErrors(['ldap_uname', 'ldap_pword', 'ldap_basedn', 'ldap_auth_filter_query']);
});

test('step2 password optional when uname unchanged and persisted', function () {
    actAsSuperuser();
    ensureSetting([
        'ldap_uname' => 'cn=admin,dc=example,dc=com',
        'ldap_pword' => Crypt::encrypt('persistedsecret'),
    ]);

    // Uname matches persisted, pword left blank on the form. The
    // password rule should not fire.
    Livewire::test(LdapSettings::class)
        ->set('highestStepReached', 2)
        ->set('currentStep', 2)
        ->set('ldap_uname', 'cn=admin,dc=example,dc=com')
        ->set('ldap_pword', '')
        ->set('ldap_basedn', 'ou=users,dc=example,dc=com')
        ->set('ldap_auth_filter_query', 'uid=')
        ->call('saveAndAdvance')
        ->assertHasNoErrors(['ldap_pword']);
});

test('step2 password required when uname changed', function () {
    actAsSuperuser();
    ensureSetting([
        'ldap_uname' => 'cn=oldadmin,dc=example,dc=com',
        'ldap_pword' => Crypt::encrypt('persistedsecret'),
    ]);

    Livewire::test(LdapSettings::class)
        ->set('highestStepReached', 2)
        ->set('currentStep', 2)
        ->set('ldap_uname', 'cn=newadmin,dc=example,dc=com')
        ->set('ldap_pword', '')
        ->set('ldap_basedn', 'ou=users,dc=example,dc=com')
        ->set('ldap_auth_filter_query', 'uid=')
        ->call('saveAndAdvance')
        ->assertHasErrors(['ldap_pword']);
});

test('step2 base dn equal to bind dn rejected', function () {
    actAsSuperuser();
    ensureSetting();

    Livewire::test(LdapSettings::class)
        ->set('highestStepReached', 2)
        ->set('currentStep', 2)
        ->set('ldap_uname', 'cn=read-only-admin,dc=example,dc=com')
        ->set('ldap_pword', 'anything')
        ->set('ldap_basedn', 'cn=read-only-admin,dc=example,dc=com')
        ->set('ldap_auth_filter_query', 'uid=')
        ->call('saveAndAdvance')
        ->assertHasErrors(['ldap_basedn']);
});

test('step2 base dn equal to bind dn normalizes case and whitespace', function () {
    actAsSuperuser();
    ensureSetting();

    // Different case + varying whitespace around commas should still
    // trip the guard, since directories are case-insensitive on DN
    // comparisons and comma-adjacent whitespace is not significant.
    Livewire::test(LdapSettings::class)
        ->set('highestStepReached', 2)
        ->set('currentStep', 2)
        ->set('ldap_uname', 'cn=admin,dc=example,dc=com')
        ->set('ldap_pword', 'anything')
        ->set('ldap_basedn', 'CN=Admin, DC=Example, DC=Com')
        ->set('ldap_auth_filter_query', 'uid=')
        ->call('saveAndAdvance')
        ->assertHasErrors(['ldap_basedn']);
});

test('step2 base dn that is a parent of bind dn is allowed', function () {
    actAsSuperuser();
    ensureSetting([
        'ldap_uname' => 'cn=admin,dc=example,dc=com',
        'ldap_pword' => Crypt::encrypt('persistedsecret'),
    ]);

    // The normal, correct relationship: bind DN lives under the base
    // DN. Should pass the base-DN-equals-bind-DN closure.
    Livewire::test(LdapSettings::class)
        ->set('highestStepReached', 2)
        ->set('currentStep', 2)
        ->set('ldap_uname', 'cn=admin,dc=example,dc=com')
        ->set('ldap_pword', '')
        ->set('ldap_basedn', 'dc=example,dc=com')
        ->set('ldap_auth_filter_query', 'uid=')
        ->call('saveAndAdvance')
        ->assertHasNoErrors(['ldap_basedn']);
});

test('step2 filter with leading paren rejected', function () {
    actAsSuperuser();
    ensureSetting([
        'ldap_uname' => 'cn=admin,dc=example,dc=com',
        'ldap_pword' => Crypt::encrypt('persistedsecret'),
    ]);

    Livewire::test(LdapSettings::class)
        ->set('highestStepReached', 2)
        ->set('currentStep', 2)
        ->set('ldap_uname', 'cn=admin,dc=example,dc=com')
        ->set('ldap_pword', '')
        ->set('ldap_basedn', 'ou=users,dc=example,dc=com')
        ->set('ldap_filter', '(cn=*)')
        ->set('ldap_auth_filter_query', 'uid=')
        ->call('saveAndAdvance')
        ->assertHasErrors(['ldap_filter']);
});

// === Step 3 syntax =====================================================

test('step3 requires username and first name mapping', function () {
    actAsSuperuser();
    ensureSetting();

    Livewire::test(LdapSettings::class)
        ->set('highestStepReached', 3)
        ->set('currentStep', 3)
        ->set('ldap_username_field', '')
        ->set('ldap_fname_field', '')
        ->call('saveAndAdvance')
        ->assertHasErrors(['ldap_username_field', 'ldap_fname_field']);
});

test('step3 username field rejects camelcase samaccountname', function () {
    actAsSuperuser();
    ensureSetting();

    Livewire::test(LdapSettings::class)
        ->set('highestStepReached', 3)
        ->set('currentStep', 3)
        ->set('ldap_username_field', 'sAMAccountName')
        ->set('ldap_fname_field', 'givenname')
        ->call('saveAndAdvance')
        ->assertHasErrors(['ldap_username_field']);
});

test('step3 persists blank optional mappings as null not empty string', function () {
    actAsSuperuser();
    ensureSetting([
        'ldap_active_flag' => 'preexisting',
        'ldap_dept' => 'preexisting',
        'ldap_email' => 'preexisting',
    ]);

    Livewire::test(LdapSettings::class)
        ->set('highestStepReached', 3)
        ->set('currentStep', 3)
        ->set('ldap_username_field', 'uid')
        ->set('ldap_fname_field', 'givenname')
        ->set('ldap_lname_field', '')
        ->set('ldap_display_name', '')
        ->set('ldap_email', '')
        ->set('ldap_emp_num', '')
        ->set('ldap_phone_field', '')
        ->set('ldap_mobile', '')
        ->set('ldap_jobtitle', '')
        ->set('ldap_manager', '')
        ->set('ldap_dept', '')
        ->set('ldap_address', '')
        ->set('ldap_city', '')
        ->set('ldap_state', '')
        ->set('ldap_zip', '')
        ->set('ldap_country', '')
        ->set('ldap_location', '')
        ->set('ldap_active_flag', '')
        ->call('saveAndAdvance');

    Setting::$_cache = null;
    $saved = Setting::getSettings();

    $optionalMappings = [
        'ldap_lname_field',
        'ldap_display_name',
        'ldap_email',
        'ldap_emp_num',
        'ldap_phone_field',
        'ldap_mobile',
        'ldap_jobtitle',
        'ldap_manager',
        'ldap_dept',
        'ldap_address',
        'ldap_city',
        'ldap_state',
        'ldap_zip',
        'ldap_country',
        'ldap_location',
        'ldap_active_flag',
    ];
    foreach ($optionalMappings as $field) {
        expect($saved->{$field})->toBeNull("Expected blank {$field} to persist as null, got ".var_export($saved->{$field}, true));
    }
});

test('step3 whitespace only optional mapping persists as null', function () {
    // Defense-in-depth: a user who pastes a stray space / tab into
    // an optional mapping field should get the same null-stored
    // result as a user who left it empty.
    actAsSuperuser();
    ensureSetting();

    Livewire::test(LdapSettings::class)
        ->set('highestStepReached', 3)
        ->set('currentStep', 3)
        ->set('ldap_username_field', 'uid')
        ->set('ldap_fname_field', 'givenname')
        ->set('ldap_active_flag', "   \t  ")
        ->call('saveAndAdvance');

    Setting::$_cache = null;
    expect(Setting::getSettings()->ldap_active_flag)->toBeNull();
});

test('step3 populated optional mapping is preserved', function () {
    // Baseline for the null-coerce path: a non-blank value trimmed
    // of surrounding whitespace must survive the save.
    actAsSuperuser();
    ensureSetting();

    Livewire::test(LdapSettings::class)
        ->set('highestStepReached', 3)
        ->set('currentStep', 3)
        ->set('ldap_username_field', 'uid')
        ->set('ldap_fname_field', 'givenname')
        ->set('ldap_active_flag', 'useraccountcontrol')
        ->set('ldap_dept', 'department')
        ->call('saveAndAdvance');

    Setting::$_cache = null;
    $saved = Setting::getSettings();
    expect($saved->ldap_active_flag)->toBe('useraccountcontrol');
    expect($saved->ldap_dept)->toBe('department');
});

// === Step 4 business logic =============================================

test('step4 forces ldap enabled true on save', function () {
    actAsSuperuser();
    ensureSetting(['ldap_enabled' => 0]);

    Livewire::test(LdapSettings::class)
        ->set('highestStepReached', 4)
        ->set('currentStep', 4)
        ->set('ldap_default_group', null)
        ->set('custom_forgot_pass_url', '')
        ->call('saveAndAdvance');

    expect(Setting::getSettings()->ldap_enabled)->toBe('1');
});

test('step4 advances to completion step after save', function () {
    actAsSuperuser();
    ensureSetting();

    Livewire::test(LdapSettings::class)
        ->set('highestStepReached', 4)
        ->set('currentStep', 4)
        ->set('ldap_default_group', null)
        ->call('saveAndAdvance')
        ->assertSet('currentStep', 5)
        ->assertSet('highestStepReached', 5);
});

test('step4 default group must exist in permission groups', function () {
    actAsSuperuser();
    ensureSetting();

    Livewire::test(LdapSettings::class)
        ->set('highestStepReached', 4)
        ->set('currentStep', 4)
        ->set('ldap_default_group', 999_999)
        ->call('saveAndAdvance')
        ->assertHasErrors(['ldap_default_group']);
});

test('step4 default group accepts real group id', function () {
    actAsSuperuser();
    ensureSetting();
    $group = Group::factory()->create();

    Livewire::test(LdapSettings::class)
        ->set('highestStepReached', 4)
        ->set('currentStep', 4)
        ->set('ldap_default_group', $group->id)
        ->call('saveAndAdvance')
        ->assertHasNoErrors(['ldap_default_group']);

    expect((int) Setting::getSettings()->ldap_default_group)->toBe($group->id);
});

test('step4 custom forgot pass url must be valid url', function () {
    actAsSuperuser();
    ensureSetting();

    Livewire::test(LdapSettings::class)
        ->set('highestStepReached', 4)
        ->set('currentStep', 4)
        ->set('custom_forgot_pass_url', 'not a url')
        ->call('saveAndAdvance')
        ->assertHasErrors(['custom_forgot_pass_url']);
});

// === disableLdap =======================================================

test('disable ldap flips flag and redirects', function () {
    actAsSuperuser();
    ensureSetting([
        'ldap_enabled' => 1,
        'ldap_server' => 'ldaps://ldap.example.com',
        'ldap_uname' => 'cn=admin,dc=example,dc=com',
    ]);

    Livewire::test(LdapSettings::class)
        ->call('disableLdap')
        ->assertRedirect(route('settings.index'));

    $fresh = Setting::getSettings();
    expect((string) $fresh->ldap_enabled)->toBe('0');

    // Other settings preserved so the wizard can re-enable later
    // without the user re-entering everything.
    expect($fresh->ldap_server)->toBe('ldaps://ldap.example.com');
    expect($fresh->ldap_uname)->toBe('cn=admin,dc=example,dc=com');
});

test('disable ldap clears wizard progress session key', function () {
    $user = actAsSuperuser();
    ensureSetting(['ldap_enabled' => 1]);

    $key = 'ldap_wizard_highest_step:'.$user->id;
    session()->put($key, 4);

    Livewire::test(LdapSettings::class)
        ->call('disableLdap');

    expect(session()->has($key))->toBeFalse();
});

// === finishWizard ======================================================

test('finish wizard clears progress and redirects', function () {
    $user = actAsSuperuser();
    ensureSetting();

    $key = 'ldap_wizard_highest_step:'.$user->id;
    session()->put($key, 5);

    Livewire::test(LdapSettings::class)
        ->call('finishWizard')
        ->assertRedirect(route('settings.index'));

    expect(session()->has($key))->toBeFalse();
});

// === Audit log routing =================================================

test('test run writes to admin log channel not action logs', function () {
    actAsSuperuser();
    ensureSetting();
    config(['app.test_allow_private_ips' => false]);

    // Spy the admin channel so we can assert against calls without
    // suppressing them entirely (info() would still hit file otherwise).
    Log::shouldReceive('channel')->with('admin')->andReturnSelf();
    Log::shouldReceive('info')
        ->once()
        ->with('ldap_wizard.test', \Mockery::on(function ($context) {
            return isset($context['step'], $context['action_type'], $context['status'], $context['server'], $context['user_id'], $context['message']);
        }));

    // Trigger a step-1 test that will fail on the SSRF gate, which
    // still routes through recordFieldError -> writeTestAuditLog.
    Livewire::test(LdapSettings::class)
        ->set('ldap_server', 'ldap://localhost')
        ->call('saveAndAdvance');

    // Belt-and-suspenders: nothing should have landed in action_logs
    // for this wizard action (only rows that pre-exist from factories
    // would be here). Assert the action_type wasn't written.
    $this->assertDatabaseMissing('action_logs', [
        'action_type' => 'ldap connection test',
    ]);
});

// === Trimming ==========================================================

test('updated trims whitespace padded values', function () {
    actAsSuperuser();
    ensureSetting();

    Livewire::test(LdapSettings::class)
        ->set('ldap_server', '  ldap://ldap.example.com  ')
        ->assertSet('ldap_server', 'ldap://ldap.example.com')
        ->set('ldap_uname', "\tcn=admin,dc=example,dc=com\n")
        ->assertSet('ldap_uname', 'cn=admin,dc=example,dc=com');
});

test('updated marks wizard dirty', function () {
    actAsSuperuser();
    ensureSetting();

    Livewire::test(LdapSettings::class)
        ->assertSet('dirty', false)
        ->set('ldap_server', 'ldap://ldap.example.com')
        ->assertSet('dirty', true);
});
