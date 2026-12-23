<?php

use Illuminate\Database\Migrations\Migration;

class AddManagerToUsersTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('users', function ($table): void {
            $table->integer('manager_id')->nullable()->default(null);
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('users', function ($table): void {
            $table->dropColumn('manager_id');
        });
    }
}
