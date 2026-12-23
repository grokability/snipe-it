<?php

use Illuminate\Database\Migrations\Migration;

class AddModelNumberToAccessories extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('accessories', function ($table): void {
            $table->string('model_number')->nullable()->default(null);
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('accessories', function ($table): void {
            $table->dropColumn('model_number');
        });
    }
}
