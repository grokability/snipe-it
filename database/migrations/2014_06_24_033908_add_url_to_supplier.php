<?php

use Illuminate\Database\Migrations\Migration;

class AddUrlToSupplier extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('suppliers', function ($table): void {
            $table->string('url', 250)->nullable()->default(null);
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('suppliers', function ($table): void {
            $table->dropColumn('url');
        });
    }
}
