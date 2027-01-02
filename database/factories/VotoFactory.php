<?php

namespace Database\Factories;

use App\Models\Participante;
use App\Models\Votacao;
use App\Models\Voto;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Voto>
 */
class VotoFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'votacao_id' => Votacao::factory(),
            'participante_id' => fn (array $attributes): Factory => Participante::factory()->state(['bolao_id' => Votacao::findOrFail($attributes['votacao_id'])->bolao_id]),
            'numeros' => ['01', '02', '03', '04', '05', '06'],
        ];
    }
}
