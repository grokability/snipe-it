<?php

use Illuminate\Database\Migrations\Migration;

class AddAccessoriesUserTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        //
        Schema::create('accessories_users', function ($table): void {
            $table->increments('id');
            $table->integer('user_id')->nullable()->default(null);
            $table->integer('accessory_id')->nullable()->default(null);
            $table->integer('assigned_to')->nullable()->default(null);
            $table->timestamps();
        });

        Schema::table('accessories', function ($table): void {
            $table->integer('location_id')->nullable()->default(null);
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
        Schema::drop('accessories_users');

        Schema::table('accessories', function ($table): void {
            $table->dropColumn('location_id');
        });
    }
}
