<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Le jeu de questions projete pendant l'evenement (decision du proprietaire du projet,
     * 2026-12-06, docs/superpowers/specs/2026-12-06-jeu-questions-design.md). Les contraintes
     * d'unicite portent les regles du jeu : un billet joue une fois par jeu, un joueur repond une
     * fois par question, une question n'a qu'un tirage.
     */
    public function up(): void
    {
        Schema::create('quizzes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->unique()->constrained()->cascadeOnDelete();
            $table->boolean('requires_arrival')->default(true);
            $table->string('phase')->default('idle');
            $table->unsignedBigInteger('current_question_id')->nullable();
            $table->dateTime('opened_at')->nullable();
            $table->dateTime('closes_at')->nullable();
            $table->dateTime('started_at')->nullable();
            $table->dateTime('ended_at')->nullable();
            $table->timestamps();
        });

        Schema::create('quiz_rounds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quiz_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->unsignedInteger('position');
            $table->timestamps();

            $table->index(['quiz_id', 'position']);
        });

        Schema::create('quiz_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quiz_round_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('position');
            $table->string('type');
            $table->text('prompt');
            $table->unsignedSmallInteger('duration_seconds')->default(20);
            $table->dateTime('played_at')->nullable();
            $table->timestamps();

            $table->index(['quiz_round_id', 'position']);
        });

        Schema::create('quiz_options', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quiz_question_id')->constrained()->cascadeOnDelete();
            $table->string('label', 10);
            $table->text('text');
            $table->boolean('is_correct')->default(false);
            $table->unsignedSmallInteger('position');
            $table->timestamps();
        });

        Schema::create('quiz_players', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quiz_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ticket_id')->constrained()->cascadeOnDelete();
            $table->string('device_token_hash', 64)->nullable()->unique();
            $table->dateTime('joined_at');
            $table->dateTime('released_at')->nullable();
            $table->timestamps();

            $table->unique(['quiz_id', 'ticket_id']);
        });

        Schema::create('quiz_answers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quiz_player_id')->constrained()->cascadeOnDelete();
            $table->foreignId('quiz_question_id')->constrained()->cascadeOnDelete();
            $table->json('selected_option_ids');
            $table->boolean('is_correct');
            $table->dateTime('received_at');
            $table->timestamps();

            $table->unique(['quiz_player_id', 'quiz_question_id']);
            $table->index(['quiz_question_id', 'is_correct']);
        });

        Schema::create('quiz_draws', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quiz_question_id')->unique()->constrained()->cascadeOnDelete();
            // Pas de cle etrangere en cascade : un gagnant dont l'inscription est supprimee apres
            // coup laisse un tirage sans gagnant nomme, pas un tirage efface du journal.
            $table->foreignId('winner_player_id')->nullable()->constrained('quiz_players')->nullOnDelete();
            $table->unsignedInteger('eligible_count');
            $table->unsignedBigInteger('drawn_by_user_id');
            $table->dateTime('drawn_at');
            $table->dateTime('handed_out_at')->nullable();
            $table->unsignedBigInteger('handed_out_by_user_id')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('quiz_draws');
        Schema::dropIfExists('quiz_answers');
        Schema::dropIfExists('quiz_players');
        Schema::dropIfExists('quiz_options');
        Schema::dropIfExists('quiz_questions');
        Schema::dropIfExists('quiz_rounds');
        Schema::dropIfExists('quizzes');
    }
};
