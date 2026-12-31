<?php

namespace App\Services;

use App\Enums\Modalidade;
use App\Exceptions\LoteriaIndisponivelException;
use App\Models\ResultadoLoteria;
use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Throwable;

class LoteriaCaixa
{
    /**
     * A Caixa responde 429 quando recebe muitas consultas seguidas.
     */
    private const int PAUSA_ENTRE_CONSULTAS_MS = 500;

    /**
     * Acima disso compensa baixar o histórico inteiro da reserva em um só pedido.
     */
    private const int MAXIMO_DE_CONSULTAS_AVULSAS = 10;

    private const int FALHAS_SEGUIDAS_PARA_DESISTIR = 5;

    /**
     * Busca o último resultado na Caixa e guarda no banco.
     *
     * @throws LoteriaIndisponivelException
     */
    public function atualizar(Modalidade $modalidade, ?int $concurso = null): ResultadoLoteria
    {
        return $this->guardar($modalidade, $this->buscarResultado($modalidade, $concurso));
    }

    /**
     * Baixa os concursos que ainda faltam no banco. Quando são muitos, vêm de uma vez da reserva, e só o que
     * ela não tiver é buscado um a um, do mais novo para o mais antigo.
     *
     * @param  ?int  $ultimos  Quantos concursos recentes considerar; null para todo o histórico.
     * @param  ?Closure(int, int): void  $progresso  Recebe quantos já foram e o total.
     * @return array{importados: int, falhas: int}
     *
     * @throws LoteriaIndisponivelException
     */
    public function importarHistorico(Modalidade $modalidade, ?int $ultimos = null, ?Closure $progresso = null): array
    {
        $ultimo = $this->guardar($modalidade, $this->buscarResultado($modalidade, insistir: true))->concurso;
        $guardados = ResultadoLoteria::where('modalidade', $modalidade)->whereNotNull('total_premios')->pluck('concurso')->all();
        $faltam = array_values(array_diff(range($ultimo, $ultimos === null ? 1 : max(1, $ultimo - $ultimos + 1)), $guardados));
        $deUmaVez = count($faltam) > self::MAXIMO_DE_CONSULTAS_AVULSAS ? $this->importarDaReserva($modalidade, $faltam) : [];
        $faltam = array_values(array_diff($faltam, $deUmaVez));
        $importados = 0;
        $falhasSeguidas = 0;

        foreach ($faltam as $indice => $concurso) {
            Sleep::for(self::PAUSA_ENTRE_CONSULTAS_MS)->milliseconds();

            try {
                $this->guardar($modalidade, $this->buscarResultado($modalidade, $concurso, insistir: true));
                $importados++;
                $falhasSeguidas = 0;
            } catch (LoteriaIndisponivelException) {
                $falhasSeguidas++;
            }

            $progresso?->__invoke($indice + 1, count($faltam));

            if ($falhasSeguidas === self::FALHAS_SEGUIDAS_PARA_DESISTIR) {
                break;
            }
        }

        return ['importados' => count($deUmaVez) + $importados, 'falhas' => count($faltam) - $importados];
    }

    /**
     * Guarda, com um só pedido à reserva, os concursos pedidos que ela tiver.
     *
     * @param  list<int>  $concursos
     * @return list<int> Os concursos guardados.
     */
    private function importarDaReserva(Modalidade $modalidade, array $concursos): array
    {
        $reserva = config('services.loterias_caixa.url_reserva');

        if (blank($reserva)) {
            return [];
        }

        try {
            $historico = $this->consultar("{$reserva}/{$modalidade->value}", insistir: true, segundos: 60);
        } catch (LoteriaIndisponivelException) {
            return [];
        }

        $pedidos = array_flip($concursos);
        $guardados = [];

        foreach (array_chunk($historico, 500) as $parte) {
            $linhas = [];

            foreach ($parte as $dados) {
                if (! is_array($dados) || ! isset($pedidos[$dados['concurso'] ?? null])) {
                    continue;
                }

                try {
                    $resultado = $this->interpretar($this->converterDaReserva($modalidade, $dados));
                } catch (LoteriaIndisponivelException) {
                    continue;
                }

                $linhas[$resultado['concurso']] = (new ResultadoLoteria(['modalidade' => $modalidade, ...$resultado]))->getAttributes();
            }

            ResultadoLoteria::upsert(array_values($linhas), ['modalidade', 'concurso']);
            array_push($guardados, ...array_keys($linhas));
        }

        return $guardados;
    }

