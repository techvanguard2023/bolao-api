<?php

namespace App\Http\Resources;

use App\Models\ResultadoLoteria;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ResultadoLoteria
 */
class ResultadoLoteriaResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'modalidade' => $this->modalidade,
            'concurso' => $this->concurso,
            'manual' => ! $this->resource->exists,
            'data_apuracao' => $this->meioDiaEmBrasilia($this->data_apuracao),
            'dezenas' => $this->dezenas,
            'dezenas_segundo_sorteio' => $this->dezenas_segundo_sorteio,
            'trevos' => $this->trevos,
            'acumulado' => $this->acumulado,
            'valor_acumulado_proximo' => $this->valor_acumulado_proximo === null ? null : (float) $this->valor_acumulado_proximo,
            'data_proximo_concurso' => $this->meioDiaEmBrasilia($this->data_proximo_concurso),
            'numero_concurso_proximo' => $this->numero_concurso_proximo,
        ];
    }

    /**
     * Datas sem hora viram o dia anterior no navegador (UTC-3), por isso são enviadas ao meio-dia de Brasília.
     */
    private function meioDiaEmBrasilia(?CarbonInterface $data): ?string
    {
        return $data === null ? null : $data->format('Y-m-d').'T12:00:00-03:00';
    }
}
