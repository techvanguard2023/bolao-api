<?php

namespace Database\Factories;

use App\Models\Bolao;
use App\Models\ResultadoManual;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ResultadoManual>
 */
class ResultadoManualFactory extends Factory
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
            'concurso' => 3000,
            'dezenas' => ['28', '30', '33', '43', '51', '57'],
        ];
    }
}
