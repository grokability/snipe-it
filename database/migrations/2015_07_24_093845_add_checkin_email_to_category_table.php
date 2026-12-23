<?php

use Illuminate\Database\Migrations\Migration;

class AddCheckinEmailToCategoryTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('categories', function ($table): void {
            $table->boolean('checkin_email')->default(0);
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('categories', function ($table): void {
            $table->dropColumn('checkin_email');
        });
    }
}
