<?php

namespace App\Services;

use App\Helpers\SvgHelper;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Intervention\Image\Exception\NotReadableException;
use Intervention\Image\Facades\Image;

/**
 * Centralized image / avatar / logo upload track. The only
 * legitimate path for any caller (web controller, REST API controller,
 * MCP tool, importer, Livewire component, ...) to persist a value
 * into an image column is through this service.
 *
 * Direct assignment of a raw string into `$model->image` is caught at save time by the
 * `ValidatesImageColumn` trait, which matches the stored
 * value against this service's service-created filename shape.
 *
 * The service runs the same defenses regardless of entry point:
 *   - MIME check (the caller's FormRequest is responsible for this)
 *   - SVG sanitization via `SvgHelper::cleanForStorage`
 *   - Dimensions / size caps (enforced at FormRequest validation)
 *   - Raster resize + re-encode via Intervention for non-SVG images
 *     (strips embedded JS / metadata as a side effect)
 *   - Server-generated filename of a fixed pattern that the model
 *     trait recognizes as "created by this service"
 */
class ImageUploadService
{
    /**
     * The shape every service-created filename matches. Deliberately permissive
     * (allows `.`, `_`, `-` and plain alphanumerics) so legacy image
     * rows uploaded by older code paths pass the invariant check in
     * `ValidatesImageColumn`. The point is to reject HTML / quote /
     * path-traversal shapes, not to set a specific template as those do sometimes
     * change over time.
     *
     * Must start with an alphanumeric, must end with a
     * 2-to-5-char extension.
     */
    public const CREATED_FILENAME_PATTERN = '/^[A-Za-z0-9][A-Za-z0-9._-]*\.[A-Za-z0-9]{2,5}$/';

    /**
     * Persist `$file` as an image on `$item`'s `$db_fieldname` column,
     * going through the MIME-aware pipeline. On success, `$item` is
     * mutated in place (not saved) with the new filename on the column
     * and any prior stored file is removed from disk. Returns the
     * same `$item` so callers can fluent-chain if they want.
     *
     * Pass `$file = null` for a no-op. The `deleteExisting()` method
     * is the "remove without replacing" helper.
     *
     * @template T of Model
     *
     * @param  T  $item
     * @return T
     */
    public static function handle(
        ?UploadedFile $file,
        Model $item,
        int $w = 600,
        string $form_fieldname = 'image',
        ?string $path = null,
        string $db_fieldname = 'image',
    ): Model {
        if ($file === null) {
            return $item;
        }

        $type = class_basename(get_class($item));

        if (is_null($path)) {
            $path = self::defaultPathFor($type);
        }

        $path = trim((string) $path, '/');
        $prefix = $path === '' ? '' : $path.'/';

        $ext = $file->guessExtension();
        $file_name = $type.'-'.$form_fieldname.($item->getKey() ?? '-'.$item->getKey()).'-'.str_random(10).'.'.$ext;

        // Track whether the new file actually ended up on disk.
        // Storage::put can return false without throwing (disks default to non-throwing mode).
        // Keep the old image intact unless we confirm the new one is there.
        $wroteNewFile = self::writeToDisk($file, $prefix.$file_name, $w, $form_fieldname);

        if (! $wroteNewFile) {
            Log::warning('Image upload failed to write to disk, keeping existing image reference intact.', [
                'item_type' => $type,
                'item_id' => $item->getKey(),
                'target_path' => $prefix.$file_name,
            ]);

            return $item;
        }

        // Only touch the existing image and the model reference AFTER
        // confirming the new file is on disk. deleteExisting itself
        // refuses to null the model when the delete fails, so a
        // partial cleanup does not leave the model pointing at a
        // phantom file.
        $item = self::deleteExisting($item, $path, $db_fieldname);
        $item->{$db_fieldname} = $file_name;

        return $item;
    }

