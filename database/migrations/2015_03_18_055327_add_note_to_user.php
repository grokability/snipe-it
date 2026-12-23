<?php

use Illuminate\Database\Migrations\Migration;

class AddNoteToUser extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('users', function ($table): void {
            $table->text('notes')->nullable();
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
            $table->dropColumn('notes');
        });
    }
}
