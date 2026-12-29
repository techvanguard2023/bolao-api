<?php

namespace Database\Factories;

use App\Enums\Modalidade;
use App\Models\ResultadoLoteria;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ResultadoLoteria>
 */
class ResultadoLoteriaFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'modalidade' => Modalidade::MegaSena,
            'concurso' => fake()->unique()->numberBetween(1, 9999),
            'data_apuracao' => '2026-12-15',
            'dezenas' => ['28', '30', '33', '43', '51', '57'],
            'acumulado' => false,
        ];
    }
}
