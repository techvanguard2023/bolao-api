<?php

namespace Database\Factories;

use App\Models\Bolao;
use App\Models\Cota;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Cota>
 */
class CotaFactory extends Factory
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
            'participante_id' => null,
            'valor' => 25,
            'data_pagamento' => now(),
        ];
    }
}
