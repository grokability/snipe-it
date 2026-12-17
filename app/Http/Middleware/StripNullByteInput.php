<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Strip NUL bytes from request input.
 */
class StripNullByteInput
{
    public function handle(Request $request, Closure $next): Response
    {
        $stripped = [];
        $sanitized = $this->stripNullBytes($request->all(), $stripped);

        if (! empty($stripped)) {
            Log::info('Stripped NUL byte(s) from request input', [
                'path' => $request->path(),
                'method' => $request->method(),
                'ip' => $request->ip(),
                'fields' => $stripped,
            ]);

            $request->replace($sanitized);
        }

        return $next($request);
    }

    /**
     * Walks the input bag, strips NUL from string leaves, and records the
     * dotted key path of every value touched so the log entry names where
     * the NUL came from without dumping the (possibly PII-laden) value.
     */
    private function stripNullBytes(mixed $value, array &$stripped, string $prefix = ''): mixed
    {
        if (is_string($value)) {
            if (str_contains($value, "\0")) {
                $stripped[] = $prefix;

                return str_replace("\0", '', $value);
            }

            return $value;
        }

        if (is_array($value)) {
            $result = [];
            foreach ($value as $key => $inner) {
                $childPrefix = $prefix === '' ? (string) $key : $prefix.'.'.$key;
                $result[$key] = $this->stripNullBytes($inner, $stripped, $childPrefix);
            }

            return $result;
        }

        return $value;
    }
}
