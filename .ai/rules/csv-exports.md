---
paths:
  - 'app/**'
  - 'tests/**'
---

# CSV Output Safety

## Every CSV the app emits MUST be formula-escaped

CWE-1236 (CSV Formula Injection) is a recurring failure mode in this codebase. We have shipped six separate fixes for it already (GHSA-r7wf-qq4r-q98w, GHSA-4w68-g659-c45w, and others). The reporter class finds every unescaped CSV writer immediately.

This is a hard rule. Both the **header row** and **every data row** of every CSV the app returns, writes to disk for later download, or streams through any response must be routed through `League\Csv\EscapeFormula('`')`. No exceptions for "trusted" fields. Any attribute a user can set is attacker-controlled, and that includes names, serial numbers, notes, custom-field names, custom-field values, imported cell contents, and anything joined from a related model.

## How to emit a CSV safely

**Preferred: route the download through `StorageHelper::downloader($path)`.** It auto-detects `.csv`, pipes the bytes through `EscapeFormula`, and respects `config('app.escape_formulas')`. Works for every disk driver.

**When you must build the CSV in-process** (streamed responses, custom report generators), use the same pattern as `app/Http/Controllers/Reports/*` and `ReportsController@exportLicenseReport`:

```php
$writer = \League\Csv\Writer::createFromString('');
$formatter = new \League\Csv\EscapeFormula('`');
$writer->addFormatter($formatter->escapeRecord(...));

$writer->insertOne($headerRow);                      // unconditional
foreach ($rows as $row) {
    $writer->insertOne($row);
}
```

Header escaping is **unconditional**. Data-row escaping is gated on `config('app.escape_formulas')` for the opt-out customers use to keep legacy pipelines happy, but that gate does **not** apply to headers. Any header cell derived from a user-editable value (custom field name, column alias, whatever) is attacker-controlled and must be neutralized regardless of the flag.

## What is NOT a safe path

- `response()->download(Storage::path($file))` on a `.csv`: raw passthrough, no escape.
- `Storage::temporaryUrl($file, ...)` on a `.csv`: raw passthrough on S3.
- `fputcsv($handle, $row)` with no formatter: raw write, no escape.
- `Response::streamDownload(fn () => echo $rawCsv)`: raw passthrough.
- Writing the CSV to disk unescaped on the theory that the download layer will escape. The current `StorageHelper::downloader` does, but other handlers (API passthroughs, admin-tools, old import downloaders) have shipped bypasses. Escape at write time whenever the bytes will later be returned to a user.

## Tests

Every new CSV emitter ships with a regression test that asserts a formula-starter cell (`=`, `+`, `-`, `@`, `\t`, `\r`) is prefixed with `` ` `` on download. See `tests/Feature/Reporting/Custom/CustomAssetReportCsvFormulaEscapeTest.php` and `tests/Unit/Helpers/StorageHelperCsvSanitizeTest.php` for the shape.

## Review checklist when you touch or add a CSV surface

- [ ] Does every path that serves the bytes run through `StorageHelper::downloader` OR an in-process `EscapeFormula` formatter?
- [ ] Is the **header row** escaped unconditionally (not gated on the config flag)?
- [ ] Is there a regression test that places a formula-starter cell in the output and asserts it comes back prefixed?
- [ ] If this CSV is also served by an API endpoint, is that path covered too?
