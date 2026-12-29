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
        Schema::table('boloes', function (Blueprint $table) {
            $table->unsignedInteger('concurso_atual')->nullable()->after('cota_base');
        });

        Schema::table('jogos', function (Blueprint $table) {
            $table->unsignedInteger('concurso')->nullable()->after('bolao_id');
            $table->dropColumn('ultimo_concurso_conferido');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('jogos', function (Blueprint $table) {
            $table->dropColumn('concurso');
            $table->unsignedInteger('ultimo_concurso_conferido')->nullable();
        });

        Schema::table('boloes', function (Blueprint $table) {
            $table->dropColumn('concurso_atual');
        });
    }
};
