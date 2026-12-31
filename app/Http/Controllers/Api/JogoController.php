<?php

namespace App\Http\Controllers\Api;

use App\Enums\Modalidade;
use App\Http\Controllers\Controller;
use App\Http\Requests\GerarJogosRequest;
use App\Http\Requests\StoreJogoRequest;
use App\Http\Requests\UpdateJogoRequest;
use App\Http\Resources\JogoResource;
use App\Models\Bolao;
use App\Models\Jogo;
use App\Services\DivisaoDeCotas;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class JogoController extends Controller
{
    public function index(Bolao $bolao): AnonymousResourceCollection
    {
        return JogoResource::collection($bolao->jogosDoConcursoAtual()->orderBy('id')->get());
    }

    public function store(StoreJogoRequest $request, Bolao $bolao, DivisaoDeCotas $divisao): JogoResource
    {
        $divisao->impedirJogoAbaixoDoMinimo($bolao, count(Modalidade::separarNumeros($request->validated('numeros'))));

        $jogo = $bolao->jogos()->create([
            'concurso' => $bolao->concurso_atual,
            'numeros' => $bolao->modalidade->formatarNumeros($request->validated('numeros')),
        ]);

        return new JogoResource($jogo);
    }

    public function gerar(GerarJogosRequest $request, Bolao $bolao, DivisaoDeCotas $divisao): JsonResponse
    {
        $divisao->impedirJogoAbaixoDoMinimo($bolao, $request->integer('quantidade_numeros'));

        $existentes = $bolao->jogosDoConcursoAtual()->pluck('numeros')->flip()->all();
        $novos = [];

        while (count($novos) < $request->integer('quantidade_jogos')) {
            $numeros = $bolao->modalidade->sortearNumeros($request->integer('quantidade_numeros'));

            if (! isset($existentes[$numeros])) {
                $existentes[$numeros] = true;
                $novos[] = ['numeros' => $numeros, 'concurso' => $bolao->concurso_atual];
            }
        }

        $jogos = DB::transaction(fn (): Collection => $bolao->jogos()->createMany($novos));

        return JogoResource::collection($jogos)->response()->setStatusCode(201);
    }

    public function update(UpdateJogoRequest $request, Jogo $jogo, DivisaoDeCotas $divisao): JogoResource
    {
        $this->impedirMudancaNoHistorico($jogo);
        $dados = $request->validated();

        if (isset($dados['numeros'])) {
            $dados['numeros'] = $jogo->bolao->modalidade->formatarNumeros($dados['numeros']);
        }

        $marcandoComoFeito = isset($dados['valor_pago']) && ! $jogo->feito();
        $jogo->fill($dados);

        if ($marcandoComoFeito || $jogo->isDirty('numeros') || ($jogo->isDirty('ativo') && $jogo->ativo)) {
            $divisao->impedirJogoAbaixoDoMinimo($jogo->bolao, $jogo->quantidadeNumeros());
        }

        $jogo->save();

        return new JogoResource($jogo);
    }

    /**
     * Marca como feitos, pelo preço da Caixa, os jogos ativos que ainda não foram marcados.
     * Os que ficam abaixo do valor mínimo por cota continuam por fazer.
     */
    public function marcarFeitos(Bolao $bolao, DivisaoDeCotas $divisao): AnonymousResourceCollection
    {
        DB::transaction(fn () => $divisao->jogosPermitidos($bolao, $bolao->jogosDoConcursoAtual()->where('ativo', true)->whereNull('valor_pago')->lockForUpdate()->get())
            ->reject(fn (Jogo $jogo): bool => $jogo->valor() === null)
            ->each(fn (Jogo $jogo): bool => $jogo->update(['valor_pago' => $jogo->valor()])));

        return $this->index($bolao);
    }

    public function destroy(Jogo $jogo): Response
    {
        $this->impedirMudancaNoHistorico($jogo);
        abort_if($jogo->feito(), 409, 'Este jogo já foi feito. Desfaça a marcação antes de remover.');
        $jogo->delete();

        return response()->noContent();
    }

    private function impedirMudancaNoHistorico(Jogo $jogo): void
    {
        abort_if($jogo->concurso !== $jogo->bolao->concurso_atual, 409, 'Este jogo é de um concurso já encerrado.');
    }
}
