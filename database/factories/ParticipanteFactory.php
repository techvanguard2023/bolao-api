<?php

namespace Database\Factories;

use App\Models\Bolao;
use App\Models\Participante;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Participante>
 */
class ParticipanteFactory extends Factory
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
            'nome' => fake()->name(),
            'telefone' => fake()->unique()->numerify('55119########'),
        ];
    }
}
