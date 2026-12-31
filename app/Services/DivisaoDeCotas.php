<?php

namespace App\Services;

use App\Exceptions\DivisaoDeCotasException;
use App\Models\Bolao;
use App\Models\Jogo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Number;

/**
 * O valor de cada jogo dividido pelas cotas não pode dar menos que uma aposta simples da loteria.
 *
 * Não se aplica às loterias em que todo jogo é uma aposta simples: nelas nenhum jogo poderia ser dividido.
 */
class DivisaoDeCotas
{
    /**
     * O que a regra permite no concurso atual, ou null quando ela não se aplica ou ainda não há cotas.
     *
     * A sugestão é o jogo com mais números que o dinheiro livre paga. O dinheiro livre é o saldo menos os
     * jogos permitidos que ainda serão feitos.
     *
     * @return ?array{
     *     cotas: int,
     *     valor_minimo_cota: float,
     *     valor_minimo_jogo: float,
     *     menor_jogo: ?array{quantidade_numeros: int, valor: float},
     *     dinheiro_livre: float,
     *     sugestao: ?array{quantidade_numeros: int, valor: float}
     * }
     */
    public function resumo(Bolao $bolao, float $saldo): ?array
    {
        $cotas = $this->contarCotas($bolao);

        if ($cotas === 0 || ! $this->seAplica($bolao)) {
            return null;
        }

        $reservado = $bolao->jogosDoConcursoAtual()->where('ativo', true)->whereNull('valor_pago')->get()
            ->filter(fn (Jogo $jogo): bool => $this->comporta($bolao, $jogo->valor(), $cotas))
            ->sum(fn (Jogo $jogo): float => $jogo->valor());
        $livre = max(0.0, round($saldo - $reservado, 2));
        $permitidas = collect($bolao->modalidade->apostas())
            ->filter(fn (array $aposta): bool => $this->comporta($bolao, $aposta['valor'], $cotas));

        return [
            'cotas' => $cotas,
            'valor_minimo_cota' => $bolao->modalidade->valorMinimoDaCota(),
            'valor_minimo_jogo' => $bolao->modalidade->valorMinimoDaCota() * $cotas,
            'menor_jogo' => $permitidas->first(),
            'dinheiro_livre' => $livre,
            'sugestao' => $permitidas->last(fn (array $aposta): bool => $aposta['valor'] <= $livre),
        ];
    }

    /**
     * Executa uma mudança nos participantes e a desfaz se ela criar cotas que não cabem em algum jogo.
     * Jogos que já estavam abaixo do mínimo não impedem a mudança.
     *
     * @template T
     *
     * @param  callable(): T  $mudanca
     * @return T
     *
     * @throws DivisaoDeCotasException
     */
    public function aoMudarCotas(Bolao $bolao, callable $mudanca): mixed
    {
        return DB::transaction(function () use ($bolao, $mudanca): mixed {
            Bolao::lockForUpdate()->findOrFail($bolao->id);
            $antes = $this->contarCotas($bolao);
            $retorno = $mudanca();
            $depois = $this->contarCotas($bolao);

            if ($depois <= $antes || ! $this->seAplica($bolao)) {
                return $retorno;
            }

            $valor = $bolao->jogosDoConcursoAtual()
                ->where(fn (Builder $query) => $query->where('ativo', true)->orWhereNotNull('valor_pago'))
                ->get()
                ->map(fn (Jogo $jogo): ?float => $jogo->valor())
                ->filter(fn (?float $valor): bool => $this->comporta($bolao, $valor, $antes) && ! $this->comporta($bolao, $valor, $depois))
                ->min();

            if ($valor !== null) {
                $minimo = $bolao->modalidade->valorMinimoDaCota();
                $maximo = (int) floor($valor / $minimo);

                throw new DivisaoDeCotasException("O jogo de {$this->moeda($valor)} comporta no máximo {$maximo} ".($maximo === 1 ? 'cota' : 'cotas').", para cada uma valer pelo menos {$this->moeda($minimo)} (uma aposta simples). Com essa mudança seriam {$depois}. Troque por um jogo com mais números antes de incluir mais cotas.");
            }

            return $retorno;
        });
    }

    /**
     * @throws DivisaoDeCotasException
     */
    public function impedirJogoAbaixoDoMinimo(Bolao $bolao, int $quantidadeNumeros): void
    {
        $cotas = $this->contarCotas($bolao);
        $valor = $bolao->modalidade->valorAposta($quantidadeNumeros);

        if ($cotas === 0 || ! $this->seAplica($bolao) || $this->comporta($bolao, $valor, $cotas)) {
            return;
        }

        $menor = collect($bolao->modalidade->apostas())
            ->first(fn (array $aposta): bool => $this->comporta($bolao, $aposta['valor'], $cotas));
        $saida = $menor === null ? 'Diminua as cotas.' : "Faça um jogo de pelo menos {$menor['quantidade_numeros']} números.";

        throw new DivisaoDeCotasException("Um jogo de {$quantidadeNumeros} números custa {$this->moeda($valor)}. Dividido por {$cotas} cotas dá {$this->moeda($valor / $cotas)} para cada uma, e o mínimo é {$this->moeda($bolao->modalidade->valorMinimoDaCota())} (uma aposta simples). {$saida}");
    }

    /**
     * @param  Collection<int, Jogo>  $jogos
     * @return Collection<int, Jogo>
     */
    public function jogosPermitidos(Bolao $bolao, Collection $jogos): Collection
    {
        if (! $this->seAplica($bolao)) {
            return $jogos;
        }

        $cotas = $this->contarCotas($bolao);

        return $jogos->filter(fn (Jogo $jogo): bool => $this->comporta($bolao, $jogo->valor(), $cotas));
    }

    private function seAplica(Bolao $bolao): bool
    {
        return count($bolao->modalidade->apostas()) > 1;
    }

    /**
     * Um jogo sem preço conhecido não tem como ser conferido, então é aceito.
     */
    private function comporta(Bolao $bolao, ?float $valor, int $cotas): bool
    {
        return $valor === null || $valor >= $bolao->modalidade->valorMinimoDaCota() * $cotas;
    }

    /**
     * Conta quem está ativo e também quem foi desativado depois de pagar o concurso atual.
     */
    private function contarCotas(Bolao $bolao): int
    {
        return (int) $bolao->participantes()
            ->where(fn (Builder $query) => $query->where('ativo', true)
                ->orWhereHas('cotas', fn (Builder $cotas) => $cotas->where('concurso', $bolao->concurso_atual)))
            ->sum('quantidade_cotas');
    }

    private function moeda(float $valor): string
    {
        return str_replace("\u{00A0}", ' ', Number::currency($valor, 'BRL', 'pt_BR'));
    }
}
