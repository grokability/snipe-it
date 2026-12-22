<?php

namespace App\Services\Placeholders;

/**
 * Narrow allowlist of dot-paths a specific placeholder consumer
 * (labels, sync adapters, asset tag patterns, etc.) is permitted to
 * resolve against a model. PlaceholderResolver walks the path only
 * when `isAllowed()` returns true for the *exact* string, so a caller
 * can never reach an attribute the consumer surface was not designed
 * to expose via dot-notation, etc.
 *
 * Each consumer surface has one implementation. Sync adapters may (future)
 * register a broader set because they intentionally stream internal
 * fields to external systems the admin trusts. Labels keep theirs
 * tight because the result ends up printed on paper for anyone to see.
 */
interface PlaceholderAllowlist
{
    public function isAllowed(string $path): bool;
}
