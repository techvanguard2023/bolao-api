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
        Schema::create('concursos_encerrados', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bolao_id')->constrained('boloes')->cascadeOnDelete();
            $table->unsignedInteger('concurso');
            $table->decimal('cota_base', 10, 2);
            $table->decimal('total_arrecadado', 12, 2);
            $table->json('participantes');
            $table->unique(['bolao_id', 'concurso']);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('concursos_encerrados');
    }
};
