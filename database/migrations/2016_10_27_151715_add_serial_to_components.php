<?php

use Illuminate\Database\Migrations\Migration;

class AddSerialToComponents extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('components', function ($table): void {
            $table->string('serial_number')->nullable()->default(null);
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('components', function ($table): void {
            $table->dropColumn('serial_number');
        });
    }
}
