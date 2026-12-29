<?php

namespace App\Http\Resources;

use App\Models\Jogo;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Jogo
 */
class JogoResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'bolao_id' => $this->bolao_id,
            'numeros' => $this->numeros,
            'valor' => $this->valor(),
            'ativo' => $this->ativo,
            'concurso' => $this->concurso,
            'conferencia' => $this->conferencia(),
        ];
    }
}
