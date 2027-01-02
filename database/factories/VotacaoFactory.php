<?php

namespace Database\Factories;

use App\Models\Bolao;
use App\Models\Votacao;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Votacao>
 */
class VotacaoFactory extends Factory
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
            'quantidade_numeros' => 6,
            'encerra_em' => now()->addDay(),
        ];
    }
}
