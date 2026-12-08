<?php

use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

dataset('validColorProvider', function () {
    return [
        'hex 6-digit' => ['#3c8dbc'],
        'hex 3-digit' => ['#fff'],
        'rgb' => ['rgb(10,20,30)'],
        'rgba' => ['rgba(10,20,30,0.5)'],
        'hsl' => ['hsl(120,50%,50%)'],
        'hsla' => ['hsla(120,50%,50%,0.8)'],
    ];
});

dataset('invalidColorProvider', function () {
    return [
        'named color' => ['red'],
        'css injection payload' => ['red; }body{background:url(//evil.com)} .x{color: #'],
        'url()' => ['url(http://evil.com)'],
        'value with semicolon' => ['#3c8dbc; color: red'],
    ];
});

test('valid header color can be saved', function (string $color) {
    $this->actingAs(User::factory()->superuser()->create())
        ->post(route('settings.branding.save'), ['header_color' => $color])
        ->assertValid('header_color')
        ->assertSessionHasNoErrors();

    $this->assertDatabaseHas('settings', ['header_color' => $color]);
})->with('validColorProvider');

test('invalid header color is rejected', function (string $color) {
    $this->actingAs(User::factory()->superuser()->create())
        ->from(route('settings.branding.index'))
        ->post(route('settings.branding.save'), ['header_color' => $color])
        ->assertInvalid(['header_color'])
        ->assertSessionHasErrors(['header_color']);
})->with('invalidColorProvider');

test('valid link colors can be saved', function (string $color) {
    $this->actingAs(User::factory()->superuser()->create())
        ->post(route('settings.branding.save'), [
            'link_light_color' => $color,
            'link_dark_color' => $color,
            'nav_link_color' => $color,
        ])
        ->assertValid(['link_light_color', 'link_dark_color', 'nav_link_color'])
        ->assertSessionHasNoErrors();
})->with('validColorProvider');

test('invalid link colors are rejected', function (string $color) {
    $this->actingAs(User::factory()->superuser()->create())
        ->from(route('settings.branding.index'))
        ->post(route('settings.branding.save'), [
            'link_light_color' => $color,
            'link_dark_color' => $color,
            'nav_link_color' => $color,
        ])
        ->assertInvalid(['link_light_color', 'link_dark_color', 'nav_link_color'])
        ->assertSessionHasErrors(['link_light_color', 'link_dark_color', 'nav_link_color']);
})->with('invalidColorProvider');

test('setting model sanitizes corrupt header color', function () {
    $setting = Setting::factory()->create();
    $setting->setRawAttributes(['header_color' => 'red; }body{color:red}']);

    expect($setting->header_color)->toBe('#3c8dbc');
});

test('setting model passes through valid header color', function () {
    $setting = Setting::factory()->create(['header_color' => '#5fa4cc']);

    expect($setting->header_color)->toBe('#5fa4cc');
});

test('site name is required', function () {
    $response = $this->actingAs(User::factory()->superuser()->create())
        ->from(route('settings.branding.index'))
        ->post(route('settings.branding.save', ['site_name' => '']))
        ->assertSessionHasErrors(['site_name'])
        ->assertInvalid(['site_name'])
        ->assertStatus(302)
        ->assertRedirect(route('settings.branding.index'));

    $this->followRedirects($response)->assertSee(trans('general.error'));
});

test('site name can be saved', function () {
    $response = $this->actingAs(User::factory()->superuser()->create())
        ->post(route('settings.branding.save', ['site_name' => 'My Awesome Site']))
        ->assertStatus(302)
        ->assertValid('site_name')
        ->assertRedirect(route('settings.index'))
        ->assertSessionHasNoErrors();

    $this->followRedirects($response)->assertSee('alert-success');
});

test('branding upload does not check existence of empty disk root', function () {
    // Regression for #18267: SettingsController passes '' as the storage
    // path for branding images (logo/email_logo/label_logo/favicon/etc.)
    // to mean "disk root". The old code called
    //     Storage::disk('public')->exists('')
    // which the local driver tolerated but the S3 adapter translated into
    // a HeadObject with an empty Key, which the AWS SDK rejects outright
    // with UnableToCheckFileExistence.
    Storage::fake('public');
    $publicDisk = Storage::disk('public');

    $proxy = \Mockery::mock($publicDisk);
    $proxy->shouldReceive('exists')->with('')->never();
    $proxy->shouldReceive('exists')->andReturnUsing(fn ($p) => $publicDisk->exists($p));
    $proxy->shouldReceive('put')->andReturnUsing(fn (...$a) => $publicDisk->put(...$a));
    $proxy->shouldReceive('delete')->andReturnUsing(fn (...$a) => $publicDisk->delete(...$a));
    $proxy->shouldReceive('makeDirectory')->andReturnUsing(fn (...$a) => $publicDisk->makeDirectory(...$a));
    Storage::shouldReceive('disk')->with('public')->andReturn($proxy);

    $this->actingAs(User::factory()->superuser()->create())
        ->post(route('settings.branding.save'), [
            'logo' => UploadedFile::fake()->image('regression_logo.png'),
        ])
        ->assertValid('logo')
        ->assertStatus(302);
});

