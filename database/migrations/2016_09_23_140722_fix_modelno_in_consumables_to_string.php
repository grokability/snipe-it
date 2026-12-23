<?php

use Illuminate\Database\Migrations\Migration;

class FixModelnoInConsumablesToString extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('consumables', function ($table): void {
            $table->string('model_no')->nullable()->default(null)->change();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('consumables', function ($table): void {
            $table->integer('model_no')->nullable()->default(null)->change();
        });
    }
}
