<?php

namespace App\Services\Placeholders;

/**
 * Safe dot-path resolver for placeholder surfaces (labels, sync
 * adapters, asset-tag patterns). Walks a path segment-by-segment with
 * `$current->{$segment}` only after the whole path passes the
 * caller's PlaceholderAllowlist. A path that is not on the allowlist
 * returns null without ever touching the object graph, so a caller
 * can never reach `password`, `two_factor_secret`, `permissions`, or
 * any other attribute the consumer surface was not designed to
 * expose.
 *
 * Consumers that need slightly different semantics for specific paths
 * (e.g. the labels surface's `assignedTo` / `displayName` shortcut,
 * which returns a presented name instead of the raw relation) should
 * handle those as caller-side special cases before delegating to the
 * resolver.
 */
class PlaceholderResolver
{
    public static function resolve(object $root, string $path, PlaceholderAllowlist $allowlist): mixed
    {
        if (! $allowlist->isAllowed($path)) {
            return null;
        }

        $current = $root;
        foreach (explode('.', $path) as $segment) {
            if (! is_object($current)) {
                return null;
            }

            try {
                $current = $current->{$segment};
            } catch (\Throwable) {
                return null;
            }
        }

        return $current;
    }
}
