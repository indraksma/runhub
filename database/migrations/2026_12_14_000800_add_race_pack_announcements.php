<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->boolean('show_racepack_announcement')->default(false);
            $table->uuid('racepack_announcement_revision')->nullable();
        });

        Schema::create('race_pack_mailings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->uuid('confirmation_token')->unique();
            $table->string('subject', 512);
            $table->text('body');
            $table->timestamps();
        });

        Schema::create('race_pack_mail_recipients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('race_pack_mailing_id')->constrained()->cascadeOnDelete();
            $table->foreignId('registration_id')->constrained()->cascadeOnDelete();
            $table->string('email');
            $table->string('status')->default('queued');
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
            $table->unique(['race_pack_mailing_id', 'registration_id'], 'race_pack_mailing_registration_unique');
            $table->index(['race_pack_mailing_id', 'status'], 'race_pack_mailing_status_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('race_pack_mail_recipients');
        Schema::dropIfExists('race_pack_mailings');
        Schema::table('events', function (Blueprint $table) {
            $table->dropColumn(['show_racepack_announcement', 'racepack_announcement_revision']);
        });
    }
};
