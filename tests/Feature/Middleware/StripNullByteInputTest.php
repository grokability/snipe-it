<?php

namespace Tests\Feature\Middleware;

use App\Http\Middleware\CheckForSetup;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    $this->withoutMiddleware(CheckForSetup::class);

    Route::any('/__test/nul', function (Request $request) {
        return response()->json([
            'input' => $request->all(),
            'username' => $request->input('username'),
        ]);
    });
});

test('clean request passes through without logging', function () {
    Log::spy();

    $this->post('/__test/nul', ['name' => 'alice'])
        ->assertOk()
        ->assertJsonFragment(['name' => 'alice']);

    Log::shouldNotHaveReceived('info');
});

test('nul byte in query string is stripped and logged', function () {
    Log::spy();

    $this->get('/__test/nul?username=alice%00hello')
        ->assertOk()
        ->assertJsonFragment(['username' => 'alicehello']);

    Log::shouldHaveReceived('info')
        ->withArgs(fn ($message, $context) => $message === 'Stripped NUL byte(s) from request input'
            && in_array('username', $context['fields'], true))
        ->once();
});

test('nul byte in form body is stripped and logged', function () {
    Log::spy();

    $this->post('/__test/nul', ['username' => "alice\0hello"])
        ->assertOk()
        ->assertJsonFragment(['username' => 'alicehello']);

    Log::shouldHaveReceived('info')
        ->withArgs(fn ($message, $context) => $message === 'Stripped NUL byte(s) from request input'
            && in_array('username', $context['fields'], true))
        ->once();
});

test('nul byte in nested array input is stripped and logged with dotted path', function () {
    Log::spy();

    $this->post('/__test/nul', [
        'profile' => ['first' => 'alice', 'last' => "doe\0hello"],
    ])->assertOk()
        ->assertJsonFragment(['last' => 'doehello']);

    Log::shouldHaveReceived('info')
        ->withArgs(fn ($message, $context) => $message === 'Stripped NUL byte(s) from request input'
            && in_array('profile.last', $context['fields'], true))
        ->once();
});

test('nul byte in json body is stripped and logged', function () {
    Log::spy();

    $this->postJson('/__test/nul', ['username' => "alice\0hello"])
        ->assertOk()
        ->assertJsonFragment(['username' => 'alicehello']);

    Log::shouldHaveReceived('info')
        ->withArgs(fn ($message, $context) => $message === 'Stripped NUL byte(s) from request input')
        ->once();
});

test('ldap login username with nul byte is sanitized before reaching the controller', function () {
    Log::spy();

    Route::post('/__test/echo-username', fn (Request $request) => response()->json([
        'username' => $request->input('username'),
    ]));

    $this->post('/__test/echo-username', [
        'username' => "admin\0injected",
    ])->assertOk()
        ->assertJsonFragment(['username' => 'admininjected']);

    Log::shouldHaveReceived('info')
        ->withArgs(fn ($message, $context) => $message === 'Stripped NUL byte(s) from request input'
            && $context['path'] === '__test/echo-username'
            && in_array('username', $context['fields'], true))
        ->once();
});

test('multiple fields with nul bytes are all stripped and reported in one log entry', function () {
    Log::spy();

    $this->post('/__test/nul', [
        'username' => "alice\0a",
        'profile' => ['first' => "bob\0b", 'last' => 'nonul'],
    ])->assertOk();

    Log::shouldHaveReceived('info')
        ->withArgs(fn ($message, $context) => $message === 'Stripped NUL byte(s) from request input'
            && in_array('username', $context['fields'], true)
            && in_array('profile.first', $context['fields'], true)
            && count($context['fields']) === 2)
        ->once();
});
