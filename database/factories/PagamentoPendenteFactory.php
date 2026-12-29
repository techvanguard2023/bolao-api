<?php

namespace Database\Factories;

use App\Models\PagamentoPendente;
use App\Models\Participante;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PagamentoPendente>
 */
class PagamentoPendenteFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'participante_id' => Participante::factory(),
            'bolao_id' => fn (array $attributes): int => Participante::findOrFail($attributes['participante_id'])->bolao_id,
            'valor' => 25,
            'mensagem_id' => fake()->unique()->uuid(),
        ];
    }
}
