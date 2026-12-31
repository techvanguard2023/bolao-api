<?php

namespace App\Http\Resources;

use App\Models\Bolao;
use App\Models\ResultadoLoteria;
use App\Services\DivisaoDeCotas;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Bolao
 */
class BolaoResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $saldo = round($this->saldo_anterior + $this->cotas_sum_valor - $this->jogos_sum_valor_pago, 2);

        return [
            'id' => $this->id,
            'nome' => $this->nome,
            'modalidade' => $this->modalidade,
            'ativo' => $this->ativo,
            'cota_base' => (float) $this->cota_base,
            'concurso_atual' => $this->concurso_atual,
            'resultado_atual' => $this->whenLoaded('resultadoAtual', fn (ResultadoLoteria $resultado) => new ResultadoLoteriaResource($resultado)),
            // Só na página do bolão: na lista custaria consultas para cada um.
            'regra_da_cota' => $this->when($this->relationLoaded('resultadoAtual'), fn (): ?array => app(DivisaoDeCotas::class)->resumo($this->resource, $saldo)),
            'total_arrecadado' => (float) $this->cotas_sum_valor,
            'saldo_anterior' => (float) $this->saldo_anterior,
            'total_gasto' => (float) $this->jogos_sum_valor_pago,
            'saldo' => $saldo,
            'participantes_count' => $this->participantes_count,
            'pagantes_count' => $this->pagantes_count,
            'whatsapp_group_id' => $this->whatsapp_group_id,
            'whatsapp_group_name' => $this->whatsapp_group_name,
            'created_at' => $this->created_at,
        ];
    }
}
