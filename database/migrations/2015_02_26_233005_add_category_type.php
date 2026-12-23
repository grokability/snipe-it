<?php

use Illuminate\Database\Migrations\Migration;

class AddCategoryType extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        //
        Schema::table('categories', function ($table): void {
            $table->string('category_type')->nullable()->default('asset');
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
        Schema::table('categories', function ($table): void {
            $table->dropColumn('category_type');
        });
    }
}
