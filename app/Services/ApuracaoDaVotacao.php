<?php

namespace App\Services;

use App\Enums\Modalidade;
use Illuminate\Support\Collection;
use Random\Randomizer;

class ApuracaoDaVotacao
{
    /**
     * Junta os mais votados até completar o jogo. Quando um empate não cabe inteiro, sorteia entre os
     * empatados; se faltarem números com voto, sorteia entre os que ninguém escolheu.
     *
     * @param  Collection<int, array{numero: string, votos: int}>  $contagem
     * @return array{numeros: string, sorteados: list<string>} Em "sorteados", os números que entraram por sorteio.
     */
    public function montarJogo(Modalidade $modalidade, Collection $contagem, int $quantidadeNumeros): array
    {
        $votos = $contagem->pluck('votos', 'numero')->all();
        $volante = $modalidade->volante();
        $grupos = [];

        foreach (range($volante['menor'], $volante['maior']) as $numero) {
            $numero = sprintf('%02d', $numero);
            $grupos[$votos[$numero] ?? 0][] = $numero;
        }

        krsort($grupos);
        $escolhidos = [];
        $sorteados = [];

        foreach ($grupos as $empatados) {
            $vagas = $quantidadeNumeros - count($escolhidos);

            if (count($empatados) > $vagas) {
                $sorteados = $vagas === 0 ? [] : array_map(fn (int $indice): string => $empatados[$indice], (new Randomizer)->pickArrayKeys($empatados, $vagas));
                array_push($escolhidos, ...$sorteados);

                break;
            }

            array_push($escolhidos, ...$empatados);
        }

        return ['numeros' => $modalidade->formatarNumeros(implode(',', $escolhidos)), 'sorteados' => $sorteados];
    }
}
