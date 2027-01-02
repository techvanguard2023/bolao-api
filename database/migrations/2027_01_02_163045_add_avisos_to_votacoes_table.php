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
        Schema::table('votacoes', function (Blueprint $table) {
            $table->boolean('avisar_grupo')->default(false);
            $table->dateTime('abertura_avisada_em')->nullable();
            $table->dateTime('lembrete_em')->nullable();
            $table->string('erro_do_aviso')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('votacoes', function (Blueprint $table) {
            $table->dropColumn(['avisar_grupo', 'abertura_avisada_em', 'lembrete_em', 'erro_do_aviso']);
        });
    }
};
