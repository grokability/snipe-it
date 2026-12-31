<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const INDEX_NAME = 'cf_fieldset_field_unique';

    public function up(): void
    {
        $table = 'custom_field_custom_fieldset';

        if (! Schema::hasTable($table)) {
            return;
        }

        // Remove pre-existing duplicate pivot rows, preferring required=true then lowest id.
        $seen = [];
        $dupIds = [];
        foreach (DB::table($table)
            ->select(['id', 'custom_fieldset_id', 'custom_field_id', 'required'])
            ->orderByDesc('required')
            ->orderBy('id')
            ->cursor() as $row) {
            if ($row->custom_fieldset_id === null || $row->custom_field_id === null) {
                continue;
            }

            $key = $row->custom_fieldset_id.':'.$row->custom_field_id;
            if (isset($seen[$key])) {
                $dupIds[] = $row->id;
            } else {
                $seen[$key] = true;
            }
        }

        foreach (array_chunk($dupIds, 500) as $chunk) {
            DB::table($table)->whereIn('id', $chunk)->delete();
        }

        if (! $this->indexExists($table, self::INDEX_NAME)) {
            Schema::table($table, function (Blueprint $blueprint): void {
                $blueprint->unique(['custom_fieldset_id', 'custom_field_id'], self::INDEX_NAME);
            });
        }
    }

    public function down(): void
    {
        $table = 'custom_field_custom_fieldset';

        if (! Schema::hasTable($table) || ! $this->indexExists($table, self::INDEX_NAME)) {
            return;
        }

        Schema::table($table, function (Blueprint $blueprint): void {
            $blueprint->dropUnique(self::INDEX_NAME);
        });
    }

    private function indexExists(string $table, string $index): bool
    {
        return collect(Schema::getIndexes($table))
            ->pluck('name')
            ->contains($index);
    }
};
