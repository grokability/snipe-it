<?php

use Illuminate\Database\Migrations\Migration;

class AddRtdLocationToAssets extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        //
        Schema::table('assets', function ($table): void {
            $table->integer('rtd_location_id')->nullable()->default(null);
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        //
        Schema::table('assets', function ($table): void {
            $table->dropColumn('rtd_location_id');
        });
    }
}
