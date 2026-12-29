<?php

namespace Database\Factories;

use App\Models\Bolao;
use App\Models\ConcursoEncerrado;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ConcursoEncerrado>
 */
class ConcursoEncerradoFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'bolao_id' => Bolao::factory(),
            'concurso' => 2999,
            'cota_base' => 25,
            'total_arrecadado' => 0,
            'participantes' => [],
        ];
    }
}
