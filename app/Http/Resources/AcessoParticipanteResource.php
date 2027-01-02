<?php

namespace App\Http\Resources;

use App\Models\Bolao;
use App\Models\ConcursoEncerrado;
use App\Models\Jogo;
use App\Models\Participante;
use App\Models\ResultadoLoteria;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * Visão do participante: nada sobre os outros, nem nomes, telefones ou quem deve.
 *
 * @mixin Participante
 */
class AcessoParticipanteResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $bolao = $this->bolao;
        $historico = $bolao->historico();
        $resultado = $bolao->resultadoDoConcurso($bolao->concurso_atual);
        $ultimo = ResultadoLoteria::where('modalidade', $bolao->modalidade)->latest('concurso')->first();
        $pago = $this->totalPagoNoConcursoAtual($bolao);
        $devido = $this->valorDevido($bolao);

        return [
            'participante' => [
                'nome' => $this->nome,
                'quantidade_cotas' => $this->quantidade_cotas,
                'valor_devido' => $devido,
                'total_pago' => $pago,
                'falta' => max(0.0, round($devido - $pago, 2)),
            ],
            'bolao' => [
                'id' => $bolao->id,
                'nome' => $bolao->nome,
                'modalidade' => $bolao->modalidade,
                'concurso_atual' => $bolao->concurso_atual,
                'cota_base' => (float) $bolao->cota_base,
                'resultado_atual' => $resultado === null ? null : new ResultadoLoteriaResource($resultado),
            ],
            'votacao' => $this->votacao($bolao),
            'ultimo_resultado' => $ultimo === null ? null : new ResultadoLoteriaResource($ultimo),
            'jogos' => $this->jogosDoConcurso($bolao, $bolao->concurso_atual),
            'historico' => $historico->map(function (ConcursoEncerrado $encerrado) use ($bolao): array {
                $resultado = $bolao->resultadoDoConcurso($encerrado->concurso);

                return [
                    'concurso' => $encerrado->concurso,
                    'encerrado_em' => $encerrado->created_at,
                    'resultado' => $resultado === null ? null : new ResultadoLoteriaResource($resultado),
                    'jogos' => $this->jogosDoConcurso($bolao, $encerrado->concurso),
                ];
            }),
        ];
    }

    /**
     * A contagem só aparece depois do prazo, para um voto não influenciar o outro.
     *
     * @return ?array{quantidade_numeros: int, encerra_em: CarbonInterface, aberta: bool, meus_numeros: ?list<string>, numeros: ?Collection<int, array{numero: string, votos: int}>}
     */
    private function votacao(Bolao $bolao): ?array
    {
        $votacao = $bolao->votacaoAtual();

        if ($votacao === null) {
            return null;
        }

        $aberta = $votacao->aberta();

        return [
            'quantidade_numeros' => $votacao->quantidade_numeros,
            'encerra_em' => $votacao->encerra_em,
            'aberta' => $aberta,
            'meus_numeros' => $votacao->votos()->firstWhere('participante_id', $this->id)?->numeros,
            'numeros' => $aberta ? null : $votacao->contagem(),
        ];
    }

    private function jogosDoConcurso(Bolao $bolao, ?int $concurso): AnonymousResourceCollection
    {
        return JogoResource::collection(
            $bolao->jogos->filter(fn (Jogo $jogo): bool => $jogo->concurso === $concurso && $jogo->ativo)->sortBy('id')->values()
        );
    }
}
