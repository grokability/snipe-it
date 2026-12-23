<?php

use Illuminate\Database\Migrations\Migration;

class AddDeletedAtModels extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('models', function ($table): void {
            $table->softDeletes();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('models', function ($table): void {
            $table->dropColumn('deleted_at');
        });
    }
}
