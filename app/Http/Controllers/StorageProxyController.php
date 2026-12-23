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
        // Short-circuit for non-S3 installs. The route stays registered
        // so test setup stays uniform, but when the feature flag is off
        // the proxy isn't a feature of this install and a direct hit
        // from a scanner or stale link should 404 immediately without
        // touching the disk.
        if (! config('filesystems.public_s3_proxy')) {
            abort(404);
        }

        if ($this->hasPathTraversalSegments($path)) {
            abort(404);
        }

        $disk = Storage::disk('public');

        // The S3 adapter includes the disk's root prefix in generated URLs,
        // but Flysystem also prepends it internally on every operation.
        // Strip here to avoid double-prefixing, and run the private-
        // prefix denylist on the stripped path so an attacker cannot
        // bypass it by placing the public disk root in the request.
        $root = trim(config('filesystems.disks.public.root', ''), '/');
        if ($root !== '' && str_starts_with($path, $root.'/')) {
            $path = substr($path, strlen($root) + 1);
        }

        // Defense for admins who point the public disk and
        // the private disk at the same S3 bucket.
        if ($this->hasPrivatePrefix($path)) {
            abort(404);
        }

        if (! $disk->fileExists($path)) {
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

        return new StreamedResponse(function () use ($disk, $path): void {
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

    /**
     * Reject any non-canonical path shape before we trust the private-
     * prefix denylist. A substring `../` check won't cut it, since
     * Flysystem's path normalizer strips dot and empty segments
     * (`./private_uploads/x`, `.//private_uploads/x`, `/./a/b`) before
     * the underlying bucket read, so a path that never contains `..`
     * can still resolve to a private prefix once normalization runs.
     * Explode on `/` and refuse any segment that is empty, `.`, or
     * `..`, plus NUL bytes and leading slashes. A canonical request
     * for a legitimate public asset never contains any of these.
     */
    private function hasPathTraversalSegments(string $path): bool
    {
        $normalizedPath = str_replace('\\', '/', $path);

        if (str_contains($normalizedPath, "\0")) {
            return true;
        }
        if (str_starts_with($normalizedPath, '/')) {
            return true;
        }

        foreach (explode('/', $normalizedPath) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                return true;
            }
        }

        return false;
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
        $prefixes = ['private_uploads/', 'backups/'];

        // Straight denylist on the (post-root-strip) disk-relative
        // path. Closes the common same-root shared-bucket layout.
        foreach ($prefixes as $prefix) {
            if (str_starts_with($lower, $prefix)) {
                return true;
            }
        }

        // Cross-root denylist (GHSA-3h5m-g8fc-j2f2): when the default
        // disk's bucket root is non-empty and the public disk root is
        // empty (or different), a request shaped as
        // `<private-root>/private_uploads/<key>` or
        // `<private-root>/backups/<key>` hits the same shared-bucket
        // key as a direct read on the private disk. Reject that shape
        // too. `filesystems.default` is the disk Spatie / private
        // uploads actually resolve against, so reading its configured
        // root is what the attacker is trying to reach.
        $defaultDisk = (string) config('filesystems.default', '');
        $privateRoot = trim(strtolower((string) config("filesystems.disks.{$defaultDisk}.root", '')), '/');
        if ($privateRoot !== '') {
            foreach ($prefixes as $prefix) {
                if (str_starts_with($lower, $privateRoot . '/' . $prefix)) {
                    return true;
                }
            }
        }

        return false;
    }
}
