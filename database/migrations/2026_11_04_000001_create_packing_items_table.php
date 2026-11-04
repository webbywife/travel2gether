<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Packing checklist. user_id null = the group's shared list (anyone on the
 * trip can tick it or say they'll bring it); user_id set = that member's
 * private list, never shown to anyone else.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('packing_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trip_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('label', 80);
            $table->string('category', 24)->default('Other');
            $table->string('reason', 140)->nullable();
            $table->boolean('checked')->default(false);
            $table->foreignId('claimed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('added_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('source', 8)->default('user'); // user | ai
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();

            $table->index(['trip_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('packing_items');
    }
};
