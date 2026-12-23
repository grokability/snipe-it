<?php

use Illuminate\Database\Migrations\Migration;

class AddDepreciateToAssets extends Migration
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
            $table->boolean('depreciate')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('assets', function ($table): void {
            $table->dropColumn('depreciate');
        });
    }
}