test('branding upload stores file without leading slash key', function () {
    // Companion to #18267: even after skipping the empty-path existence
    // check, the put() call must not produce a leading-slash object key
    // (S3 stores `/logo.png` distinctly from `logo.png`, and the DB only
    // tracks the filename — references would mismatch).
    Storage::fake('public');

    $this->actingAs(User::factory()->superuser()->create())
        ->post(route('settings.branding.save'), [
            'logo' => UploadedFile::fake()->image('keyshape_logo.png'),
        ])
        ->assertValid('logo')
        ->assertStatus(302);

    // The Flysystem local adapter silently normalizes leading slashes,
    // so we can't distinguish '/foo.png' from 'foo.png' at the disk
    // level here. The S3-relevant assertion is that the DB-stored
    // filename (which is what we use to build URLs later) is a clean
    // filename with no leading slash and resolves on disk as-is.
    $stored = Setting::getSettings()->logo;
    expect($stored)->not->toBeEmpty();
    $this->assertStringStartsNotWith('/', $stored);
    Storage::disk('public')->assertExists($stored);
});

test('logo can be uploaded', function () {
    Storage::fake('public');
    $setting = Setting::factory()->create(['logo' => null]);

    $response = $this->actingAs(User::factory()->superuser()->create())
        ->post(route('settings.branding.save',
            ['logo' => UploadedFile::fake()->image('test_logo.png')]
        ))
        ->assertValid('logo')
        ->assertStatus(302)
        ->assertRedirect(route('settings.index'))
        ->assertSessionHasNoErrors();

    // Assert files was stored...
    Storage::disk('public')->assertExists($setting->logo);

    $this->followRedirects($response)->assertSee('alert-success');

    $setting->refresh();
});

test('logo can be deleted', function () {
    Storage::fake('public');

    UploadedFile::fake()->image('new_test_logo.png')->storeAs('uploads', 'new_test_logo.png', 'public');
    $setting = Setting::factory()->create(['logo' => 'new_test_logo.png']);
    Storage::disk('public')->assertExists('uploads/'.$setting->logo);

    expect($setting->logo)->not->toBeNull();

    $response = $this->actingAs(User::factory()->superuser()->create())
        ->from(route('settings.branding.index'))
        ->post(route('settings.branding.save',
            ['clear_logo' => '1']
        ))
        ->assertValid('logo')
        ->assertStatus(302)
        ->assertRedirect(route('settings.index'));

    $this->followRedirects($response)->assertSee(trans('alert-success'));
    $this->assertDatabaseHas('settings', ['logo' => null]);
    Storage::disk('public')->assertMissing($setting->logo);
});

test('email logo can be uploaded', function () {
    Storage::fake('public');
    Setting::factory()->create(['email_logo' => null]);

    $response = $this->actingAs(User::factory()->superuser()->create())
        ->from(route('settings.branding.index'))
        ->post(route('settings.branding.save',
            [
                'email_logo' => UploadedFile::fake()->image('new_test_email_logo.png')->storeAs('', 'new_test_email_logo.png', 'public'),
            ]
        ))
        ->assertValid('email_logo')
        ->assertStatus(302)
        ->assertRedirect(route('settings.index'));

    $this->followRedirects($response)->assertSee(trans('alert-success'));

    Storage::disk('public')->assertExists('new_test_email_logo.png');
});

test('email logo can be deleted', function () {
    Storage::fake('public');
    UploadedFile::fake()->image('new_test_logo.png')->storeAs('uploads', 'new_test_logo.png', 'public');
    $setting = Setting::factory()->create(['email_logo' => 'new_test_logo.png']);
    Storage::disk('public')->assertExists('uploads/'.$setting->email_logo);

    expect($setting->email_logo)->not->toBeNull();

    $response = $this->actingAs(User::factory()->superuser()->create())
        ->from(route('settings.branding.index'))
        ->post(route('settings.branding.save',
            ['clear_email_logo' => '1']
        ))
        ->assertValid('email_logo')
        ->assertStatus(302)
        ->assertRedirect(route('settings.index'));

    $setting->refresh();
    $this->followRedirects($response)->assertSee(trans('alert-success'));
    $this->assertDatabaseHas('settings', ['email_logo' => null]);

    Storage::disk('public')->assertMissing('new_test_email_logo.png');
});

test('label logo can be uploaded', function () {
    Storage::fake('public');

    $original_file = UploadedFile::fake()->image('before_test_label_logo.png')->storeAs('', 'before_test_label_logo.png', 'public');

    Storage::disk('public')->assertExists($original_file);
    Setting::factory()->create(['label_logo' => $original_file]);

    $response = $this->actingAs(User::factory()->superuser()->create())
        ->from(route('settings.branding.index'))
        ->post(route('settings.branding.save',
            [
                'label_logo' => UploadedFile::fake()->image('new_test_label_logo.png')->storeAs('', 'new_test_label_logo.png', 'public'),
            ]
        ))
        ->assertValid('label_logo')
        ->assertStatus(302)
        ->assertRedirect(route('settings.index'));

    $this->followRedirects($response)->assertSee(trans('alert-success'));

    Storage::disk('public')->assertExists('new_test_label_logo.png');
});