    /**
     * Resultado de um concurso, ou null quando ele ainda não foi sorteado.
     *
     * @throws LoteriaIndisponivelException
     */
    public function resultadoDoConcurso(Modalidade $modalidade, int $concurso): ?ResultadoLoteria
    {
        $resultados = ResultadoLoteria::where('modalidade', $modalidade);
        $guardado = (clone $resultados)->firstWhere('concurso', $concurso);

        if ($guardado !== null) {
            return $guardado;
        }

        if ($resultados->max('concurso') < $concurso) {
            $ultimo = $this->atualizar($modalidade);

            if ($ultimo->concurso <= $concurso) {
                return $ultimo->concurso === $concurso ? $ultimo : null;
            }
        }

        return $this->atualizar($modalidade, $concurso);
    }

    /**
     * Número do próximo concurso a ser sorteado, ou null quando não dá para saber.
     */
    public function proximoConcurso(Modalidade $modalidade): ?int
    {
        $ultimo = ResultadoLoteria::where('modalidade', $modalidade)->latest('concurso')->first();

        if ($ultimo?->data_proximo_concurso?->isFuture()) {
            return $ultimo->numero_concurso_proximo;
        }

        try {
            $ultimo = $this->atualizar($modalidade);
        } catch (LoteriaIndisponivelException) {
            return null;
        }

        return $ultimo->numero_concurso_proximo ?? $ultimo->concurso + 1;
    }

    /**
     * @param  array<string, mixed>  $dados
     */
    private function guardar(Modalidade $modalidade, array $dados): ResultadoLoteria
    {
        return ResultadoLoteria::updateOrCreate(['modalidade' => $modalidade, 'concurso' => $dados['concurso']], $dados);
    }

    private function requisicao(bool $insistir, int $segundos): PendingRequest
    {
        return Http::withUserAgent('Mozilla/5.0')
            ->acceptJson()
            ->connectTimeout(5)
            ->timeout($segundos)
            ->when($insistir, fn (PendingRequest $requisicao): PendingRequest => $requisicao->retry(
                3,
                fn (int $tentativa, Throwable $erro): int => 1000 * max(
                    20 * $tentativa,
                    $erro instanceof RequestException ? (int) $erro->response->header('Retry-After') : 0,
                ),
                fn (Throwable $erro): bool => $erro instanceof ConnectionException || $erro->response->status() === 429,
                throw: false,
            ));
    }

    /**
     * Pergunta à Caixa e, se ela não responder direito, à API pública de reserva.
     *
     * @return array<string, mixed>
     *
     * @throws LoteriaIndisponivelException
     */
    private function buscarResultado(Modalidade $modalidade, ?int $concurso = null, bool $insistir = false): array
    {
        $caixa = config('services.loterias_caixa.url');
        $reserva = config('services.loterias_caixa.url_reserva');

        try {
            return $this->interpretar($this->consultar(rtrim("{$caixa}/{$modalidade->value}/{$concurso}", '/'), $insistir));
        } catch (LoteriaIndisponivelException $falhaDaCaixa) {
            if (blank($reserva)) {
                throw $falhaDaCaixa;
            }
        }

        try {
            $dados = $this->consultar("{$reserva}/{$modalidade->value}/".($concurso ?? 'latest'), $insistir);

            return $this->interpretar($this->converterDaReserva($modalidade, $dados));
        } catch (LoteriaIndisponivelException $falhaDaReserva) {
            throw new LoteriaIndisponivelException("{$falhaDaCaixa->getMessage()} {$falhaDaReserva->getMessage()}", previous: $falhaDaReserva);
        }
    }

