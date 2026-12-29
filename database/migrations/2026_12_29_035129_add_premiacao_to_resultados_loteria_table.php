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
        Schema::table('resultados_loteria', function (Blueprint $table) {
            $table->unsignedInteger('ganhadores_principal')->nullable()->after('acumulado');
            $table->decimal('premio_principal', 15, 2)->nullable()->after('ganhadores_principal');
            $table->decimal('total_premios', 16, 2)->nullable()->after('premio_principal');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('resultados_loteria', function (Blueprint $table) {
            $table->dropColumn(['ganhadores_principal', 'premio_principal', 'total_premios']);
        });
    }
};
