<?php

namespace App\Services;

use App\Exceptions\DivisaoDeCotasException;
use App\Models\Bolao;
use App\Models\Jogo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Number;

/**
 * O total dos jogos dividido pelas cotas não pode dar menos que uma aposta simples da loteria.
 */
class DivisaoDeCotas
{
    /**
     * Situação da divisão no concurso atual, ou null quando ainda não há jogos ou cotas para dividir
     * e quando a modalidade não tem preço de aposta conhecido.
     *
     * @return ?array{total_jogos: float, cotas: int, valor_por_cota: float, valor_minimo: float, maximo_cotas: int, permitida: bool}
     */
    public function resumo(Bolao $bolao): ?array
    {
        $valorMinimo = $bolao->modalidade->valorMinimoDaCota();

        if ($valorMinimo === null) {
            return null;
        }

        $cotas = $this->contarCotas($bolao);
        $total = $this->emCentavos($bolao->jogosDoConcursoAtual()
            ->where(fn (Builder $query) => $query->where('ativo', true)->orWhereNotNull('valor_pago'))
            ->get()
            ->sum(fn (Jogo $jogo): float => $jogo->valor() ?? 0));

        if ($cotas === 0 || $total === 0) {
            return null;
        }

        $maximo = intdiv($total, $this->emCentavos($valorMinimo));

        return [
            'total_jogos' => $total / 100,
            'cotas' => $cotas,
            'valor_por_cota' => intdiv($total, $cotas) / 100,
            'valor_minimo' => $valorMinimo,
            'maximo_cotas' => $maximo,
            'permitida' => $cotas <= $maximo,
        ];
    }

    /**
     * Executa uma mudança nos participantes e a desfaz se ela criar cotas que não cabem nos jogos.
     * Diminuir cotas é sempre aceito, mesmo que a divisão continue abaixo do mínimo.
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
            $resumo = $this->resumo($bolao);

            if ($resumo !== null && ! $resumo['permitida'] && $resumo['cotas'] > $antes) {
                throw new DivisaoDeCotasException("Os jogos somam {$this->moeda($resumo['total_jogos'])} e comportam no máximo {$resumo['maximo_cotas']} cotas, para cada uma valer pelo menos {$this->moeda($resumo['valor_minimo'])} (uma aposta simples). Com essa mudança seriam {$resumo['cotas']}. Aumente os jogos antes de incluir mais cotas.");
            }

            return $retorno;
        });
    }

    /**
     * @throws DivisaoDeCotasException
     */
    public function impedirApostaAbaixoDoMinimo(Bolao $bolao): void
    {
        $resumo = $this->resumo($bolao);

        if ($resumo !== null && ! $resumo['permitida']) {
            throw new DivisaoDeCotasException("Ainda não dá para apostar: {$this->moeda($resumo['total_jogos'])} em jogos para {$resumo['cotas']} cotas dão {$this->moeda($resumo['valor_por_cota'])} por cota, e o mínimo é {$this->moeda($resumo['valor_minimo'])} (uma aposta simples). Aumente os jogos ou fique com até {$resumo['maximo_cotas']} cotas.");
        }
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

    private function emCentavos(float $valor): int
    {
        return (int) round($valor * 100);
    }

    private function moeda(float $valor): string
    {
        return str_replace("\u{00A0}", ' ', Number::currency($valor, 'BRL', 'pt_BR'));
    }
}
