<?php

namespace App\Http\Resources;

use App\Models\ConcursoEncerrado;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ConcursoEncerrado
 */
class ConcursoEncerradoResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $resultado = $this->bolao->resultadoDoConcurso($this->concurso);

        return [
            'concurso' => $this->concurso,
            'cota_base' => (float) $this->cota_base,
            'total_arrecadado' => (float) $this->total_arrecadado,
            'participantes' => $this->participantes,
            'encerrado_em' => $this->created_at,
            'resultado' => $resultado === null ? null : new ResultadoLoteriaResource($resultado),
            'jogos' => JogoResource::collection($this->bolao->jogos->where('concurso', $this->concurso)->values()),
        ];
    }
}
