<?php

namespace App\Http\Resources;

use App\Models\Votacao;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Visão do organizador: a contagem e quem falta votar, mas não o que cada um escolheu.
 *
 * @mixin Votacao
 */
class VotacaoResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $ativos = $this->bolao->participantes()->where('ativo', true)->count();
        $faltam = $this->faltamVotar()->values();

        return [
            'concurso' => $this->concurso,
            'quantidade_numeros' => $this->quantidade_numeros,
            'encerra_em' => $this->encerra_em,
            'aberta' => $this->aberta(),
            'votos' => $ativos - $faltam->count(),
            'participantes' => $ativos,
            'faltam' => $faltam,
            'numeros' => $this->contagem(),
            'avisar_grupo' => $this->avisar_grupo,
            'abertura_avisada_em' => $this->abertura_avisada_em,
            'lembrete_em' => $this->lembrete_em,
            'erro_do_aviso' => $this->erro_do_aviso,
        ];
    }
}
