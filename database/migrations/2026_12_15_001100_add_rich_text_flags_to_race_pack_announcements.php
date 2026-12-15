<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', fn (Blueprint $table) => $table->boolean('racepack_information_is_html')->default(false));
        Schema::table('race_pack_mailings', fn (Blueprint $table) => $table->boolean('body_is_html')->default(false));
    }

    public function down(): void
    {
        Schema::table('race_pack_mailings', fn (Blueprint $table) => $table->dropColumn('body_is_html'));
        Schema::table('events', fn (Blueprint $table) => $table->dropColumn('racepack_information_is_html'));
    }
};
