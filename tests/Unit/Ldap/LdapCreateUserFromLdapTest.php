<?php

/**
 * FD/#19206 regression coverage. Ldap::createUserFromLdap runs when a
 * user logs in via LDAP for the first time and no local User row
 * exists yet. Before this coverage landed the method only wrote
 * first_name / last_name / username / email / locale and skipped the
 * default permissions group, so first-login users came up short on
 * their mapped fields and unassigned to the configured Default
 * Permissions Group even though bulk `snipe-it:ldap-sync` set both.
 */

namespace Tests\Unit\Ldap;

use App\Models\Department;
use App\Models\Group;
use App\Models\Ldap;
use App\Models\Location;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Tests\Support\Settings;

pest()->group('ldap');

/**
 * Full synthetic LDAP payload keyed on the same attribute names the
 * setting mappings in configureLdapMappings() point at. Overrides
 * let a single test case flip one field without redeclaring the
 * whole payload.
 */
function ldapAttributes(array $overrides = []): array
{
    return array_merge([
        'samaccountname' => ['jsmith'],
        'sn' => ['Smith'],
        'givenname' => ['Jane'],
        'displayname' => ['Jane Smith'],
        'mail' => ['jane@example.com'],
        'employeenumber' => ['E1234'],
        'telephonenumber' => ['555-0100'],
        'mobile' => ['555-0200'],
        'title' => ['Widget Wrangler'],
        'streetaddress' => ['1 Main St'],
        'l' => ['Springfield'],
        'st' => ['IL'],
        'postalcode' => ['62704'],
        'c' => ['US'],
        'department' => ['Widgets'],
        'physicaldeliveryofficename' => ['HQ'],
    ], $overrides);
}

function configureLdapMappings(Settings $settings): void
{
    $settings->enableLdap();
    $settings->set([
        'ldap_username_field' => 'samaccountname',
        'ldap_lname_field' => 'sn',
        'ldap_fname_field' => 'givenname',
        'ldap_display_name' => 'displayname',
        'ldap_email' => 'mail',
        'ldap_emp_num' => 'employeenumber',
        'ldap_phone_field' => 'telephonenumber',
        'ldap_mobile' => 'mobile',
        'ldap_jobtitle' => 'title',
        'ldap_address' => 'streetaddress',
        'ldap_city' => 'l',
        'ldap_state' => 'st',
        'ldap_zip' => 'postalcode',
        'ldap_country' => 'c',
        'ldap_dept' => 'department',
        'ldap_location' => 'physicaldeliveryofficename',
    ]);
}

test('populates every configured scalar field', function () {
    configureLdapMappings($this->settings);

    $user = Ldap::createUserFromLdap(ldapAttributes(), 'pw');

    expect($user)->toBeInstanceOf(User::class);
    expect($user->username)->toBe('jsmith');
    expect($user->first_name)->toBe('Jane');
    expect($user->last_name)->toBe('Smith');
    expect($user->display_name)->toBe('Jane Smith');
    expect($user->email)->toBe('jane@example.com');
    expect($user->employee_num)->toBe('E1234');
    expect($user->phone)->toBe('555-0100');
    expect($user->mobile)->toBe('555-0200');
    expect($user->jobtitle)->toBe('Widget Wrangler');
    expect($user->address)->toBe('1 Main St');
    expect($user->city)->toBe('Springfield');
    expect($user->state)->toBe('IL');
    expect($user->zip)->toBe('62704');
    expect($user->country)->toBe('US');
    expect((int) $user->activated)->toBe(1);
    expect((int) $user->ldap_import)->toBe(1);
});

test('creates department from ldap value', function () {
    configureLdapMappings($this->settings);

    $user = Ldap::createUserFromLdap(ldapAttributes(), 'pw');

    expect($user->department_id)->not->toBeNull();
    expect(Department::find($user->department_id)->name)->toBe('Widgets');
});

test('reuses existing department by name', function () {
    configureLdapMappings($this->settings);
    $existing = Department::factory()->create(['name' => 'Widgets']);

    $user = Ldap::createUserFromLdap(ldapAttributes(), 'pw');

    expect($user->department_id)->toBe($existing->id);
});

test('creates location from ldap value', function () {
    configureLdapMappings($this->settings);

    $user = Ldap::createUserFromLdap(ldapAttributes(), 'pw');

    expect($user->location_id)->not->toBeNull();
    expect(Location::find($user->location_id)->name)->toBe('HQ');
});

test('reuses existing location by name', function () {
    configureLdapMappings($this->settings);
    $existing = Location::factory()->create(['name' => 'HQ']);

    $user = Ldap::createUserFromLdap(ldapAttributes(), 'pw');

    expect($user->location_id)->toBe($existing->id);
});

test('skips field when setting mapping is blank', function () {
    configureLdapMappings($this->settings);
    $this->settings->set(['ldap_phone_field' => '']);

    $user = Ldap::createUserFromLdap(ldapAttributes(), 'pw');

    expect($user->phone)->toBeNull();
});

test('skips department when ldap dept mapping blank', function () {
    configureLdapMappings($this->settings);
    $this->settings->set(['ldap_dept' => '']);

    $user = Ldap::createUserFromLdap(ldapAttributes(), 'pw');

    expect($user->department_id)->toBeNull();
    $this->assertDatabaseMissing('departments', ['name' => 'Widgets']);
});

test('skips department when ldap value is missing', function () {
    configureLdapMappings($this->settings);

    // Mapping IS configured, but the LDAP payload for this user
    // simply doesn't carry the department attribute. A blank
    // "Department" row is worse than no row.
    $user = Ldap::createUserFromLdap(
        ldapAttributes(['department' => []]),
        'pw',
    );

    expect($user->department_id)->toBeNull();
    $this->assertDatabaseMissing('departments', ['name' => '']);
});

test('attaches default permissions group', function () {
    configureLdapMappings($this->settings);
    $group = Group::factory()->create();
    $this->settings->set(['ldap_default_group' => $group->id]);

    $user = Ldap::createUserFromLdap(ldapAttributes(), 'pw');

    expect($user->groups()->where('group_id', $group->id)->exists())->toBeTrue();
});

test('does not attach default permissions group when group deleted', function () {
    configureLdapMappings($this->settings);
    $this->settings->set(['ldap_default_group' => 99999]);

    $user = Ldap::createUserFromLdap(ldapAttributes(), 'pw');

    expect($user->groups()->count())->toBe(0);
});

test('returns false when ldap username missing', function () {
    configureLdapMappings($this->settings);

    expect(Ldap::createUserFromLdap(ldapAttributes(['samaccountname' => []]), 'pw'))->toBeFalse();
});

test('sets bcrypted password when ldap pw sync enabled', function () {
    configureLdapMappings($this->settings);
    $this->settings->set(['ldap_pw_sync' => 1]);

    $user = Ldap::createUserFromLdap(ldapAttributes(), 'secret-password');

    expect(Hash::check('secret-password', $user->password))->toBeTrue();
});

test('password is unusable when ldap pw sync disabled', function () {
    configureLdapMappings($this->settings);
    $this->settings->set(['ldap_pw_sync' => 0]);

    $user = Ldap::createUserFromLdap(ldapAttributes(), 'secret-password');

    expect(Hash::check('secret-password', $user->password))->toBeFalse();
});
