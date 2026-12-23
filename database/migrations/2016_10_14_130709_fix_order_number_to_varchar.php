<?php

use Illuminate\Database\Migrations\Migration;

class FixOrderNumberToVarchar extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('consumables', function ($table): void {
            $table->string('order_number')->nullable()->default(null)->change();
        });

        Schema::table('components', function ($table): void {
            $table->string('order_number')->nullable()->default(null)->change();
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
            $table->integer('order_number')->nullable()->default(null)->change();
        });

        Schema::table('components', function ($table): void {
            $table->integer('order_number')->nullable()->default(null)->change();
        });
    }
}
