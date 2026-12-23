<?php

use Illuminate\Database\Migrations\Migration;

class LongerStateFieldInLocation extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('locations', function ($table): void {
            $table->string('state', 32)->nullable()->default(null)->change();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('locations', function ($table): void {
            $table->string('state', 2)->nullable()->default(null)->change();
        });
    }
}
