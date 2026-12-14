<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('email_drafts', function (Blueprint $table) {
            // The number for the next block id (b1, b2, ...). Only goes up, so a removed block's id is never reused.
            $table->unsignedInteger('next_block')->default(1);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('email_drafts', function (Blueprint $table) {
            $table->dropColumn('next_block');
        });
    }
};
