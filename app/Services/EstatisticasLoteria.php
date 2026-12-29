<?php

namespace App\Services;

use App\Enums\Modalidade;
use App\Models\ResultadoLoteria;
use Illuminate\Database\Eloquent\Builder;

class EstatisticasLoteria
{
    /**
     * Antes do Real os prêmios estão em outra moeda e não podem ser comparados.
     */
    private const string INICIO_DO_REAL = '1994-07-01';

    /**
     * @param  ?int  $ultimos  Quantos concursos recentes considerar; null para todos os guardados.
     * @return ?array<string, mixed> Null quando não há resultados ou a modalidade não usa dezenas simples.
     */
    public function calcular(Modalidade $modalidade, ?int $ultimos = null): ?array
    {
        $volante = $modalidade->volante();
        $todos = ResultadoLoteria::where('modalidade', $modalidade)->latest('concurso')->toBase()
            ->get(['concurso', 'data_apuracao', 'dezenas', 'dezenas_segundo_sorteio']);

        if ($volante === null || $todos->isEmpty()) {
            return null;
        }

        $vezes = array_fill_keys(range($volante['menor'], $volante['maior']), 0);
        $atraso = array_fill_keys(array_keys($vezes), null);
        $analisados = $ultimos === null ? $todos->count() : min($ultimos, $todos->count());

        foreach ($todos as $posicao => $resultado) {
            foreach ([...json_decode($resultado->dezenas), ...json_decode($resultado->dezenas_segundo_sorteio ?? '[]')] as $dezena) {
                $numero = (int) $dezena;
                $atraso[$numero] ??= $posicao;

                if ($posicao < $analisados) {
                    $vezes[$numero]++;
                }
            }
        }

        $primeiro = $todos[$analisados - 1];

        return [
            'modalidade' => $modalidade,
            'concursos' => $analisados,
            'concursos_faltando' => $todos[0]->concurso - $primeiro->concurso + 1 - $analisados,
            'primeiro_concurso' => $primeiro->concurso,
            'ultimo_concurso' => $todos[0]->concurso,
            'desde' => $primeiro->data_apuracao,
            'media' => round(array_sum($vezes) / count($vezes), 1),
            'numeros' => array_map(fn (int $numero): array => [
                'numero' => sprintf('%02d', $numero),
                'vezes' => $vezes[$numero],
                'atraso' => $atraso[$numero] ?? $todos->count(),
            ], array_keys($vezes)),
            ...$this->premiacao($modalidade, $primeiro->concurso),
        ];
    }

    /**
     * @return array{percentual_com_ganhador: ?float, maior_premio: ?array<string, mixed>, maiores_premiacoes: list<array<string, mixed>>}
     */
    private function premiacao(Modalidade $modalidade, int $primeiroConcurso): array
    {
        $resultados = ResultadoLoteria::where('modalidade', $modalidade)->where('concurso', '>=', $primeiroConcurso)->whereNotNull('total_premios');
        $emReal = fn (): Builder => (clone $resultados)->where('data_apuracao', '>=', self::INICIO_DO_REAL);
        $total = $resultados->count();
        $maiorPremio = $emReal()->where('ganhadores_principal', '>', 0)->orderByDesc('premio_principal')->first();

        return [
            'percentual_com_ganhador' => $total === 0 ? null : round((clone $resultados)->where('ganhadores_principal', '>', 0)->count() / $total * 100, 1),
            'maior_premio' => $maiorPremio === null ? null : $this->resumir($maiorPremio),
            'maiores_premiacoes' => array_values($emReal()->orderByDesc('total_premios')->limit(10)->get()->map($this->resumir(...))->all()),
        ];
    }

    /**
     * @return array{concurso: int, data: ?string, total_premios: float, ganhadores: int, premio_por_aposta: float}
     */
    private function resumir(ResultadoLoteria $resultado): array
    {
        return [
            'concurso' => $resultado->concurso,
            'data' => $resultado->data_apuracao?->format('Y-m-d'),
            'total_premios' => (float) $resultado->total_premios,
            'ganhadores' => (int) $resultado->ganhadores_principal,
            'premio_por_aposta' => (float) $resultado->premio_principal,
        ];
    }
}
