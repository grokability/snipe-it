<?php

use Illuminate\Database\Migrations\Migration;

class AddLogoAndColorsToSettings extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        //
        Schema::table('settings', function ($table): void {
            $table->string('logo')->nullable()->default(null);
            $table->string('header_color')->nullable()->default(null);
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
        Schema::table('settings', function ($table): void {
            $table->dropColumn('logo');
            $table->dropColumn('header_color');
        });
    }
}
