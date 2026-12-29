<?php

namespace Database\Factories;

use App\Enums\Modalidade;
use App\Models\Bolao;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Bolao>
 */
class BolaoFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'nome' => 'Bolão '.fake()->word(),
            'modalidade' => Modalidade::MegaSena,
            'cota_base' => 25,
            'concurso_atual' => 3000,
        ];
    }
}
