<?php

namespace Tests\Feature;

use App\Models\ResultadoLoteria;
use App\Models\User;
use Carbon\CarbonInterval;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class EstatisticaTest extends TestCase
{
    use LazilyRefreshDatabase;

    private const string URL = 'https://servicebus2.caixa.gov.br/portaldeloterias/api/';

    protected function setUp(): void
    {
        parent::setUp();

        Sleep::fake();
    }

    public function test_conta_quantas_vezes_e_ha_quanto_tempo_cada_numero_saiu(): void
    {
        ResultadoLoteria::factory()->create(['concurso' => 1, 'data_apuracao' => '1996-03-11', 'dezenas' => ['01', '02', '03', '04', '05', '60']]);
        ResultadoLoteria::factory()->create(['concurso' => 2, 'dezenas' => ['01', '02', '03', '04', '05', '06']]);
        ResultadoLoteria::factory()->create(['concurso' => 3, 'dezenas' => ['01', '12', '13', '14', '15', '16']]);
        ResultadoLoteria::factory()->create(['concurso' => 9, 'modalidade' => 'quina', 'dezenas' => ['01', '02', '03', '04', '05']]);
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/loterias/megasena/estatisticas')
            ->assertOk()
            ->assertJson(['concursos' => 3, 'primeiro_concurso' => 1, 'ultimo_concurso' => 3, 'desde' => '1996-03-11', 'media' => 0.3])
            ->assertJsonCount(60, 'numeros')
            ->assertJsonPath('numeros.0', ['numero' => '01', 'vezes' => 3, 'atraso' => 0])
            ->assertJsonPath('numeros.1', ['numero' => '02', 'vezes' => 2, 'atraso' => 1])
            ->assertJsonPath('numeros.59', ['numero' => '60', 'vezes' => 1, 'atraso' => 2])
            ->assertJsonPath('numeros.49', ['numero' => '50', 'vezes' => 0, 'atraso' => 3]);
    }

    public function test_periodo_limita_a_contagem_mas_nao_o_atraso(): void
    {
        foreach (range(1, 11) as $concurso) {
            ResultadoLoteria::factory()->create(['concurso' => $concurso, 'dezenas' => $concurso === 1 ? ['60'] : ['01']]);
        }
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/loterias/megasena/estatisticas?ultimos=10')
            ->assertJson(['concursos' => 10, 'primeiro_concurso' => 2])
            ->assertJsonPath('numeros.0.vezes', 10)
            ->assertJsonPath('numeros.59', ['numero' => '60', 'vezes' => 0, 'atraso' => 10]);
        $this->getJson('/api/loterias/megasena/estatisticas?ultimos=0')->assertJsonValidationErrors('ultimos');
    }

    public function test_dupla_sena_conta_os_dois_sorteios_e_lotomania_tem_o_zero(): void
    {
        ResultadoLoteria::factory()->create(['modalidade' => 'duplasena', 'dezenas' => ['01'], 'dezenas_segundo_sorteio' => ['01', '02']]);
        ResultadoLoteria::factory()->create(['modalidade' => 'lotomania', 'dezenas' => ['00']]);
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/loterias/duplasena/estatisticas')->assertJsonPath('numeros.0.vezes', 2);
        $this->getJson('/api/loterias/lotomania/estatisticas')->assertJsonCount(100, 'numeros')->assertJsonPath('numeros.0', ['numero' => '00', 'vezes' => 1, 'atraso' => 0]);
    }

    public function test_ordena_os_concursos_que_mais_pagaram_ignorando_moeda_antiga(): void
    {
        ResultadoLoteria::factory()->create(['concurso' => 1, 'data_apuracao' => '1994-03-13', 'ganhadores_principal' => 3, 'premio_principal' => 75731225, 'total_premios' => 756531507]);
        ResultadoLoteria::factory()->create(['concurso' => 2, 'ganhadores_principal' => 0, 'premio_principal' => 0, 'total_premios' => 500]);
        ResultadoLoteria::factory()->create(['concurso' => 3, 'ganhadores_principal' => 1, 'premio_principal' => 900, 'total_premios' => 1000]);
        ResultadoLoteria::factory()->create(['concurso' => 4, 'ganhadores_principal' => 4, 'premio_principal' => 500, 'total_premios' => 2500]);
        ResultadoLoteria::factory()->create(['concurso' => 5]);
        Sanctum::actingAs(User::factory()->create());

        $response = $this->getJson('/api/loterias/megasena/estatisticas')
            ->assertJson(['percentual_com_ganhador' => 75, 'concursos_faltando' => 0, 'maior_premio' => ['concurso' => 3, 'premio_por_aposta' => 900]]);

        $this->assertSame([4, 3, 2], $response->json('maiores_premiacoes.*.concurso'));
    }

    public function test_sem_historico_ou_sem_dezenas_simples_responde_404(): void
    {
        ResultadoLoteria::factory()->create(['modalidade' => 'federal']);
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/loterias/megasena/estatisticas')->assertNotFound();
        $this->getJson('/api/loterias/federal/estatisticas')->assertNotFound();
    }

    public function test_importa_so_os_concursos_que_faltam(): void
    {
        ResultadoLoteria::factory()->create(['concurso' => 3, 'total_premios' => 10]);
        ResultadoLoteria::factory()->create(['concurso' => 2]);
        Http::preventStrayRequests();
        Http::fake([
            self::URL.'megasena' => $this->respostaDaCaixa(4),
            self::URL.'megasena/2' => $this->respostaDaCaixa(2),
            self::URL.'megasena/1' => Http::response(null, 500),
        ]);

        $this->artisan('loterias:importar', ['modalidade' => ['megasena']])
            ->expectsOutput('megasena: 1 importados, 1 falhas')
            ->assertFailed();

        $this->assertDatabaseCount('resultados_loteria', 3);
        $this->assertDatabaseHas('resultados_loteria', ['concurso' => 2, 'ganhadores_principal' => 2, 'premio_principal' => 1000.5, 'total_premios' => 2301]);
        Http::assertNotSent(fn (Request $request): bool => $request->url() === self::URL.'megasena/3');
    }

    public function test_importa_so_os_mais_recentes_quando_pedido(): void
    {
        Http::preventStrayRequests();
        Http::fake([self::URL.'quina' => $this->respostaDaCaixa(100), self::URL.'quina/99' => $this->respostaDaCaixa(99)]);

        $this->artisan('loterias:importar', ['modalidade' => ['quina'], '--ultimos' => 2])->assertSuccessful();

        $this->assertDatabaseCount('resultados_loteria', 2);
    }

    public function test_espera_e_tenta_de_novo_quando_a_caixa_limita_o_acesso(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            self::URL.'quina' => $this->respostaDaCaixa(100),
            self::URL.'quina/99' => Http::sequence()->push(null, 429, ['Retry-After' => '45'])->pushResponse($this->respostaDaCaixa(99)),
        ]);

        $this->artisan('loterias:importar', ['modalidade' => ['quina'], '--ultimos' => 2])->assertSuccessful();

        $this->assertDatabaseCount('resultados_loteria', 2);
        Sleep::assertSlept(fn (CarbonInterval $duracao): bool => (int) $duracao->totalSeconds === 45);
    }

    public function test_desiste_depois_de_varias_falhas_seguidas_e_informa_as_lacunas(): void
    {
        Http::preventStrayRequests();
        ResultadoLoteria::factory()->create(['concurso' => 1, 'total_premios' => 1]);
        Http::fake([self::URL.'megasena' => $this->respostaDaCaixa(50), '*' => Http::response(null, 500)]);
        Sanctum::actingAs(User::factory()->create());

        $this->artisan('loterias:importar', ['modalidade' => ['megasena']])->assertFailed();

        Http::assertSentCount(6);
        $this->getJson('/api/loterias/megasena/estatisticas')->assertJsonPath('concursos_faltando', 48);
    }

    public function test_importa_muitos_concursos_da_reserva_em_um_so_pedido(): void
    {
        config(['services.loterias_caixa.url_reserva' => 'https://reserva.test/api']);
        ResultadoLoteria::factory()->create(['concurso' => 5, 'total_premios' => 77]);
        Http::preventStrayRequests();
        Http::fake([
            self::URL.'megasena' => $this->respostaDaCaixa(20),
            self::URL.'megasena/2' => $this->respostaDaCaixa(2),
            'https://reserva.test/api/megasena' => Http::response([
                ...array_map($this->concursoDaReserva(...), array_diff(range(1, 20), [2, 3])),
                ['concurso' => 3, 'dezenas' => []],
            ]),
            '*' => Http::response(null, 404),
        ]);

        $this->artisan('loterias:importar', ['modalidade' => ['megasena']])
            ->expectsOutput('megasena: 17 importados, 1 falhas')
            ->assertFailed();

        $this->assertDatabaseCount('resultados_loteria', 19);
        $this->assertDatabaseHas('resultados_loteria', ['concurso' => 5, 'total_premios' => 77]);
        $importado = ResultadoLoteria::firstWhere('concurso', 1);
        $this->assertSame(['01', '02', '03', '04', '05', '06'], $importado->dezenas);
        $this->assertSame('2026-12-15', $importado->data_apuracao->toDateString());
        $this->assertSame('2301.00', $importado->total_premios);
    }

    public function test_importa_um_a_um_quando_a_reserva_falha(): void
    {
        config(['services.loterias_caixa.url_reserva' => 'https://reserva.test/api']);
        Http::preventStrayRequests();
        Http::fake([
            'https://reserva.test/*' => Http::response(null, 500),
            self::URL.'quina' => $this->respostaDaCaixa(12),
            ...array_combine(
                array_map(fn (int $concurso): string => self::URL."quina/{$concurso}", range(1, 11)),
                array_map($this->respostaDaCaixa(...), range(1, 11)),
            ),
        ]);

        $this->artisan('loterias:importar', ['modalidade' => ['quina']])->assertSuccessful();

        $this->assertDatabaseCount('resultados_loteria', 12);
    }

    /**
     * @return array<string, mixed>
     */
    private function concursoDaReserva(int $concurso): array
    {
        return [
            'concurso' => $concurso,
            'data' => '15/12/2026',
            'dezenas' => ['01', '02', '03', '04', '05', '06'],
            'premiacoes' => [
                ['faixa' => 1, 'ganhadores' => 2, 'valorPremio' => 1000.5],
                ['faixa' => 2, 'ganhadores' => 3, 'valorPremio' => 100],
            ],
        ];
    }

    private function respostaDaCaixa(int $concurso): mixed
    {
        return Http::response([
            'numero' => $concurso,
            'dataApuracao' => '15/12/2026',
            'listaDezenas' => ['28', '30', '33', '43', '51', '57'],
            'listaRateioPremio' => [
                ['faixa' => 1, 'numeroDeGanhadores' => 2, 'valorPremio' => 1000.5],
                ['faixa' => 2, 'numeroDeGanhadores' => 3, 'valorPremio' => 100],
            ],
        ]);
    }
}