    /**
     * @return array<string, mixed>
     *
     * @throws LoteriaIndisponivelException
     */
    private function consultar(string $url, bool $insistir, int $segundos = 15): array
    {
        try {
            $resposta = $this->requisicao($insistir, $segundos)->get($url);
        } catch (ConnectionException $exception) {
            throw new LoteriaIndisponivelException($exception->getMessage(), previous: $exception);
        }

        $dados = $resposta->json();

        if ($resposta->failed() || ! is_array($dados)) {
            throw new LoteriaIndisponivelException("Resposta inesperada de {$url} (HTTP {$resposta->status()}).");
        }

        return $dados;
    }

    /**
     * Passa a resposta da reserva para os nomes que a Caixa usa.
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    private function converterDaReserva(Modalidade $modalidade, array $dados): array
    {
        $sorteios = $modalidade === Modalidade::DuplaSena
            ? array_chunk($dados['dezenas'] ?? [], 6)
            : [$dados['dezenas'] ?? []];

        return [
            'numero' => $dados['concurso'] ?? null,
            'dataApuracao' => $dados['data'] ?? null,
            'listaDezenas' => $sorteios[0] ?? [],
            'listaDezenasSegundoSorteio' => $sorteios[1] ?? null,
            'trevosSorteados' => $dados['trevos'] ?? null,
            'acumulado' => $dados['acumulou'] ?? false,
            'listaRateioPremio' => array_map(fn (array $faixa): array => [
                'faixa' => $faixa['faixa'],
                'numeroDeGanhadores' => $faixa['ganhadores'],
                'valorPremio' => $faixa['valorPremio'],
            ], $dados['premiacoes'] ?? []),
            'valorEstimadoProximoConcurso' => $dados['valorEstimadoProximoConcurso'] ?? null,
            'dataProximoConcurso' => $dados['dataProximoConcurso'] ?? null,
            'numeroConcursoProximo' => $dados['proximoConcurso'] ?? null,
        ];
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array{concurso: int, data_apuracao: ?Carbon, dezenas: list<string>, dezenas_segundo_sorteio: ?list<string>, trevos: ?list<string>, acumulado: bool, ganhadores_principal: ?int, premio_principal: ?float, total_premios: ?float, valor_acumulado_proximo: ?float, data_proximo_concurso: ?Carbon, numero_concurso_proximo: ?int}
     *
     * @throws LoteriaIndisponivelException
     */
    private function interpretar(array $dados): array
    {
        if (empty($dados['numero']) || empty($dados['listaDezenas'])) {
            throw new LoteriaIndisponivelException('A resposta veio sem o número do concurso ou sem as dezenas.');
        }

        $faixas = collect($dados['listaRateioPremio'] ?? []);
        $principal = $faixas->firstWhere('faixa', 1);

        return [
            'concurso' => (int) $dados['numero'],
            'data_apuracao' => $this->data($dados['dataApuracao'] ?? null),
            'dezenas' => $dados['listaDezenas'],
            'dezenas_segundo_sorteio' => ($dados['listaDezenasSegundoSorteio'] ?? null) ?: null,
            'trevos' => ($dados['trevosSorteados'] ?? null) ?: null,
            'acumulado' => (bool) ($dados['acumulado'] ?? false),
            'ganhadores_principal' => $principal['numeroDeGanhadores'] ?? null,
            'premio_principal' => $principal['valorPremio'] ?? null,
            'total_premios' => $faixas->isEmpty() ? null : round($faixas->sum(fn (array $faixa): float => $faixa['numeroDeGanhadores'] * $faixa['valorPremio']), 2),
            'valor_acumulado_proximo' => ($dados['valorEstimadoProximoConcurso'] ?? null) ?: null,
            'data_proximo_concurso' => $this->data($dados['dataProximoConcurso'] ?? null),
            'numero_concurso_proximo' => ($dados['numeroConcursoProximo'] ?? null) ?: null,
        ];
    }

    private function data(?string $data): ?Carbon
    {
        return blank($data) ? null : Carbon::createFromFormat('!d/m/Y', $data);
    }
}
