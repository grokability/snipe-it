<?php

use Illuminate\Database\Migrations\Migration;

class AddMacAddressToAsset extends Migration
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
            $table->string('mac_address')->nullable()->default(null);
        });

        Schema::table('models', function ($table): void {
            $table->boolean('show_mac_address')->default(0);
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
            $table->dropColumn('mac_address');
        });

        Schema::table('models', function ($table): void {
            $table->dropColumn('show_mac_address');
        });
    }
}