test('label logo can be deleted', function () {
    Storage::fake('public');

    UploadedFile::fake()->image('new_test_label_logo.png')->storeAs('uploads', 'new_test_label_logo.png', 'public');
    $setting = Setting::factory()->create(['label_logo' => 'new_test_label_logo.png']);
    Storage::disk('public')->assertExists('uploads/'.$setting->label_logo);

    expect($setting->label_logo)->not->toBeNull();

    $response = $this->actingAs(User::factory()->superuser()->create())
        ->from(route('settings.branding.index'))
        ->post(route('settings.branding.save',
            ['label_logo' => '1']
        ))
        ->assertValid('label_logo')
        ->assertStatus(302)
        ->assertRedirect(route('settings.index'));

    $setting->refresh();
    $this->followRedirects($response)->assertSee(trans('alert-success'));
    Storage::disk('public')->assertMissing('new_test_label_logo.png');
});

test('default avatar can be uploaded', function () {
    Storage::fake('public');

    $response = $this->actingAs(User::factory()->superuser()->create())
        ->from(route('settings.branding.index'))
        ->post(route('settings.branding.save',
            [
                'default_avatar' => UploadedFile::fake()->image('default_avatar.png')->storeAs('', 'default_avatar.png', 'public'),
            ]
        ))
        ->assertValid('default_avatar')
        ->assertStatus(302)
        ->assertRedirect(route('settings.index'))
        ->assertSessionHasNoErrors();

    $this->followRedirects($response)->assertSee(trans('alert-success'));

    Storage::disk('public')->assertExists('default_avatar.png');
});

test('default avatar can be deleted', function () {
    Storage::fake('public');

    $setting = Setting::factory()->create(['default_avatar' => 'new_test_label_logo.png']);
    $original_file = UploadedFile::fake()->image('default_avatar.png')->storeAs('', 'default_avatar.png', 'public');
    Storage::disk('public')->assertExists($original_file);

    expect($setting->default_avatar)->not->toBeNull();

    $response = $this->actingAs(User::factory()->superuser()->create())
        ->from(route('settings.branding.index'))
        ->post(route('settings.branding.save',
            ['clear_default_avatar' => '1']
        ))
        ->assertValid('default_avatar')
        ->assertStatus(302)
        ->assertRedirect(route('settings.index'));

    $setting->refresh();
    $this->followRedirects($response)->assertSee(trans('alert-success'));
});

test('snipe default avatar can be deleted', function () {
    $setting = Setting::getSettings()->first();
    Storage::fake('public');

    $this->actingAs(User::factory()->superuser()->create())
        ->post(route('settings.branding.save',
            ['default_avatar' => UploadedFile::fake()->image('default.png')->storeAs('avatars', 'default.png', 'public')]
        ));

    Storage::disk('public')->assertExists('avatars/default.png');

    $this->actingAs(User::factory()->superuser()->create())
        ->post(route('settings.branding.save',
            ['clear_default_avatar' => '1']
        ));

    expect($setting->refresh()->default_avatar)->toBeNull();
    $this->assertDatabaseHas('settings', ['default_avatar' => null]);
    Storage::disk('public')->assertExists('avatars/default.png');
});

test('favicon can be uploaded', function () {
    $this->markTestIncomplete('This fails mimetype validation on the mock');
    Storage::fake('public');

    $response = $this->actingAs(User::factory()->superuser()->create())
        ->from(route('settings.branding.index'))
        ->post(route('settings.branding.save',
            [
                'favicon' => UploadedFile::fake()->image('favicon.svg')->storeAs('', 'favicon.svg', 'public'),
            ]
        ))
        ->assertValid('favicon')
        ->assertStatus(302)
        ->assertRedirect(route('settings.index'));

    $this->followRedirects($response)->assertSee(trans('alert-success'));

    Storage::disk('public')->assertExists('favicon.png');
});

test('favicon can be deleted', function () {
    $this->markTestIncomplete('This fails mimetype validation on the mock');
    Storage::fake('public');

    $setting = Setting::factory()->create(['favicon' => 'favicon.png']);
    $original_file = UploadedFile::fake()->image('favicon.png')->storeAs('', 'favicon.png', 'public');
    Storage::disk('public')->assertExists($original_file);

    expect($setting->favicon)->not->toBeNull();

    $response = $this->actingAs(User::factory()->superuser()->create())
        ->from(route('settings.branding.index'))
        ->post(route('settings.branding.save',
            ['clear_favicon' => '1']
        ))
        ->assertValid('favicon')
        ->assertStatus(302)
        ->assertRedirect(route('settings.index'));
    $setting->refresh();
    $this->followRedirects($response)->assertSee(trans('alert-success'));
    $this->assertDatabaseHas('settings', ['favicon' => null]);
});
