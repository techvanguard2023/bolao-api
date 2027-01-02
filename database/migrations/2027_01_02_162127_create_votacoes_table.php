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
        Schema::create('votacoes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bolao_id')->constrained('boloes')->cascadeOnDelete();
            $table->unsignedInteger('concurso');
            $table->unsignedTinyInteger('quantidade_numeros');
            $table->dateTime('encerra_em');
            $table->timestamps();
            $table->unique(['bolao_id', 'concurso']);
        });

        Schema::create('votos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('votacao_id')->constrained('votacoes')->cascadeOnDelete();
            $table->foreignId('participante_id')->constrained('participantes')->cascadeOnDelete();
            $table->json('numeros');
            $table->timestamps();
            $table->unique(['votacao_id', 'participante_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('votos');
        Schema::dropIfExists('votacoes');
    }
};
