<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * La demonstration comme le jour J (decision du proprietaire du projet, 2026-12-08) : des cartes
     * fictives a QR, propres a la partie d'essai, avec une entree simulee, et la provenance des
     * questions de l'essai, qui decide qui peut l'animer. Le code d'une carte est garde en clair pour la
     * reafficher et la reimprimer : il n'ouvre que l'essai.
     */
    public function up(): void
    {
        Schema::table('quizzes', function (Blueprint $table) {
            $table->string('rehearsal_source', 10)->nullable();
        });

        Schema::create('quiz_rehearsal_cards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quiz_id')->constrained()->cascadeOnDelete();
            $table->string('name', 40);
            $table->string('code', 64)->unique();
            $table->dateTime('entered_at')->nullable();
            $table->timestamps();
        });

        Schema::table('quiz_players', function (Blueprint $table) {
            $table->foreignId('rehearsal_card_id')->nullable()->unique()->constrained('quiz_rehearsal_cards')->cascadeOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('quiz_players', function (Blueprint $table) {
            $table->dropUnique(['rehearsal_card_id']);
            $table->dropConstrainedForeignId('rehearsal_card_id');
        });
        Schema::dropIfExists('quiz_rehearsal_cards');
        Schema::table('quizzes', function (Blueprint $table) {
            $table->dropColumn('rehearsal_source');
        });
    }
};
