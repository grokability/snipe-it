<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class StorageProxyController extends Controller
{
    /**
     * Proxy files from the "public" storage disk through the application.
     *
     * When PUBLIC_S3_PROXY is enabled, this serves files that would normally
     * be accessed directly from S3 (images, logos, avatars, etc.), allowing
     * a fully private S3 bucket setup.
     */
    public function show(string $path): Response|StreamedResponse
    {
        if ($this->hasPathTraversalSegments($path)) {
            abort(404);
        }

        // Defense in depth for admins who point the public disk and
        // the private disk at the same S3 bucket with null bucket
        // roots on both (shared-namespace single-bucket mode). In
        // that layout a request for private_uploads/* or backups/*
        // on the public disk resolves to real private content. Snipe-IT
        // writes private content to `private_uploads/` and Spatie
        // writes backups to `backups/`, so an explicit denylist on
        // those prefixes closes the exposure without affecting any
        // documented public asset path.
        if ($this->hasPrivatePrefix($path)) {
            abort(404);
        }

        $disk = Storage::disk('public');

        // The S3 adapter includes the disk's root prefix in generated URLs,
        // but Flysystem also prepends it internally on every operation.
        // Strip it here to avoid double-prefixing.
        $root = trim(config('filesystems.disks.public.root', ''), '/');
        if ($root !== '' && str_starts_with($path, $root.'/')) {
            $path = substr($path, strlen($root) + 1);
        }

        if (! $disk->exists($path)) {
            abort(404);
        }

        $mimeType = $disk->mimeType($path) ?: 'application/octet-stream';
        $lastModified = $disk->lastModified($path);
        $etag = md5($path.$lastModified);
        $size = $disk->size($path);

        if ($this->isNotModified($etag, $lastModified)) {
            return response('', 304)
                ->header('ETag', '"'.$etag.'"')
                ->header('Cache-Control', 'public, max-age=86400');
        }

        return new StreamedResponse(function () use ($disk, $path) {
            $stream = $disk->readStream($path);
            fpassthru($stream);
            if (is_resource($stream)) {
                fclose($stream);
            }
        }, 200, [
            'Content-Type' => $mimeType,
            'Content-Length' => $size,
            'ETag' => '"'.$etag.'"',
            'Last-Modified' => gmdate('D, d M Y H:i:s', $lastModified).' GMT',
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }

    private function isNotModified(string $etag, int $lastModified): bool
    {
        $requestEtag = request()->header('If-None-Match');
        if ($requestEtag && $requestEtag === '"'.$etag.'"') {
            return true;
        }

        $ifModifiedSince = request()->header('If-Modified-Since');
        if ($ifModifiedSince && strtotime($ifModifiedSince) >= $lastModified) {
            return true;
        }

        return false;
    }

    private function hasPathTraversalSegments(string $path): bool
    {
        $normalizedPath = str_replace('\\', '/', $path);

        return str_contains($normalizedPath, "\0")
            || str_starts_with($normalizedPath, '/')
            || str_contains($normalizedPath, '../')
            || str_contains($normalizedPath, '/..')
            || str_ends_with($normalizedPath, '/..')
            || $normalizedPath === '..';
    }

    /**
     * Known-private top-level prefixes that must never be served by the
     * storage-proxy, even if the admin has pointed the public disk at
     * a shared single-bucket namespace. Case-insensitive so a mixed-case
     * key cannot slip past the straight match.
     */
    private function hasPrivatePrefix(string $path): bool
    {
        $lower = strtolower(str_replace('\\', '/', $path));

        foreach (['private_uploads/', 'backups/'] as $prefix) {
            if (str_starts_with($lower, $prefix)) {
                return true;
            }
        }

        return false;
    }
}
