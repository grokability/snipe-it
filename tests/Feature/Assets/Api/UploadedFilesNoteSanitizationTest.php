<?php

use App\Models\Actionlog;
use App\Models\Asset;
use App\Models\User;

/**
 * The uploaded-file `note` reaches the browser through the API's
 * UploadedFilesTransformer. The client-side gallery custom view concatenates
 * it into the `data-footer` attribute of a bootstrap-table lightbox anchor,
 * and ekko-lightbox later re-parses that value as an HTML string when
 * building the modal footer. Two decodes strip a single `e()` entity encode,
 * so the transformer now strip_tags() before e()ing to leave the value inert
 * regardless of how many parse passes happen downstream. These tests pin the
 * transformer contract.
 */
function seedUploadWithNote(Asset $asset, User $actor, string $note): Actionlog
{
    $log = new Actionlog;
    $log->item_id = $asset->id;
    $log->item_type = Asset::class;
    $log->action_type = 'uploaded';
    $log->filename = 'attacker.png';
    $log->note = $note;
    $log->created_by = $actor->id;
    $log->save();

    return $log;
}

function fetchNoteFromApi(Asset $asset, User $viewer): ?string
{
    $response = test()->actingAsForApi($viewer)
        ->get(route('api.files.index', [
            'object_type' => 'assets',
            'id' => $asset->id,
        ]))
        ->assertOk();

    return $response->json('rows.0.note');
}

test('note containing html tags is stripped before transport', function () {
    $viewer = User::factory()->superuser()->create();
    $uploader = User::factory()->create();
    $asset = Asset::factory()->create();

    seedUploadWithNote($asset, $uploader, '<img src=x onerror="alert(1)">');

    expect(fetchNoteFromApi($asset, $viewer))->toBe('');
});

test('note containing script tag is stripped before transport', function () {
    $viewer = User::factory()->superuser()->create();
    $uploader = User::factory()->create();
    $asset = Asset::factory()->create();

    seedUploadWithNote($asset, $uploader, 'hi <script>alert(1)</script> there');

    // strip_tags removes the tag markers. The content between the tags
    // is preserved as plain text (which is the point: this is a
    // free-text notes field, not a markup field), but the tag itself is
    // gone so no re-parse downstream can reconstruct an element.
    expect(fetchNoteFromApi($asset, $viewer))->toBe('hi alert(1) there');
});

test('note with plain text and punctuation survives intact', function () {
    $viewer = User::factory()->superuser()->create();
    $uploader = User::factory()->create();
    $asset = Asset::factory()->create();

    $original = 'Delivered by "Acme Freight" - box #7 (fragile). Ok?';
    seedUploadWithNote($asset, $uploader, $original);

    // The API path e()s after strip_tags, so quotes and ampersands
    // come back entity-encoded. Assert on the decoded form so the test
    // pins the semantic (plain text preserved) rather than the exact
    // encoding, which is a display detail.
    expect(html_entity_decode(
        fetchNoteFromApi($asset, $viewer),
        ENT_QUOTES | ENT_HTML5,
        'UTF-8'
    ))->toBe($original);
});

test('empty note remains null', function () {
    $viewer = User::factory()->superuser()->create();
    $uploader = User::factory()->create();
    $asset = Asset::factory()->create();

    $log = new Actionlog;
    $log->item_id = $asset->id;
    $log->item_type = Asset::class;
    $log->action_type = 'uploaded';
    $log->filename = 'plain.png';
    $log->note = null;
    $log->created_by = $uploader->id;
    $log->save();

    expect(fetchNoteFromApi($asset, $viewer))->toBeNull();
});
