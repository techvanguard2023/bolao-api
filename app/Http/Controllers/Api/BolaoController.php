<?php

namespace App\Http\Controllers\Api;

use App\Enums\Modalidade;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreBolaoRequest;
use App\Http\Requests\UpdateBolaoRequest;
use App\Http\Resources\BolaoResource;
use App\Models\Bolao;
use App\Services\LoteriaCaixa;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class BolaoController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $boloes = $request->user()->boloes()->latest('id')->paginate(50);
        $this->carregarResumo($boloes->getCollection());

        return BolaoResource::collection($boloes);
    }

    public function store(StoreBolaoRequest $request, LoteriaCaixa $loteriaCaixa): BolaoResource
    {
        return $this->responder($request->user()->boloes()->create([
            ...$request->safe()->except('criar_grupo_whatsapp'),
            'concurso_atual' => $loteriaCaixa->proximoConcurso($request->enum('modalidade', Modalidade::class)),
        ]));
    }

    public function show(Bolao $bolao): BolaoResource
    {
        return $this->responder($bolao);
    }

    public function update(UpdateBolaoRequest $request, Bolao $bolao, LoteriaCaixa $loteriaCaixa): BolaoResource
    {
        $bolao->update($request->validated());

        if ($bolao->wasChanged('modalidade')) {
            $bolao->votacoes()->delete();
            $bolao->definirConcurso($loteriaCaixa->proximoConcurso($bolao->modalidade));
        }

        return $this->responder($bolao);
    }

    public function destroy(Bolao $bolao): Response
    {
        $bolao->delete();

        return response()->noContent();
    }

    private function responder(Bolao $bolao): BolaoResource
    {
        $this->carregarResumo($bolao->newCollection([$bolao]));
        $bolao->setRelation('resultadoAtual', $bolao->resultadoDoConcurso($bolao->concurso_atual));

        return new BolaoResource($bolao);
    }

    /**
     * Carrega o total arrecadado, o gasto com jogos e quantos participantes já pagaram no concurso atual.
     *
     * @param  Collection<int, Bolao>  $boloes
     */
    private function carregarResumo(Collection $boloes): void
    {
        $doConcursoAtual = fn (Builder $query) => $query->whereColumn('cotas.concurso', '<=>', 'boloes.concurso_atual');
        $jogosDoConcursoAtual = fn (Builder $query) => $query->whereColumn('jogos.concurso', '<=>', 'boloes.concurso_atual');

        $boloes->loadSum(['cotas' => $doConcursoAtual], 'valor')->loadSum(['jogos' => $jogosDoConcursoAtual], 'valor_pago')->loadCount([
            'participantes',
            'participantes as pagantes_count' => fn (Builder $query) => $query->whereHas('cotas', $doConcursoAtual),
        ]);
    }
}
