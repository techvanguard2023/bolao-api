<?php

namespace Database\Factories;

use App\Models\Bolao;
use App\Models\Jogo;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Jogo>
 */
class JogoFactory extends Factory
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
            'concurso' => fn (array $attributes): ?int => Bolao::findOrFail($attributes['bolao_id'])->concurso_atual,
            'numeros' => '02, 11, 23, 34, 45, 59',
        ];
    }
}
