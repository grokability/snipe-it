<?php

namespace App\Models\Traits;

use App\Services\ImageUploadService;

/**
 * Any value written to an image column must have been created
 * by `ImageUploadService` (or be a nullable reset or
 * a legitimate external avatar URL). Throws when any anything else
 * assigns a raw string directly (MCP tool, importer, mass-assigned REST
 * controller) writes `image` through a code path that skips the
 * upload pipeline's MIME/SVG/dimension/ext checks.
 *
 * Models that store the filename on a different column (e.g.
 * `User::avatar`) override `imageColumns()` to point at their
 * column name.
 */
trait ValidatesImageColumn
{
    /**
     * @return array<int, string>
     */
    protected function imageColumns(): array
    {
        return ['image'];
    }

    /**
     * Setter-level gate. Fires on every `$model->image = $x`,
     * `$model->fill([...])`, `$model->forceCreate([...])`,
     * `Model::create([...])`, `firstOrCreate`, `updateOrCreate`, and
     * every other code path that routes through
     * `Illuminate\Database\Eloquent\Model::setAttribute`.
     *
     * This catches the write *before* the model's dirty check runs, so the exception
     * site is loud and close to the caller that did the bad thing.
     *
     * The `saving` event in `bootValidatesImageColumn` below is kept
     * as a second line of defense for the narrow case where a caller
     * manipulated `$this->attributes` directly through `setRawAttributes`
     * with `$sync = false`, which bypasses this setter entirely.
     */
    public function setAttribute($key, $value)
    {
        if (in_array($key, $this->imageColumns(), true)) {
            self::assertSafeImageValue(class_basename($this), $key, $value);
        }

        return parent::setAttribute($key, $value);
    }

    public static function bootValidatesImageColumn(): void
    {
        static::saving(function ($model) {
            foreach ($model->imageColumns() as $column) {
                if (! $model->isDirty($column)) {
                    continue;
                }
                self::assertSafeImageValue(class_basename($model), $column, $model->getAttribute($column));
            }
        });
    }

    private static function assertSafeImageValue(string $modelLabel, string $column, mixed $value): void
    {
        // Null / empty is a legitimate "clear this image" write.
        // Covers the `delete_image` / `image_delete=1` form checkbox
        // flow where `ImageUploadService::deleteExisting` sets the
        // model column back to null.
        if ($value === null || $value === '') {
            return;
        }

        // Non-string assignments are transient. The web / API
        // controllers assign an `UploadedFile` instance to the column
        // when `fill($request->all())` runs and the request carries a
        // raw uploaded file. The very next step in those flows calls
        // `ImageUploadService::handle()`, which processes the
        // UploadedFile and overwrites the attribute with a
        // service-created filename string. That overwrite re-enters
        // this setter and the string gets checked, so there is no
        // persistence of a non-string value.
        if (! is_string($value)) {
            return;
        }

        // Transient base64 data URI. Same shape as the UploadedFile
        // case above but at the string layer: controllers that accept
        // base64 uploads fill the model with the raw data URI, then
        // `ImageUploadService::handle` (invoked a few lines later via
        // `ImageUploadRequest::handleImages`) replaces it with a
        // server-created filename after passing it through the base64
        // decode + MIME + SVG sanitize pipeline. Allow the transient
        // value here so the pipeline can run.
        if (str_starts_with($value, 'data:')) {
            return;
        }

        // OAuth-sourced avatars (Google, Microsoft, Gravatar) are
        // stored as absolute http(s) URLs. SCIM and LDAP don't touch
        // avatar today, but if a future provisioner stores an http(s)
        // URL rather than a file, it rides the same allowance.
        if (preg_match('#^https?://#i', $value) === 1) {
            return;
        }

        // Every other legitimate writer goes through
        // ImageUploadService, which creates filenames of the shape
        // documented at CREATED_FILENAME_PATTERN.
        if (! preg_match(ImageUploadService::CREATED_FILENAME_PATTERN, (string) $value)) {
            throw new \RuntimeException(
                'Refusing to write '.$modelLabel.'::'.$column.' with value '.var_export($value, true).
                '. Image columns must be written via App\Services\ImageUploadService.'
            );
        }
    }
}
