<?php

use Illuminate\Database\Migrations\Migration;

class AddFieldsMaintainedTermToLicenses extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('licenses', function ($table): void {
            $table->date('termination_date')->nullable();
            $table->boolean('maintained')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('licenses', function ($table): void {
            $table->dropColumn('termination_date');
            $table->dropColumn('maintained');
        });
    }
}
