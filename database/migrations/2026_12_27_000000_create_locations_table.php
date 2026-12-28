<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('locations', function (Blueprint $table) {
            $table->id();
            // Neither foreign key cascades, because SQL Server does not allow it
            // from a table to itself. The Location and User models delete instead.
            $table->foreignId('user_id')->constrained()->noActionOnDelete();
            $table->foreignId('parent_id')->nullable()->index()->constrained('locations')->noActionOnDelete();
            $table->string('kind', 32);
            // Ignores upper and lower case, as the default does, but unlike the
            // default it can tell names with different emoji apart.
            $table->string('name', 100)->collation('Latin1_General_100_CI_AS_SC');
            $table->string('description')->nullable();
            $table->timestamps();

            // SQL Server treats nulls as equal here, so this covers rooms too.
            $table->unique(['user_id', 'parent_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('locations');
    }
};
