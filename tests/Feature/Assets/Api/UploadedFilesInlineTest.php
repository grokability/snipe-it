<?php

use App\Models\Actionlog;
use App\Models\Asset;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake();
    $this->user = User::factory()->superuser()->create();
    $this->asset = Asset::factory()->create();
});

function seedUpload(string $filename, string $contents): void
{
    Storage::put('private_uploads/assets/'.$filename, $contents);

    $log = new Actionlog;
    $log->item_id = test()->asset->id;
    $log->item_type = Asset::class;
    $log->action_type = 'uploaded';
    $log->filename = $filename;
    $log->created_by = test()->user->id;
    $log->save();
}

test('xml upload requested inline is forced to attachment', function () {
    seedUpload('malicious.xml', '<?xml version="1.0"?><data>test</data>');

    $log = Actionlog::where('filename', 'malicious.xml')->firstOrFail();

    $response = $this->actingAsForApi($this->user)
        ->get(route('api.files.show', [
            'object_type' => 'assets',
            'id' => $this->asset->id,
            'file_id' => $log->id,
            'inline' => 'true',
        ]))
        ->assertOk();

    $disposition = $response->headers->get('Content-Disposition');
    expect((string) $disposition)->toStartWith('attachment', 'XML files must never be served inline via the API — attacker-controlled xml-stylesheet can execute script in-origin.');
});

test('html upload requested inline is forced to attachment', function () {
    seedUpload('page.html', '<html><body><script>alert(1)</script></body></html>');

    $log = Actionlog::where('filename', 'page.html')->firstOrFail();

    $response = $this->actingAsForApi($this->user)
        ->get(route('api.files.show', [
            'object_type' => 'assets',
            'id' => $this->asset->id,
            'file_id' => $log->id,
            'inline' => 'true',
        ]))
        ->assertOk();

    $disposition = $response->headers->get('Content-Disposition');
    expect((string) $disposition)->toStartWith('attachment');
});

test('png upload requested inline is served inline with nosniff', function () {
    // 1x1 transparent PNG so Storage::mimeType() detects image/png.
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=');
    seedUpload('photo.png', $png);

    $log = Actionlog::where('filename', 'photo.png')->firstOrFail();

    $response = $this->actingAsForApi($this->user)
        ->get(route('api.files.show', [
            'object_type' => 'assets',
            'id' => $this->asset->id,
            'file_id' => $log->id,
            'inline' => 'true',
        ]))
        ->assertOk();

    $disposition = $response->headers->get('Content-Disposition');
    expect((string) $disposition)->toStartWith('inline');
    expect($response->headers->get('X-Content-Type-Options'))->toBe('nosniff');
});

test('xml disguised as png extension is forced to attachment', function () {
    // Extension says png, contents are XML. The MIME cross-check in
    // allowSafeInline must catch this and block the inline response.
    seedUpload('bait.png', '<?xml version="1.0"?><data>test</data>');

    $log = Actionlog::where('filename', 'bait.png')->firstOrFail();

    $response = $this->actingAsForApi($this->user)
        ->get(route('api.files.show', [
            'object_type' => 'assets',
            'id' => $this->asset->id,
            'file_id' => $log->id,
            'inline' => 'true',
        ]))
        ->assertOk();

    $disposition = $response->headers->get('Content-Disposition');
    expect((string) $disposition)->toStartWith('attachment');
});
