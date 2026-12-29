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
        Schema::create('resultados_loteria', function (Blueprint $table) {
            $table->id();
            $table->string('modalidade', 30);
            $table->unsignedInteger('concurso');
            $table->date('data_apuracao')->nullable();
            $table->json('dezenas');
            $table->json('dezenas_segundo_sorteio')->nullable();
            $table->json('trevos')->nullable();
            $table->boolean('acumulado')->default(false);
            $table->decimal('valor_acumulado_proximo', 15, 2)->nullable();
            $table->date('data_proximo_concurso')->nullable();
            $table->unsignedInteger('numero_concurso_proximo')->nullable();
            $table->unique(['modalidade', 'concurso']);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('resultados_loteria');
    }
};
