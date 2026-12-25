<?php

namespace App\Models\Builders\Traits;

use App\Services\ImageUploadService;

/**
 * Query-builder-level gate on image column writes. `Eloquent\Builder::update()`
 * drops to the Query Builder's raw-SQL path and skips every model event,
 * so a bulk `Accessory::where(...)->update(['image' => $x])` bypasses both
 * `setAttribute` and the `saving` event on `ValidatesImageColumn`. This
 * override checks the `$values` array for any image column key and
 * rejects unsafe shapes before sending it up to the parent.
 *
 * Out of scope: raw `DB::table('x')->update(['image' => $x])` sits below
 * the Eloquent builder entirely and is not caught at runtime by this
 * trait. CI covers that gap via the `ImageColumnDirectDbWriteGuardRule`
 * PHPStan rule in `tools/phpstan/Rules/`.
 */
trait GuardsImageColumn
{
    /**
     * @param  array<string, mixed>  $values
     */
    public function update(array $values)
    {
        $model = $this->getModel();

        // The trait only mounts on builders whose model uses
        // `ValidatesImageColumn`, so `imageColumns()` is always
        // defined on `$model`. Reflection is needed only because
        // `imageColumns()` is `protected` on the model trait.
        $columns = new \ReflectionMethod($model, 'imageColumns');
        $columns->setAccessible(true);
        $imageColumns = $columns->invoke($model);

        foreach ($imageColumns as $column) {
            if (! array_key_exists($column, $values)) {
                continue;
            }
            self::assertSafeImageValueForBulkUpdate(class_basename($model), $column, $values[$column]);
        }

        return parent::update($values);
    }

    private static function assertSafeImageValueForBulkUpdate(string $modelLabel, string $column, mixed $value): void
    {
        if ($value === null || $value === '') {
            return;
        }
        if (preg_match('#^https?://#i', (string) $value) === 1) {
            return;
        }
        if (! preg_match(ImageUploadService::CREATED_FILENAME_PATTERN, (string) $value)) {
            throw new \RuntimeException(
                'Refusing bulk update of '.$modelLabel.'::'.$column.' with value '.var_export($value, true).
                '. Image columns must be written via App\Services\ImageUploadService.'
            );
        }
    }
}
