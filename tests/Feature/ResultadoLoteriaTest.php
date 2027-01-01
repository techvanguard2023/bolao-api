<?php

namespace Tests\Feature;

use App\Models\ResultadoLoteria;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ResultadoLoteriaTest extends TestCase
{
    use LazilyRefreshDatabase;

    private const string URL = 'https://servicebus2.caixa.gov.br/portaldeloterias/api/';

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        Sanctum::actingAs(User::factory()->create());
    }

    public function test_mostra_o_concurso_mais_recente_da_modalidade(): void
    {
        ResultadoLoteria::factory()->create(['concurso' => 3099]);
        ResultadoLoteria::factory()->create(['concurso' => 3098]);
        ResultadoLoteria::factory()->create(['concurso' => 7000, 'modalidade' => 'quina']);

        $this->getJson('/api/loterias/megasena/resultado')
            ->assertOk()
            ->assertJson(['modalidade' => 'megasena', 'concurso' => 3099, 'data_apuracao' => '2026-12-15T12:00:00-03:00']);
    }

    public function test_sem_resultado_ou_modalidade_desconhecida_responde_404(): void
    {
        $this->getJson('/api/loterias/megasena/resultado')->assertNotFound();
        $this->getJson('/api/loterias/bingo/resultado')->assertNotFound();
    }

    public function test_atualizar_busca_na_caixa_sem_duplicar_o_concurso(): void
    {
        Http::fake([self::URL.'duplasena' => Http::response([
            'numero' => 3048,
            'dataApuracao' => '23/12/2026',
            'listaDezenas' => ['13', '32', '35', '36', '38', '48'],
            'listaDezenasSegundoSorteio' => ['18', '21', '25', '28', '39', '44'],
            'trevosSorteados' => null,
            'acumulado' => true,
            'valorEstimadoProximoConcurso' => 1100000.0,
            'dataProximoConcurso' => '28/12/2026',
            'numeroConcursoProximo' => 3049,
        ])]);

        foreach (range(1, 2) as $vez) {
            $this->postJson('/api/loterias/duplasena/resultado/atualizar')->assertOk()->assertExactJson([
                'modalidade' => 'duplasena',
                'concurso' => 3048,
                'manual' => false,
                'data_apuracao' => '2026-12-23T12:00:00-03:00',
                'dezenas' => ['13', '32', '35', '36', '38', '48'],
                'dezenas_segundo_sorteio' => ['18', '21', '25', '28', '39', '44'],
                'trevos' => null,
                'acumulado' => true,
                'valor_acumulado_proximo' => 1100000,
                'data_proximo_concurso' => '2026-12-28T12:00:00-03:00',
                'numero_concurso_proximo' => 3049,
            ]);
        }

        $this->assertDatabaseCount('resultados_loteria', 1);
    }

    public function test_campos_vazios_da_federal_viram_null(): void
    {
        Http::fake([self::URL.'federal' => Http::response([
            'numero' => 6128,
            'dataApuracao' => '23/12/2026',
            'listaDezenas' => ['033701', '079844', '007417', '080704', '069054'],
            'acumulado' => false,
            'valorEstimadoProximoConcurso' => 0.0,
            'dataProximoConcurso' => '',
            'numeroConcursoProximo' => 6129,
        ])]);

        $this->postJson('/api/loterias/federal/resultado/atualizar')
            ->assertOk()
            ->assertJson(['valor_acumulado_proximo' => null, 'data_proximo_concurso' => null]);
    }

    public function test_usa_a_reserva_quando_a_caixa_recusa_o_servidor(): void
    {
        config(['services.loterias_caixa.url_reserva' => 'https://reserva.test/api']);
        Http::fake([
            self::URL.'*' => Http::response('<html>Acesso negado</html>', 403),
            'https://reserva.test/api/duplasena/latest' => Http::response([
                'loteria' => 'duplasena',
                'concurso' => 3050,
                'data' => '30/12/2026',
                'dezenas' => ['12', '23', '27', '34', '47', '48', '04', '05', '15', '33', '38', '49'],
                'trevos' => [],
                'premiacoes' => [
                    ['descricao' => '6 acertos', 'faixa' => 1, 'ganhadores' => 2, 'valorPremio' => 1000.5],
                    ['descricao' => '5 acertos', 'faixa' => 2, 'ganhadores' => 3, 'valorPremio' => 100],
                ],
                'acumulou' => true,
                'proximoConcurso' => 3051,
                'dataProximoConcurso' => '04/01/2027',
                'valorEstimadoProximoConcurso' => 1500000.0,
            ]),
        ]);

        $this->postJson('/api/loterias/duplasena/resultado/atualizar')->assertOk()->assertExactJson([
            'modalidade' => 'duplasena',
            'concurso' => 3050,
            'manual' => false,
            'data_apuracao' => '2026-12-30T12:00:00-03:00',
            'dezenas' => ['12', '23', '27', '34', '47', '48'],
            'dezenas_segundo_sorteio' => ['04', '05', '15', '33', '38', '49'],
            'trevos' => null,
            'acumulado' => true,
            'valor_acumulado_proximo' => 1500000,
            'data_proximo_concurso' => '2027-01-04T12:00:00-03:00',
            'numero_concurso_proximo' => 3051,
        ]);
        $this->assertDatabaseHas('resultados_loteria', ['ganhadores_principal' => 2, 'premio_principal' => 1000.5, 'total_premios' => 2301]);
    }

    public function test_nao_consulta_a_reserva_quando_a_caixa_responde(): void
    {
        config(['services.loterias_caixa.url_reserva' => 'https://reserva.test/api']);
        Http::fake([self::URL.'quina' => Http::response(['numero' => 7199, 'listaDezenas' => ['10', '41', '58', '67', '68']])]);

        $this->postJson('/api/loterias/quina/resultado/atualizar')->assertOk();

        Http::assertSentCount(1);
    }

    public function test_falha_da_caixa_responde_424_sem_gravar_nada(): void
    {
        Http::fake([
            self::URL.'supersete' => Http::response(['Message' => 'An error has occurred.'], 200),
            self::URL.'quina' => Http::response(null, 500),
            self::URL.'lotofacil' => Http::failedConnection(),
        ]);

        foreach (['supersete', 'quina', 'lotofacil'] as $modalidade) {
            $this->postJson("/api/loterias/{$modalidade}/resultado/atualizar")
                ->assertStatus(424)
                ->assertJsonPath('message', 'O serviço de resultados da Caixa está indisponível para esta modalidade. Tente novamente mais tarde.');
        }

        $this->assertDatabaseEmpty('resultados_loteria');
    }
}
