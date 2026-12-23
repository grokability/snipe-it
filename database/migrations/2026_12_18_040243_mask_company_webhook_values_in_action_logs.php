<?php

use App\Models\Company;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Remove historical webhook credentials without losing the change events.
     * GHSA-2fxx-wm6f-473r.
     */
    public function up(): void
    {
        DB::table('action_logs')
            ->where('item_type', Company::class)
            ->whereNotNull('log_meta')
            ->where('log_meta', '!=', '')
            ->select(['id', 'log_meta'])
            ->chunkById(500, function (Collection $rows): void {
                foreach ($rows as $row) {
                    $metadata = json_decode($row->log_meta, true);
                    $maskedMetadata = null;

                    if (is_array($metadata)) {
                        $mask = ['old' => '*************', 'new' => '*************'];
                        if (! array_key_exists('webhook_endpoint', $metadata) || $metadata['webhook_endpoint'] === $mask) {
                            continue;
                        }

                        $metadata['webhook_endpoint'] = $mask;
                        $maskedMetadata = json_encode($metadata, JSON_THROW_ON_ERROR);
                    }

                    // Discard malformed metadata rather than retaining unredacted secrets.
                    DB::table('action_logs')->where('id', $row->id)
                        ->update(['log_meta' => $maskedMetadata]);
                }
            });
    }

    public function down(): void
    {
        // Credential redaction is intentionally irreversible.
    }
};
