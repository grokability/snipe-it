<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('settings', function (Blueprint $table): void {
            $table->text('mcp_auto_approve_hosts')->nullable()->after('mcp_trusted_redirect_domains');
        });

        DB::table('settings')
            ->whereNull('mcp_auto_approve_hosts')
            ->update([
                'mcp_auto_approve_hosts' => "https://claude.ai\nhttps://chatgpt.com\n",
            ]);
    }

    public function down(): void
    {
        Schema::table('settings', function (Blueprint $table): void {
            $table->dropColumn('mcp_auto_approve_hosts');
        });
    }
};
