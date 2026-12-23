<?php

use Illuminate\Database\Migrations\Migration;

class AddEmployeeIdToUsers extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        //
        Schema::table('users', function ($table): void {
            $table->text('employee_num', '50')->nullable()->default(null);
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
        Schema::table('users', function ($table): void {
            $table->dropColumn('employee_num');
        });
    }
}
