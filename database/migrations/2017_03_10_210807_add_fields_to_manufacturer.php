<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddFieldsToManufacturer extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('manufacturers', function (Blueprint $table): void {
            $table->string('url')->nullable()->default(null);
            $table->string('support_url')->nullable()->default(null);
            $table->string('support_phone')->nullable()->default(null);
            $table->string('support_email')->nullable()->default(null);
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('manufacturers', function ($table): void {
            $table->dropColumn('url');
            $table->dropColumn('support_url');
            $table->dropColumn('support_phone');
            $table->dropColumn('support_email');
        });
    }
}
