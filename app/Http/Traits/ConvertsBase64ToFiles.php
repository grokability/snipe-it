<?php

namespace App\Http\Traits;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

trait ConvertsBase64ToFiles
{
    protected function base64FileKeys(): array
    {
        return [];
    }

    /**
     * Pulls the Base64 contents for each file key and creates
     * an UploadedFile instance from it and sets it on the
     * request.
     *
     * @return void
     */
    protected function prepareForValidation()
    {
        $flattened = Arr::dot($this->base64FileKeys());

        Collection::make($flattened)->each(function ($filename, $key): void {
            rescue(function () use ($key, $filename): void {
                // dont process plain files
                if ($this->file($key)) {
                    return;
                }

                $base64Contents = $this->input($key);

                if (! $base64Contents) {
                    return;
                }

                // Validate the data URI envelope BEFORE allocating a
                // tempfile.
                if (! Str::startsWith($base64Contents, 'data:') || count(explode(',', $base64Contents)) <= 1) {
                    throw new ValidationException("Need Base64 URL starting with 'data:'");
                }

                $tempFilePath = tempnam(sys_get_temp_dir(), $filename);

                // Clean up the tempfile at the end of the request.
                register_shutdown_function(static function () use ($tempFilePath): void {
                    if (is_file($tempFilePath)) {
                        @unlink($tempFilePath);
                    }
                });

                // PHP has special processing for "data:" URL's.
                $source = fopen($base64Contents, 'r');
                $destination = fopen($tempFilePath, 'w');
                stream_copy_to_stream($source, $destination);
                fclose($source);
                fclose($destination);

                $uploadedFile = new UploadedFile($tempFilePath, $filename, null, null, true);

                Log::debug('Trait: uploadedfile '.$tempFilePath);
                $this->offsetUnset($key);
                Log::debug("Trait: encoded field \"$key\" removed");

                // Inserting new file  to $this-files does not work so have to deal this after
                $this->offsetSet($key, $uploadedFile);
                Log::debug("Trait:  field \"$key\" inserted as UplodedFile");

            }, null, false);
        });
    }
}
/**
 * Loosely based on idea https://github.com/protonemedia/laravel-mixins/tree/master/src/Request
 * */
