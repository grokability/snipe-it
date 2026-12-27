<?php

namespace App\Mcp\Traits;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

/**
 * Applies the `filter` argument of the MCP bulk delete tools, one field
 * at a time.
 *
 * An empty filter, or a field that does not change the query, throws a
 * ValidationException, which Laravel MCP converts into a tool error
 * response.
 */
trait AppliesBulkDeleteFilter
{
    /**
     * @param  string  $scope  Search scope to apply: TextSearch, or TextSearchWithoutSerial for licenses
     *
     * @throws ValidationException
     */
    protected function applyBulkDeleteFilter(Builder $query, mixed $filter, string $scope = 'TextSearch'): void
    {
        if (is_string($filter)) {
            $decoded = json_decode(preg_replace('/^filter:/', '', trim($filter)), true);

            if (! is_array($decoded) && trim($filter) !== '') {
                $query->{$scope}($filter);

                return;
            }

            $filter = $decoded;
        }

        if (! is_array($filter) || $filter === [] || array_is_list($filter)) {
            throw ValidationException::withMessages(['filter' => trans('mcp.bulk_filter_invalid')]);
        }

        foreach ($filter as $field => $value) {
            $sqlBefore = $query->toSql();
            $query->{$scope}([$field => $value]);

            if ($query->toSql() === $sqlBefore) {
                throw ValidationException::withMessages([
                    'filter' => trans('mcp.bulk_filter_field_ignored', ['field' => $field]),
                ]);
            }
        }
    }
}
