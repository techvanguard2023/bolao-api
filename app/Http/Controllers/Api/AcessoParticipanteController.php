<?php

namespace App\Http\Controllers\Api;

use App\Enums\Modalidade;
use App\Http\Controllers\Controller;
use App\Http\Requests\VotarRequest;
use App\Http\Resources\AcessoParticipanteResource;
use App\Models\Participante;
use App\Models\ResultadoLoteria;
use App\Services\LoteriaCaixa;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;

/**
 * O que o participante vê pelo link pessoal. Não há login: o token do link é a identificação.
 */
class AcessoParticipanteController extends Controller
{
    public function show(Participante $acesso): AcessoParticipanteResource
    {
        return new AcessoParticipanteResource($acesso->load('bolao'));
    }

    /**
     * Busca o resultado oficial. Logo após o sorteio todos abrem o link juntos, por isso a Caixa é
     * consultada no máximo uma vez por minuto para cada concurso.
     *
     * @return array{sorteado: bool}
     */
    public function conferir(Participante $acesso, LoteriaCaixa $loteriaCaixa): array
    {
        $bolao = $acesso->bolao;
        $concurso = $bolao->concurso_atual;

        if ($concurso === null) {
            return ['sorteado' => false];
        }

        if (Cache::add("conferencia-pelo-link:{$bolao->modalidade->value}:{$concurso}", true, 60)) {
            return ['sorteado' => $loteriaCaixa->resultadoDoConcurso($bolao->modalidade, $concurso) !== null];
        }

        return ['sorteado' => ResultadoLoteria::where('modalidade', $bolao->modalidade)->where('concurso', $concurso)->exists()];
    }

    /**
     * Guarda os números da pessoa, que pode mudar de ideia até o prazo.
     */
    public function votar(VotarRequest $request, Participante $acesso): Response
    {
        $votacao = $request->votacao();
        abort_unless($votacao->aberta(), 409, 'A votação já foi encerrada.');

        $votacao->votos()->updateOrCreate(['participante_id' => $acesso->id], [
            'numeros' => Modalidade::separarNumeros($acesso->bolao->modalidade->formatarNumeros($request->validated('numeros'))),
        ]);

        return response()->noContent();
    }
}
