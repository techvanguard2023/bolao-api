<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\SalvarVotacaoRequest;
use App\Http\Resources\VotacaoResource;
use App\Models\Bolao;
use App\Models\Votacao;
use App\Services\ApuracaoDaVotacao;
use App\Services\AvisosDaVotacao;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;

/**
 * Votação dos números do concurso atual, vista pelo organizador.
 */
class VotacaoController extends Controller
{
    /**
     * @return array{votacao: ?VotacaoResource}
     */
    public function show(Bolao $bolao): array
    {
        $votacao = $bolao->votacaoAtual();

        return ['votacao' => $votacao === null ? null : new VotacaoResource($votacao)];
    }

    public function store(SalvarVotacaoRequest $request, Bolao $bolao, AvisosDaVotacao $avisos): VotacaoResource
    {
        abort_if($bolao->concurso_atual === null, 409, 'Defina o número do concurso antes de abrir a votação.');
        abort_if($bolao->votacaoAtual() !== null, 409, 'Este concurso já tem uma votação. Recarregue a página.');
        $this->impedirDepoisDoSorteio($bolao);

        $votacao = $bolao->votacoes()->create(['avisar_grupo' => false, ...$this->dados($request), 'concurso' => $bolao->concurso_atual]);
        $this->avisarAbertura($votacao, $avisos);

        return new VotacaoResource($votacao);
    }

    /**
     * Muda o prazo, inclusive para reabrir, e libera um novo lembrete. A quantidade de números só muda enquanto ninguém votou.
     */
    public function update(SalvarVotacaoRequest $request, Bolao $bolao, AvisosDaVotacao $avisos): VotacaoResource
    {
        $votacao = $this->votacaoOuFalha($bolao);
        $this->impedirDepoisDoSorteio($bolao);
        abort_if($request->integer('quantidade_numeros') !== $votacao->quantidade_numeros && $votacao->votos()->exists(), 409, 'Já há votos. Para mudar quantos números cada um marca, cancele a votação e abra outra.');
        $estavaAberta = $votacao->aberta();
        $votacao->fill($this->dados($request));

        if ($votacao->isDirty('encerra_em')) {
            $votacao->lembrete_em = null;
        }

        $votacao->save();

        if (! $estavaAberta) {
            $this->avisarAbertura($votacao, $avisos);
        }

        return new VotacaoResource($votacao);
    }

    public function destroy(Bolao $bolao): Response
    {
        $this->votacaoOuFalha($bolao)->delete();

        return response()->noContent();
    }

    public function encerrar(Bolao $bolao): VotacaoResource
    {
        $votacao = $this->votacaoOuFalha($bolao);

        if ($votacao->encerra_em->isFuture()) {
            $votacao->update(['encerra_em' => now()]);
        }

        return new VotacaoResource($votacao);
    }

    /**
     * Avisa o grupo na hora em que o organizador pede: a abertura, ou o lembrete se ela já foi avisada.
     */
    public function avisar(Bolao $bolao, AvisosDaVotacao $avisos): VotacaoResource
    {
        $votacao = $this->votacaoOuFalha($bolao);
        abort_if($bolao->whatsapp_group_id === null, 409, 'Vincule um grupo do WhatsApp a este bolão primeiro.');
        abort_unless($votacao->aberta(), 409, 'A votação já foi encerrada.');

        if ($votacao->abertura_avisada_em === null) {
            $avisos->abertura($votacao);
        } else {
            $avisos->lembrete($votacao);
        }

        return new VotacaoResource($votacao);
    }

    /**
     * Propõe um jogo com os mais votados, sem salvar: o organizador confirma criando o jogo.
     *
     * @return array{numeros: string, sorteados: list<string>}
     */
    public function sugerir(Request $request, Bolao $bolao, ApuracaoDaVotacao $apuracao): array
    {
        $votacao = $this->votacaoOuFalha($bolao);
        $volante = $bolao->modalidade->volante();
        $dados = $request->validate(['quantidade_numeros' => ['required', 'integer', "between:{$volante['minimo']},{$volante['maximo']}"]]);
        abort_if($votacao->aberta(), 409, 'Encerre a votação antes de montar o jogo.');
        $contagem = $votacao->contagem();
        abort_if($contagem->isEmpty(), 409, 'Ninguém votou, então não há como montar o jogo.');

        return $apuracao->montarJogo($bolao->modalidade, $contagem, (int) $dados['quantidade_numeros']);
    }

    private function avisarAbertura(Votacao $votacao, AvisosDaVotacao $avisos): void
    {
        if ($votacao->avisar_grupo && $votacao->bolao->whatsapp_group_id !== null) {
            $avisos->abertura($votacao);
        }
    }

    private function votacaoOuFalha(Bolao $bolao): Votacao
    {
        return $bolao->votacaoAtual() ?? abort(404);
    }

    private function impedirDepoisDoSorteio(Bolao $bolao): void
    {
        abort_if($bolao->resultadoDoConcurso($bolao->concurso_atual) !== null, 409, 'Este concurso já foi sorteado.');
    }

    /**
     * @return array{quantidade_numeros: int, encerra_em: Carbon, avisar_grupo?: bool}
     */
    private function dados(SalvarVotacaoRequest $request): array
    {
        return [
            'quantidade_numeros' => $request->integer('quantidade_numeros'),
            'encerra_em' => Carbon::parse($request->validated('encerra_em'))->utc(),
            ...($request->has('avisar_grupo') ? ['avisar_grupo' => $request->boolean('avisar_grupo')] : []),
        ];
    }
}
