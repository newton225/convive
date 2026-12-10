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
     * Le classement a points a la place du tirage par question (decision du proprietaire du projet,
     * 2026-12-10) : temps de reponse en millisecondes pour departager, reponse affichee marquee sur la
     * question (elle seule rapporte un point), et les podiums figes avec la remise de leurs lots. La
     * table des tirages n'est pas supprimee.
     */
    public function up(): void
    {
        Schema::table('quizzes', function (Blueprint $table) {
            $table->unsignedBigInteger('question_opened_ms')->nullable();
        });

        Schema::table('quiz_questions', function (Blueprint $table) {
            $table->dateTime('revealed_at')->nullable();
        });

        Schema::table('quiz_answers', function (Blueprint $table) {
            $table->unsignedInteger('response_ms')->nullable();
        });

        Schema::create('quiz_awards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quiz_id')->constrained()->cascadeOnDelete();
            // Nulle : le classement general.
            $table->foreignId('quiz_round_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('scope', 30);
            $table->unsignedTinyInteger('rank');
            $table->foreignId('quiz_player_id')->nullable()->constrained('quiz_players')->nullOnDelete();
            $table->unsignedInteger('points');
            $table->unsignedBigInteger('total_ms');
            $table->dateTime('handed_out_at')->nullable();
            $table->unsignedBigInteger('handed_out_by_user_id')->nullable();
            $table->timestamps();

            $table->unique(['quiz_id', 'scope', 'rank']);
        });

        // Les parties commencees sous l'ancien deroulement : la question tiree redevient « reponse
        // affichee », et ses reponses comptent.
        DB::table('quizzes')->where('phase', 'drawn')->update(['phase' => 'revealed']);
        DB::table('quiz_questions')
            ->whereIn('id', DB::table('quiz_draws')->select('quiz_question_id'))
            ->update(['revealed_at' => DB::raw('played_at')]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('quiz_awards');

        Schema::table('quiz_answers', function (Blueprint $table) {
            $table->dropColumn('response_ms');
        });
        Schema::table('quiz_questions', function (Blueprint $table) {
            $table->dropColumn('revealed_at');
        });
        Schema::table('quizzes', function (Blueprint $table) {
            $table->dropColumn('question_opened_ms');
        });
    }
};
