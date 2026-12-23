<?php

use Illuminate\Database\Migrations\Migration;

class AddLocalonlyToSettings extends Migration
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
            $table->boolean('load_remote')->default(1);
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
            $table->dropColumn('load_remote');
        });
    }
}
