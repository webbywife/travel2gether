<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stop_options', function (Blueprint $table) {
            $table->string('thumb_url', 500)->nullable();
            $table->string('photo_source', 16)->nullable();
            $table->string('photo_credit', 160)->nullable();
            $table->string('photo_credit_url', 500)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('stop_options', function (Blueprint $table) {
            $table->dropColumn(['thumb_url', 'photo_source', 'photo_credit', 'photo_credit_url']);
        });
    }
};
