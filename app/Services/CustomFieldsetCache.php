<?php

namespace App\Services;

use App\Models\CustomFieldset;
use Closure;

class CustomFieldsetCache
{
    protected array $fieldsets = [];

    public function remember(string $key, Closure $callback): ?CustomFieldset
    {
        if (! array_key_exists($key, $this->fieldsets)) {
            $this->fieldsets[$key] = $callback();
        }
        return $this->fieldsets[$key];
    }

    public function clear(): void
    {
        $this->fieldsets = [];
    }
}