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
        Schema::create('resultados_manuais', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bolao_id')->constrained('boloes')->cascadeOnDelete();
            $table->unsignedInteger('concurso');
            $table->json('dezenas');
            $table->json('dezenas_segundo_sorteio')->nullable();
            $table->timestamps();
            $table->unique(['bolao_id', 'concurso']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('resultados_manuais');
    }
};
