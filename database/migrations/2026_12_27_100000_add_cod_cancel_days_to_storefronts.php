<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * After how many days an online cash order that nobody packed is cancelled.
 * Null: never.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('storefronts', fn (Blueprint $table) => $table->unsignedTinyInteger('cod_cancel_days')->nullable()->default(3)->after('cod_enabled'));
    }

    public function down(): void
    {
        Schema::table('storefronts', fn (Blueprint $table) => $table->dropColumn('cod_cancel_days'));
    }
};
