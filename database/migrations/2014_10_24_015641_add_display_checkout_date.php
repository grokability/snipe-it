<?php

use Illuminate\Database\Migrations\Migration;

class AddDisplayCheckoutDate extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('settings', function ($table): void {
            $table->integer('display_checkout_date')->nullable()->default(null);
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('settings', function ($table): void {
            $table->dropColumn('display_checkout_date');
        });
    }
}
