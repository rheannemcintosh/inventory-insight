<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('items', function (Blueprint $table) {
            $table->id();
            // Does not cascade, so that the Location model deletes each item
            // itself and its deletion is saved in the activity log.
            $table->foreignId('location_id')->constrained()->noActionOnDelete();
            // The same as a location's name, so that upper and lower case are
            // ignored but names with different emoji can be told apart.
            $table->string('name', 100)->collation('Latin1_General_100_CI_AS_SC');
            $table->integer('quantity');
            $table->string('use', 32);
            // When the quantity was last known to be right, which can be long
            // before the item was last changed.
            $table->date('accurate_on');
            $table->timestamps();

            $table->unique(['location_id', 'name']);
        });

        // SQL Server has no unsigned numbers, so this is what rules out less
        // than zero.
        DB::statement('alter table [items] add constraint [items_quantity_check] check ([quantity] >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('items');
    }
};
