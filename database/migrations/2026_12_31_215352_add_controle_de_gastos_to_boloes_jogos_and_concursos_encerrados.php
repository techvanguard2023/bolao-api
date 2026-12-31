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
        Schema::table('jogos', function (Blueprint $table) {
            $table->decimal('valor_pago', 12, 2)->nullable()->after('numeros');
        });

        Schema::table('boloes', function (Blueprint $table) {
            $table->decimal('saldo_anterior', 12, 2)->default(0)->after('concurso_atual');
        });

        Schema::table('concursos_encerrados', function (Blueprint $table) {
            $table->decimal('saldo_anterior', 12, 2)->default(0)->after('total_arrecadado');
            $table->decimal('total_gasto', 12, 2)->nullable()->after('saldo_anterior');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('concursos_encerrados', function (Blueprint $table) {
            $table->dropColumn(['saldo_anterior', 'total_gasto']);
        });

        Schema::table('boloes', function (Blueprint $table) {
            $table->dropColumn('saldo_anterior');
        });

        Schema::table('jogos', function (Blueprint $table) {
            $table->dropColumn('valor_pago');
        });
    }
};
