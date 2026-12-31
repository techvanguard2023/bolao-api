<?php

namespace Tests\Feature;

use App\Enums\Modalidade;
use App\Models\Bolao;
use App\Models\ConcursoEncerrado;
use App\Models\Cota;
use App\Models\Jogo;
use App\Models\PagamentoPendente;
use App\Models\Participante;
use App\Models\ResultadoLoteria;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ConcursoTest extends TestCase
{
    use LazilyRefreshDatabase;

    private const string URL = 'https://servicebus2.caixa.gov.br/portaldeloterias/api/';

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }

    public function test_bolao_novo_comeca_no_proximo_concurso_da_caixa(): void
    {
        Http::fake([self::URL.'megasena' => $this->respostaDaCaixa(3099)]);
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/boloes', ['nome' => 'Bolão', 'modalidade' => 'megasena', 'cota_base' => 25])
            ->assertCreated()
            ->assertJsonPath('concurso_atual', 3100);
    }

    public function test_bolao_e_criado_sem_concurso_quando_a_caixa_esta_fora_do_ar(): void
    {
        Http::fake([self::URL.'supersete' => Http::response(null, 500)]);
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/boloes', ['nome' => 'Bolão', 'modalidade' => 'supersete', 'cota_base' => 25])
            ->assertCreated()
            ->assertJsonPath('concurso_atual', null);
    }

    /**
     * @param  list<string>  $dezenas
     * @param  list<string>  $acertos
     */
    #[DataProvider('jogosSorteados')]
    public function test_jogo_mostra_os_pontos_depois_do_sorteio(Modalidade $modalidade, string $numeros, array $dezenas, array $acertos, bool $premiado): void
    {
        $bolao = Bolao::factory()->create(['modalidade' => $modalidade]);
        Jogo::factory()->for($bolao)->create(['numeros' => $numeros]);
        ResultadoLoteria::factory()->create(['modalidade' => $modalidade, 'concurso' => 3000, 'dezenas' => $dezenas]);
        Sanctum::actingAs($bolao->user);

        $this->getJson("/api/boloes/{$bolao->id}/jogos")
            ->assertOk()
            ->assertJsonPath('0.conferencia', [['acertos' => $acertos, 'pontos' => count($acertos), 'premiado' => $premiado]]);
    }

    /**
     * @return array<string, array{Modalidade, string, list<string>, list<string>, bool}>
     */
    public static function jogosSorteados(): array
    {
        $mega = ['02', '11', '23', '34', '50', '60'];

        return [
            'quadra na mega' => [Modalidade::MegaSena, '02, 11, 23, 34, 45, 59', $mega, ['02', '11', '23', '34'], true],
            'terno na mega não dá prêmio' => [Modalidade::MegaSena, '02, 11, 23, 35, 45, 59', $mega, ['02', '11', '23'], false],
            'jogo com mais números' => [Modalidade::MegaSena, '02, 11, 23, 34, 45, 50, 60', $mega, ['02', '11', '23', '34', '50', '60'], true],
            'duque na quina' => [Modalidade::Quina, '01, 02, 03, 04, 05', ['01', '02', '30', '40', '50'], ['01', '02'], true],
            'zero acertos na lotomania dá prêmio' => [Modalidade::Lotomania, '01, 02', ['00', '99'], [], true],
        ];
    }

    public function test_dupla_sena_confere_os_dois_sorteios(): void
    {
        $bolao = Bolao::factory()->create(['modalidade' => Modalidade::DuplaSena]);
        Jogo::factory()->for($bolao)->create(['numeros' => '01, 02, 03, 04, 05, 06']);
        ResultadoLoteria::factory()->create([
            'modalidade' => Modalidade::DuplaSena,
            'concurso' => 3000,
            'dezenas' => ['01', '10', '11', '12', '13', '14'],
            'dezenas_segundo_sorteio' => ['01', '02', '03', '20', '21', '22'],
        ]);
        Sanctum::actingAs($bolao->user);

        $this->getJson("/api/boloes/{$bolao->id}/jogos")
            ->assertJsonPath('0.conferencia.0.premiado', false)
            ->assertJsonPath('0.conferencia.1.pontos', 3)
            ->assertJsonPath('0.conferencia.1.premiado', true);
    }

    public function test_nao_encerra_com_avisos_de_pagamento_abertos(): void
    {
        $bolao = Bolao::factory()->create(['concurso_atual' => 3000]);
        $pagamento = PagamentoPendente::factory()->for(Participante::factory()->for($bolao))->create();
        PagamentoPendente::factory()->create();
        Sanctum::actingAs($bolao->user);
        $dados = ['concurso' => 3000, 'proximo_concurso' => 3001];

        $this->postJson("/api/boloes/{$bolao->id}/concurso/encerrar", $dados)
            ->assertConflict()
            ->assertJsonPath('message', 'Há avisos de pagamento do WhatsApp esperando. Confirme ou recuse todos antes de encerrar o concurso.');
        $this->assertSame(3000, $bolao->refresh()->concurso_atual);
        $this->assertDatabaseCount('concursos_encerrados', 0);

        $this->postJson("/api/pagamentos-pendentes/{$pagamento->id}/confirmar")->assertCreated()->assertJsonPath('concurso', 3000);
        $this->postJson("/api/boloes/{$bolao->id}/concurso/encerrar", $dados)->assertOk();
    }

    public function test_conferir_antes_do_sorteio_nao_muda_nada(): void
    {
        Http::fake([self::URL.'megasena' => $this->respostaDaCaixa(2999)]);
        $bolao = Bolao::factory()->create();
        Sanctum::actingAs($bolao->user);

        $this->postJson("/api/boloes/{$bolao->id}/concurso/conferir")
            ->assertOk()
            ->assertExactJson(['concurso_atual' => 3000, 'sorteado' => false]);
        $this->getJson("/api/boloes/{$bolao->id}")->assertJsonPath('resultado_atual', null);
        Http::assertSentCount(1);
    }

    public function test_conferir_busca_o_concurso_do_bolao_mesmo_que_a_caixa_ja_esteja_em_outro(): void
    {
        Http::fake([
            self::URL.'megasena' => $this->respostaDaCaixa(3002),
            self::URL.'megasena/3000' => $this->respostaDaCaixa(3000),
        ]);
        $bolao = Bolao::factory()->create();
        Sanctum::actingAs($bolao->user);

        foreach (range(1, 2) as $vez) {
            $this->postJson("/api/boloes/{$bolao->id}/concurso/conferir")->assertOk()->assertJsonPath('sorteado', true);
        }

        $this->getJson("/api/boloes/{$bolao->id}")->assertJsonPath('resultado_atual.concurso', 3000);

        $this->assertDatabaseHas('resultados_loteria', ['modalidade' => 'megasena', 'concurso' => 3000]);
        Http::assertSentCount(2);
        Http::assertSent(fn (Request $request): bool => $request->url() === self::URL.'megasena/3000');
    }

    public function test_conferir_poe_dados_sem_concurso_no_proximo(): void
    {
        Http::fake([self::URL.'megasena' => $this->respostaDaCaixa(3099)]);
        $bolao = Bolao::factory()->create(['concurso_atual' => null]);
        $jogo = Jogo::factory()->for($bolao)->create();
        $cota = Cota::factory()->for($bolao)->create();
        Sanctum::actingAs($bolao->user);
        $this->getJson("/api/boloes/{$bolao->id}")->assertJsonPath('total_arrecadado', 25);

        $this->postJson("/api/boloes/{$bolao->id}/concurso/conferir")->assertJsonPath('concurso_atual', 3100);

        $this->assertSame(3100, $jogo->refresh()->concurso);
        $this->assertSame(3100, $cota->refresh()->concurso);
        $this->getJson("/api/boloes/{$bolao->id}")->assertJsonPath('total_arrecadado', 25);
    }

    public function test_corrige_o_numero_do_concurso_levando_jogos_e_pagamentos(): void
    {
        $bolao = Bolao::factory()->create();
        $jogo = Jogo::factory()->for($bolao)->create();
        $jogoAntigo = Jogo::factory()->for($bolao)->create(['concurso' => 2999]);
        ConcursoEncerrado::factory()->for($bolao)->create(['concurso' => 2999]);
        Sanctum::actingAs($bolao->user);

        $this->putJson("/api/boloes/{$bolao->id}/concurso", ['concurso' => 3005])->assertOk()->assertExactJson(['concurso_atual' => 3005]);
        $this->putJson("/api/boloes/{$bolao->id}/concurso", ['concurso' => 2999])
            ->assertJsonValidationErrors(['concurso' => 'Este concurso já foi encerrado neste bolão.']);

        $this->assertSame(3005, $jogo->refresh()->concurso);
        $this->assertSame(2999, $jogoAntigo->refresh()->concurso);
    }

    public function test_encerrar_zera_o_saldo_e_guarda_o_historico(): void
    {
        $bolao = Bolao::factory()->create();
        $ana = Participante::factory()->for($bolao)->create(['nome' => 'Ana', 'quantidade_cotas' => 2]);
        Participante::factory()->for($bolao)->create(['nome' => 'Bia']);
        Participante::factory()->for($bolao)->create(['nome' => 'Inativo', 'ativo' => false]);
        Cota::factory()->for($bolao)->for($ana)->create(['valor' => 50]);
        Cota::factory()->for($bolao)->create(['valor' => 10]);
        Jogo::factory()->for($bolao)->create();
        ResultadoLoteria::factory()->create(['concurso' => 3000, 'dezenas' => ['02', '11', '23', '34', '45', '59']]);
        Sanctum::actingAs($bolao->user);

        $this->postJson("/api/boloes/{$bolao->id}/concurso/encerrar", ['concurso' => 3000, 'proximo_concurso' => 3001])
            ->assertOk()
            ->assertExactJson(['concurso_atual' => 3001]);

        $this->getJson("/api/boloes/{$bolao->id}")->assertJson(['concurso_atual' => 3001, 'total_arrecadado' => 0, 'pagantes_count' => 0, 'participantes_count' => 3]);
        $this->getJson("/api/boloes/{$bolao->id}/jogos")->assertExactJson([]);
        $this->getJson("/api/boloes/{$bolao->id}/cotas")->assertExactJson([]);
        $this->getJson("/api/participantes/{$ana->id}/saldo")->assertJson(['total_pago' => 0, 'falta' => 50]);

        $ana->delete();

        $this->getJson("/api/boloes/{$bolao->id}/concursos")->assertOk()->assertJsonCount(1)->assertJson([[
            'concurso' => 3000,
            'total_arrecadado' => 60,
            'participantes' => [
                ['nome' => 'Ana', 'quantidade_cotas' => 2, 'valor_devido' => 50, 'total_pago' => 50],
                ['nome' => 'Bia', 'quantidade_cotas' => 1, 'valor_devido' => 25, 'total_pago' => 0],
                ['nome' => 'Participantes removidos', 'total_pago' => 10],
            ],
            'resultado' => ['concurso' => 3000],
            'jogos' => [['conferencia' => [['pontos' => 6, 'premiado' => true]]]],
        ]])->assertJsonCount(3, '0.participantes');
    }

    public function test_encerrar_leva_a_sobra_para_o_proximo_concurso(): void
    {
        $bolao = Bolao::factory()->create();
        Cota::factory()->for($bolao)->create(['valor' => 50]);
        Jogo::factory()->for($bolao)->create(['valor_pago' => 42]);
        Jogo::factory()->for($bolao)->create();
        Sanctum::actingAs($bolao->user);
        $url = "/api/boloes/{$bolao->id}";

        $this->postJson("{$url}/concurso/encerrar", ['concurso' => 3000, 'proximo_concurso' => 3001, 'copiar_jogos' => true])->assertOk();

        $this->getJson($url)->assertJson(['total_arrecadado' => 0, 'saldo_anterior' => 8, 'total_gasto' => 0, 'saldo' => 8]);
        $this->getJson("{$url}/jogos")->assertJsonCount(2)->assertJsonPath('0.valor_pago', null);

        Jogo::factory()->for($bolao->refresh())->create(['valor_pago' => 10]);
        $this->postJson("{$url}/concurso/encerrar", ['concurso' => 3001, 'proximo_concurso' => 3002])->assertOk();

        $this->getJson($url)->assertJson(['saldo_anterior' => -2, 'saldo' => -2]);
        $this->getJson("{$url}/concursos")->assertJson([
            ['concurso' => 3001, 'saldo_anterior' => 8, 'total_arrecadado' => 0, 'total_gasto' => 10, 'saldo' => -2],
            ['concurso' => 3000, 'saldo_anterior' => 0, 'total_arrecadado' => 50, 'total_gasto' => 42, 'saldo' => 8],
        ]);
    }

    public function test_concurso_encerrado_antes_do_controle_de_gastos_nao_mostra_sobra(): void
    {
        $encerrado = ConcursoEncerrado::factory()->create(['total_arrecadado' => 100]);
        Sanctum::actingAs($encerrado->bolao->user);

        $this->getJson("/api/boloes/{$encerrado->bolao_id}/concursos")->assertJsonPath('0.total_gasto', null)->assertJsonPath('0.saldo', null);
    }

    public function test_encerrar_pode_copiar_so_os_jogos_ativos(): void
    {
        $bolao = Bolao::factory()->create();
        Jogo::factory()->for($bolao)->create();
        Jogo::factory()->for($bolao)->create(['ativo' => false]);
        Sanctum::actingAs($bolao->user);

        $this->postJson("/api/boloes/{$bolao->id}/concurso/encerrar", ['concurso' => 3000, 'proximo_concurso' => 3001, 'copiar_jogos' => true])->assertOk();

        $this->getJson("/api/boloes/{$bolao->id}/jogos")->assertJsonCount(1)->assertJsonPath('0.concurso', 3001);
        $this->assertDatabaseCount('jogos', 3);
    }

    public function test_encerrar_pode_mudar_o_valor_da_cota_so_do_proximo_concurso(): void
    {
        $bolao = Bolao::factory()->create();
        Sanctum::actingAs($bolao->user);
        $url = "/api/boloes/{$bolao->id}";
        $dados = ['concurso' => 3000, 'proximo_concurso' => 3001];

        $this->postJson("{$url}/concurso/encerrar", [...$dados, 'cota_base' => 5.99])->assertJsonValidationErrors('cota_base');
        $this->assertSame(3000, $bolao->refresh()->concurso_atual);

        $this->postJson("{$url}/concurso/encerrar", [...$dados, 'cota_base' => 10])->assertOk();
        $this->getJson($url)->assertJsonPath('cota_base', 10);
        $this->getJson("{$url}/concursos")->assertJsonPath('0.cota_base', 25);

        $this->postJson("{$url}/concurso/encerrar", ['concurso' => 3001, 'proximo_concurso' => 3002])->assertOk();
        $this->getJson($url)->assertJsonPath('cota_base', 10);
    }

    public function test_encerrar_duas_vezes_ou_voltar_no_tempo_e_recusado(): void
    {
        $bolao = Bolao::factory()->create();
        Sanctum::actingAs($bolao->user);
        $url = "/api/boloes/{$bolao->id}/concurso/encerrar";

        $this->postJson($url, ['concurso' => 3000, 'proximo_concurso' => 3000])->assertJsonValidationErrors('proximo_concurso');
        $this->postJson($url, ['concurso' => 3000, 'proximo_concurso' => 3001])->assertOk();
        $this->postJson($url, ['concurso' => 3000, 'proximo_concurso' => 3001])->assertConflict();

        $this->assertDatabaseCount('concursos_encerrados', 1);
    }

    public function test_jogo_de_concurso_encerrado_nao_muda(): void
    {
        $jogo = Jogo::factory()->create(['concurso' => 2999]);
        Sanctum::actingAs($jogo->bolao->user);

        $this->putJson("/api/jogos/{$jogo->id}", ['ativo' => false])->assertConflict()->assertJsonPath('message', 'Este jogo é de um concurso já encerrado.');
        $this->deleteJson("/api/jogos/{$jogo->id}")->assertConflict();
        $this->assertModelExists($jogo);
    }

    public function test_concurso_de_bolao_de_outro_usuario_responde_404(): void
    {
        $bolao = Bolao::factory()->create();
        Sanctum::actingAs(User::factory()->create());

        $this->getJson("/api/boloes/{$bolao->id}/concursos")->assertNotFound();
        $this->putJson("/api/boloes/{$bolao->id}/concurso", ['concurso' => 1])->assertNotFound();
        $this->postJson("/api/boloes/{$bolao->id}/concurso/conferir")->assertNotFound();
        $this->postJson("/api/boloes/{$bolao->id}/concurso/encerrar")->assertNotFound();
    }

    private function respostaDaCaixa(int $concurso): mixed
    {
        return Http::response([
            'numero' => $concurso,
            'dataApuracao' => '15/12/2026',
            'listaDezenas' => ['28', '30', '33', '43', '51', '57'],
            'numeroConcursoProximo' => $concurso + 1,
        ]);
    }
}
