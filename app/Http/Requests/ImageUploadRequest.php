<?php

namespace App\Http\Requests;

use App\Helpers\Helper;
use App\Http\Traits\ConvertsBase64ToFiles;
use App\Services\ImageUploadService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;

class ImageUploadRequest extends Request
{
    use ConvertsBase64ToFiles;

    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool
     */
    public function authorize()
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules()
    {
        // Dimensions caps run via getimagesize() (header-read only, no raster
        // decode), so they fire before Image::make() gets to allocate a
        // decompressed pixel buffer. Without them, a tiny solid-color PNG
        // with large declared dimensions decodes to many hundreds of
        // megabytes of RGBA before resize() ever runs. SVGs are hard-skipped
        // by the dimensions validator - they go through the sanitizer,
        // not GD/ImageMagick.
        //
        // 4096x4096 (16.7MP) caps RGBA raster at ~64MB. Combined with the
        // resize-target buffer plus GD / Imagick overhead, total peak stays
        // comfortably under a 256MB worker memory limit. The earlier
        // 10000x10000 cap was per-axis but the pixel budget (100MP ->
        // ~400MB raster) could still overrun a worker on a highly-compressed
        // image that passed the file-size check (reported by Wojciech
        // Ciemski post-GHSA-2q8x-3vjh-f757 patch).
        //
        // Laravel's `max:` rule treats its argument as KIBIBYTES for file
        // validators, not bytes. file_upload_max_size() returns bytes, so
        // divide by 1024 and round up before interpolating or the rule is
        // 1024x too permissive.
        $max_kib = (int) ceil(Helper::file_upload_max_size() / 1024);

        return [
            'image' => 'mimes:png,gif,jpg,jpeg,svg,bmp,svg+xml,webp,avif|max:'.$max_kib.'|dimensions:max_width=4096,max_height=4096',
            'avatar' => 'mimes:png,gif,jpg,jpeg,svg,bmp,svg+xml,webp,avif|max:'.$max_kib.'|dimensions:max_width=4096,max_height=4096',
            'favicon' => 'mimes:png,gif,jpg,jpeg,svg,bmp,svg+xml,webp,image/x-icon,image/vnd.microsoft.icon,ico|max:'.$max_kib.'|dimensions:max_width=1024,max_height=1024',
        ];
    }

    /**
     * Per-field overrides for the `max:` rule's validation message. The
     * default Laravel message interpolates the rule argument raw, which
     * reads as "greater than 2048 kilobytes" with our byte-to-KiB
     * conversion. Swap in `file_upload_max_size_readable()` output
     * ("2M", "20M", "2G") so the user-facing message matches the
     * configured PHP limit without exposing the raw KiB value.
     */
    public function messages(): array
    {
        $max = Helper::file_upload_max_size_readable();

        return [
            'image.max' => trans('validation.image_file_too_large', ['max' => $max]),
            'avatar.max' => trans('validation.image_file_too_large', ['max' => $max]),
            'favicon.max' => trans('validation.image_file_too_large', ['max' => $max]),
        ];
    }

    public function response(array $errors)
    {
        return $this->redirector->back()->withInput()->withErrors($errors, $this->errorBag);
    }

    /**
     * Fields that should be traited from base64 to files
     */
    protected function base64FileKeys(): array
    {
        /**
         * image_source is here just legacy reasons. Api\AssetController
         * had it once to allow encoded image uploads.
         */
        return [
            'avatar' => 'auto',
            'image' => 'auto',
            'image_source' => 'auto',
        ];
    }

    /**
     * Handle and store any images attached to this request.
     *
     * Thin wrapper around `ImageUploadService` so callers that already
     * have a `FormRequest` get the file-plus-image_delete handshake
     * for free. Every non-web caller (MCP tools, importers, Livewire)
     * should talk to `ImageUploadService::handle()` directly.
     *
     * @template T of Model
     *
     * @param  T  $item  Item the image is associated with.
     * @param  string  $path  Location for uploaded images, defaults to
     *                        uploads/plural of item type.
     * @return T
     */
    public function handleImages($item, $w = 600, $form_fieldname = 'image', $path = null, $db_fieldname = 'image'): Model
    {
        $file = null;
        if ($this->offsetGet($form_fieldname) instanceof UploadedFile) {
            $file = $this->offsetGet($form_fieldname);
        } elseif ($this->hasFile($form_fieldname)) {
            $file = $this->file($form_fieldname);
        }

        if ($file !== null) {
            return ImageUploadService::handle($file, $item, $w, $form_fieldname, $path, $db_fieldname);
        }

        if ($this->input('image_delete') == '1') {
            return ImageUploadService::deleteExisting($item, $path, $db_fieldname);
        }

        return $item;
    }

    /**
     * Legacy delete path. Prefer `ImageUploadService::deleteExisting`
     * for new callers.
     *
     * @template T of Model
     *
     * @param  T  $item
     * @return T
     */
    public function deleteExistingImage($item, $path = null, $db_fieldname = 'image'): Model
    {
        return ImageUploadService::deleteExisting($item, $path, $db_fieldname);
    }
}
