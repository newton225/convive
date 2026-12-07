<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * La partie d'essai (decision du proprietaire du projet, 2026-12-07, accord explicite sur les deux
     * changements de structure) : un evenement peut porter, a cote de son vrai jeu, un jeu d'essai fait de
     * questions de demonstration ; ses joueurs n'ont pas de billet, seulement un prenom. Un evenement garde
     * un seul vrai jeu et un seul essai : l'unicite porte desormais sur l'evenement et le drapeau.
     */
    public function up(): void
    {
        Schema::table('quizzes', function (Blueprint $table) {
            $table->boolean('is_rehearsal')->default(false);
            $table->string('rehearsal_code', 64)->nullable()->unique();
        });

        // L'index compose est pose avant le retrait de l'ancien : la cle etrangere de event_id garde un index.
        Schema::table('quizzes', function (Blueprint $table) {
            $table->unique(['event_id', 'is_rehearsal']);
        });

        Schema::table('quizzes', function (Blueprint $table) {
            $table->dropUnique(['event_id']);
        });

        Schema::table('quiz_players', function (Blueprint $table) {
            $table->foreignId('ticket_id')->nullable()->change();
            $table->string('display_name', 40)->nullable();
        });
    }

    /**
     * Reverse the migrations. Les essais disparaissent : leurs joueurs n'ont pas de billet a garder.
     */
    public function down(): void
    {
        DB::table('quizzes')->where('is_rehearsal', true)->delete();

        Schema::table('quiz_players', function (Blueprint $table) {
            $table->dropColumn('display_name');
            $table->foreignId('ticket_id')->nullable(false)->change();
        });

        Schema::table('quizzes', function (Blueprint $table) {
            $table->unique(['event_id']);
        });

        Schema::table('quizzes', function (Blueprint $table) {
            $table->dropUnique(['event_id', 'is_rehearsal']);
            $table->dropUnique(['rehearsal_code']);
            $table->dropColumn(['is_rehearsal', 'rehearsal_code']);
        });
    }
};
