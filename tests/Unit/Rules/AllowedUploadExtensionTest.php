<?php

namespace Tests\Unit\Rules;

use App\Rules\AllowedUploadExtension;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;

function passes(UploadedFile $file, array $extensions = ['txt', 'csv', 'jpg', 'pdf']): bool
{
    return Validator::make(
        ['file' => $file],
        ['file' => [new AllowedUploadExtension($extensions)]],
    )->passes();
}

// Real UploadedFile pointed at a real temp file. UploadedFile::fake()
// bypasses finfo (its getMimeType() reads MimeType::from($name), which
// is extension-only), so it can't reproduce the sniff-vs-extension
// mismatch this rule exists to tolerate.
function realUpload(string $clientName, string $content): UploadedFile
{
    $path = test()->trackTempFile(tempnam(sys_get_temp_dir(), 'snipeit_rule_'));
    file_put_contents($path, $content);

    return new UploadedFile($path, $clientName, null, null, true);
}

test('accepts plain text file with matching extension', function () {
    expect(passes(
        realUpload('notes.txt', "hello world\nmore text\n"),
    ))->toBeTrue();
});

// Issue #12460: empty text upload. finfo returns application/x-empty,
// which does not reverse-map to any extension. Laravel's `mimes:txt`
// would reject; this rule accepts the client-supplied extension.
test('accepts empty txt file', function () {
    expect(passes(
        realUpload('empty.txt', ''),
    ))->toBeTrue();
});

// Issue #12460 (TechWilk repro): plain text whose first byte is `;`
// and whose fields are tab-separated matches libmagic's INI heuristic.
// finfo returns application/x-wine-extension-ini; guessExtension()
// returns null. The rule should still accept it because the client
// extension is on the allowlist.
test('accepts txt file that libmagic misidentifies as ini', function () {
    expect(passes(
        realUpload('sample.txt', ";Bob[A]\tSmith[B]\r\n50\t0.8"),
    ))->toBeTrue();
});

// Issue #10387: CSVs whose sniffed MIME is unhelpful (Windows/IIS
// finfo commonly returns application/octet-stream) or that trip a
// non-CSV magic signature. The UploadFileRequest path should still
// accept those when the extension is on the allowlist.
test('accepts csv when content sniff yields octet stream', function () {
    expect(passes(
        realUpload('inventory.csv', "\x00\x01\x02random,binary,bytes\n"),
        ['csv', 'txt'],
    ))->toBeTrue();
});

// The extension-check backstop still catches the classic mislabel:
// a PNG (well-known magic bytes) renamed to .txt. Client extension
// passes, but guessExtension() returns 'png' and 'png' is not in the
// allowlist, so the rule rejects.
test('rejects binary file whose sniff disagrees with allowlist', function () {
    $png = base64_decode(
        'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII='
    );

    expect(passes(
        realUpload('sneaky.txt', $png),
        ['txt', 'csv'], // png deliberately absent
    ))->toBeFalse();
});

test('rejects extension not on allowlist', function () {
    expect(passes(
        realUpload('installer.exe', "MZ\x90\x00"),
    ))->toBeFalse();
});

test('rejects php executable extension even if allowlisted', function () {
    // Even a maliciously-permissive caller can't punch a PHP file
    // through. This mirrors Laravel's own shouldBlockPhpUpload guard.
    expect(passes(
        realUpload('shell.php', "<?php system(\$_GET['c']);"),
        ['txt', 'php'],
    ))->toBeFalse();
});

// The webshell case: PHP source dressed up as an image. finfo sniffs
// to text/x-php, which has no reverse map in Symfony's guesser (so the
// sniff crosscheck can't catch it), and my "uninformative sniff"
// fallback would otherwise let it through. The explicit executable-MIME
// belt catches it.
test('rejects php content disguised as an image', function () {
    expect(passes(
        realUpload('shell.jpg', "<?php system(\$_GET['c']); ?>"),
    ))->toBeFalse();
});

test('rejects php content disguised as text', function () {
    expect(passes(
        realUpload('notes.txt', "<?php echo 'hi'; ?>"),
    ))->toBeFalse();
});

// Shebang scripts stay allowed. Snipe-IT does not execute uploads and
// legitimate script snippets end up in .txt support-ticket attachments
// often enough that rejecting them is user-hostile.
test('accepts shell script content in txt', function () {
    expect(passes(
        realUpload('snippet.txt', "#!/bin/bash\necho hi\n"),
    ))->toBeTrue();
});

test('rejects non file values', function () {
    expect(Validator::make(
        ['file' => 'not-a-file'],
        ['file' => [new AllowedUploadExtension(['txt'])]],
    )->passes())->toBeFalse();
});