    /**
     * Remove the stored image file (if any) from the public disk and
     * null the model's reference. Does not save the model.
     *
     * @template T of Model
     *
     * @param  T  $item
     * @return T
     */
    public static function deleteExisting(Model $item, ?string $path = null, string $db_fieldname = 'image'): Model
    {
        if ($item->{$db_fieldname} == '') {
            return $item;
        }

        // Absolute http(s) URLs (OAuth-sourced avatars from Google,
        // Microsoft, Gravatar, etc.) do not point at anything on this disk.
        if (preg_match('#^https?://#i', (string) $item->{$db_fieldname}) === 1) {
            $item->{$db_fieldname} = null;

            return $item;
        }

        try {
            // Settings-based branding passed '' for the disk root, and we don't want to produce
            // a leading-slash key on S3.
            $path = trim((string) $path, '/');

            // Prevent path traversal. safeFilename handles both `/`
            // and `\` separators so a legacy row carrying
            // `..\barcodes\victim.png` does not escape the disk root
            // after Flysystem normalizes the backslashes.
            $filename = self::safeFilename((string) $item->{$db_fieldname});
            $key = $path === '' ? $filename : $path.'/'.$filename;
            $deleted = Storage::disk('public')->delete($key);

            if ($deleted) {
                $item->{$db_fieldname} = null;
            } else {
                Log::warning('Storage delete returned false, keeping model reference so operators can retry.', [
                    'item_type' => class_basename(get_class($item)),
                    'item_id' => $item->getKey(),
                    'key' => $key,
                ]);
            }
        } catch (\Exception $e) {
            Log::debug($e);
        }

        return $item;
    }

    /**
     * Reduce a stored filename to a name that cannot escape its
     * directory when composed into a storage key. PHP's `basename()`
     * alone treats only `/` as a separator on Linux, so a value like
     * `..\barcodes\victim.png` passes through unchanged. Flysystem's
     * own path normalizer then rewrites the backslashes to forward
     * slashes and resolves the `..`, which lets the composed key
     * escape the model's upload directory. Normalize separators
     * ourselves before `basename()` so both shapes collapse to the
     * base name only.
     */
    public static function safeFilename(string $value): string
    {
        return basename(str_replace('\\', '/', $value));
    }

    private static function defaultPathFor(string $type): string
    {
        if ($type === 'AssetModel') {
            return 'models';
        }
        if (strtolower($type) === 'user') {
            return 'avatars';
        }

        return strtolower(str_plural($type));
    }

    /**
     * Dispatch by MIME to the correct writer. SVGs go through the
     * sanitizer, raster images through Intervention resize + re-encode,
     * the formats GD does not resize (icons, webp, avif) get copied
     * as-is after the earlier MIME-and-size validation on the FormRequest side.
     */
    private static function writeToDisk(UploadedFile $file, string $targetKey, int $w, string $form_fieldname): bool
    {
        $mime = $file->getMimeType();

        if (in_array($mime, ['image/vnd.microsoft.icon', 'image/x-icon', 'image/avif', 'image/webp'], true)) {
            return (bool) Storage::disk('public')->put($targetKey, file_get_contents($file));
        }

        if ($mime === 'image/svg+xml') {
            // SvgHelper::cleanForStorage runs enshrined/svg-sanitize for
            // the XSS surface AND strips dangling url(#id) references
            // left behind by Figma / Sketch exports, which trip TCPDF's
            // SVG renderer and silently truncate any PDF that embeds the
            // logo. This returns false when the sanitizer cannot safely
            // process the input (deep nesting, DOCTYPE entities,
            // undeclared entities, content after </svg>).
            $dirtySVG = file_get_contents($file->getRealPath());
            $cleanSVG = SvgHelper::cleanForStorage($dirtySVG);

            if ($cleanSVG === false) {
                throw ValidationException::withMessages([
                    $form_fieldname => trans('validation.image_svg_sanitize_failed'),
                ]);
            }

            try {
                return (bool) Storage::disk('public')->put($targetKey, $cleanSVG);
            } catch (\Exception $e) {
                Log::debug($e);

                return false;
            }
        }

        try {
            $upload = Image::make($file->getRealPath())
                ->setFileInfoFromPath($file->getRealPath())
                ->resize(null, $w, function ($constraint): void {
                    $constraint->aspectRatio();
                    $constraint->upsize();
                })
                ->orientate();
        } catch (NotReadableException $e) {
            Log::debug($e);
            $validator = Validator::make([], []);
            $validator->errors()->add($form_fieldname, trans('general.unaccepted_image_type', ['mimetype' => $file->getClientMimeType()]));

            throw new ValidationException($validator);
        }

        return (bool) Storage::disk('public')->put($targetKey, (string) $upload->encode());
    }
}
