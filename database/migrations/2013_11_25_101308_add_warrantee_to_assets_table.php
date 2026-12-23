<?php

use Illuminate\Database\Migrations\Migration;

class AddWarranteeToAssetsTable extends Migration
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
            $table->integer('warrantee_months')->nullable();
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
            $table->dropColumn('warrantee_months');
        });
    }
}
