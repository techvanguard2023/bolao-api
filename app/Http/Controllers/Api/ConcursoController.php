<?php

namespace App\Http\Controllers\Api;

use App\Enums\Modalidade;
use App\Http\Controllers\Controller;
use App\Http\Requests\DefinirConcursoRequest;
use App\Http\Requests\EncerrarConcursoRequest;
use App\Http\Requests\InformarResultadoRequest;
use App\Http\Resources\ConcursoEncerradoResource;
use App\Models\Bolao;
use App\Models\Jogo;
use App\Models\Participante;
use App\Models\ResultadoLoteria;
use App\Services\DivisaoDeCotas;
use App\Services\LoteriaCaixa;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class ConcursoController extends Controller
{
    public function index(Bolao $bolao): AnonymousResourceCollection
    {
        $bolao->load('jogos');
        $encerrados = $bolao->concursosEncerrados()->latest('id')->get();
        $encerrados->each->setRelation('bolao', $bolao);
        $bolao->carregarResultados($encerrados->pluck('concurso')->all());

        return ConcursoEncerradoResource::collection($encerrados);
    }

    /**
     * @return array{concurso_atual: int}
     */
    public function definir(DefinirConcursoRequest $request, Bolao $bolao): array
    {
        $bolao->definirConcurso($request->integer('concurso'));

        return ['concurso_atual' => $bolao->concurso_atual];
    }

    /**
     * Busca na Caixa os resultados que ainda faltam para o concurso atual e os já encerrados.
     *
     * @return array{concurso_atual: ?int, sorteado: bool}
     */
    public function conferir(Bolao $bolao, LoteriaCaixa $loteriaCaixa): array
    {
        if ($bolao->concurso_atual === null) {
            $bolao->definirConcurso($loteriaCaixa->proximoConcurso($bolao->modalidade));
        }

        if ($bolao->concurso_atual === null) {
            return ['concurso_atual' => null, 'sorteado' => false];
        }

        $sorteado = $loteriaCaixa->resultadoDoConcurso($bolao->modalidade, $bolao->concurso_atual) !== null;

        $encerrados = $bolao->concursosEncerrados()->latest('id')->limit(5)->pluck('concurso');
        $guardados = ResultadoLoteria::where('modalidade', $bolao->modalidade)->whereIn('concurso', $encerrados)->pluck('concurso');

        foreach ($encerrados->diff($guardados) as $concurso) {
            $loteriaCaixa->resultadoDoConcurso($bolao->modalidade, $concurso);
        }

        return ['concurso_atual' => $bolao->concurso_atual, 'sorteado' => $sorteado];
    }

    /**
     * Guarda o resultado digitado pelo organizador, que vale para este bolão até a Caixa publicar o oficial.
     */
    public function informarResultado(InformarResultadoRequest $request, Bolao $bolao): Response
    {
        $concurso = $bolao->concurso_atual;
        abort_if($concurso === null || $concurso !== $request->integer('concurso'), 409, 'O concurso deste bolão mudou. Recarregue a página e tente de novo.');
        abort_if(ResultadoLoteria::where('modalidade', $bolao->modalidade)->where('concurso', $concurso)->exists(), 409, 'O resultado oficial deste concurso já saiu. Recarregue a página para ver.');

        $segundoSorteio = $request->validated('dezenas_segundo_sorteio');
        $bolao->resultadosManuais()->updateOrCreate(['concurso' => $concurso], [
            'dezenas' => $this->separarDezenas($bolao, $request->validated('dezenas')),
            'dezenas_segundo_sorteio' => $segundoSorteio === null ? null : $this->separarDezenas($bolao, $segundoSorteio),
        ]);

        return response()->noContent();
    }

    public function apagarResultado(Bolao $bolao): Response
    {
        $bolao->resultadosManuais()->where('concurso', $bolao->concurso_atual)->delete();

        return response()->noContent();
    }

    /**
     * @return list<string>
     */
    private function separarDezenas(Bolao $bolao, string $numeros): array
    {
        return Modalidade::separarNumeros($bolao->modalidade->formatarNumeros($numeros));
    }

    /**
     * Guarda o concurso atual no histórico e abre o próximo só com a sobra de dinheiro como saldo.
     * O valor da cota pode mudar para o próximo; o histórico guarda o que valia.
     * Só são copiados os jogos que respeitam o valor mínimo por cota.
     *
     * @return array{concurso_atual: int}
     */
    public function encerrar(EncerrarConcursoRequest $request, Bolao $bolao, DivisaoDeCotas $divisao): array
    {
        return DB::transaction(function () use ($request, $bolao, $divisao): array {
            $bolao = Bolao::lockForUpdate()->findOrFail($bolao->id);

            abort_if($bolao->concurso_atual !== $request->integer('concurso'), 409, 'O concurso deste bolão mudou. Recarregue a página e tente de novo.');
            abort_if($bolao->pagamentosPendentes()->exists(), 409, 'Há avisos de pagamento do WhatsApp esperando. Confirme ou recuse todos antes de encerrar o concurso.');

            $totalArrecadado = (float) $bolao->cotasDoConcursoAtual()->sum('valor');
            $totalGasto = (float) $bolao->jogosDoConcursoAtual()->sum('valor_pago');

            $bolao->concursosEncerrados()->create([
                'concurso' => $bolao->concurso_atual,
                'cota_base' => $bolao->cota_base,
                'total_arrecadado' => $totalArrecadado,
                'saldo_anterior' => $bolao->saldo_anterior,
                'total_gasto' => $totalGasto,
                'participantes' => $this->retratarParticipantes($bolao, $totalArrecadado),
            ]);

            $jogos = $bolao->jogosDoConcursoAtual()->where('ativo', true)->orderBy('id')->get();
            $bolao->update([
                'cota_base' => $request->validated('cota_base', $bolao->cota_base),
                'concurso_atual' => $request->integer('proximo_concurso'),
                'saldo_anterior' => round($bolao->saldo_anterior + $totalArrecadado - $totalGasto, 2),
            ]);

            if ($request->boolean('copiar_jogos')) {
                $bolao->jogos()->createMany($divisao->jogosPermitidos($bolao, $jogos)->map(fn (Jogo $jogo): array => [
                    'numeros' => $jogo->numeros,
                    'concurso' => $bolao->concurso_atual,
                ]));
            }

            return ['concurso_atual' => $bolao->concurso_atual];
        });
    }

    /**
     * @return list<array{nome: string, quantidade_cotas: int, valor_devido: float, total_pago: float}>
     */
    private function retratarParticipantes(Bolao $bolao, float $totalArrecadado): array
    {
        $retrato = $bolao->participantes()
            ->withSum(['cotas' => fn ($query) => $query->where('concurso', $bolao->concurso_atual)], 'valor')
            ->orderBy('id')
            ->get()
            ->filter(fn (Participante $participante): bool => $participante->ativo || $participante->cotas_sum_valor > 0)
            ->map(fn (Participante $participante): array => [
                'nome' => $participante->nome,
                'quantidade_cotas' => $participante->quantidade_cotas,
                'valor_devido' => $participante->valorDevido($bolao),
                'total_pago' => (float) $participante->cotas_sum_valor,
            ])
            ->values();

        $semParticipante = round($totalArrecadado - $retrato->sum('total_pago'), 2);

        if ($semParticipante > 0) {
            $retrato->push(['nome' => 'Participantes removidos', 'quantidade_cotas' => 0, 'valor_devido' => 0.0, 'total_pago' => $semParticipante]);
        }

        return $retrato->all();
    }
}
