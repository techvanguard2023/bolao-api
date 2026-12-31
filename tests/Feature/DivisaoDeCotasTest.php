<?php

namespace Tests\Feature;

use App\Enums\Modalidade;
use App\Models\Bolao;
use App\Models\Cota;
use App\Models\Jogo;
use App\Models\Participante;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class DivisaoDeCotasTest extends TestCase
{
    use LazilyRefreshDatabase;

    private const string OITO_NUMEROS = '01, 02, 03, 04, 05, 06, 07, 08';

    private const string NOVE_NUMEROS = '01, 02, 03, 04, 05, 06, 07, 08, 09';

    private Bolao $bolao;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bolao = Bolao::factory()->create(['whatsapp_group_id' => 'grupo@g.us']);
        Sanctum::actingAs($this->bolao->user);
    }

    public function test_vale_para_cada_jogo_e_nao_para_a_soma(): void
    {
        $permitido = $this->jogo(self::NOVE_NUMEROS);
        $abaixo = $this->jogo(self::OITO_NUMEROS);
        $this->participante(35);

        $mensagem = $this->putJson("/api/jogos/{$abaixo->id}", ['valor_pago' => 168])->assertStatus(409)->json('message');
        $this->assertSame('Um jogo de 8 números custa R$ 168,00. Dividido por 35 cotas dá R$ 4,80 para cada uma, e o mínimo é R$ 6,00 (uma aposta simples). Faça um jogo de pelo menos 9 números.', $mensagem);

        $this->postJson("/api/boloes/{$this->bolao->id}/jogos/marcar-feitos")->assertOk();
        $this->assertTrue($permitido->refresh()->feito());
        $this->assertFalse($abaixo->refresh()->feito());
    }

    public function test_recusa_criar_gerar_editar_e_reativar_jogo_abaixo_do_minimo(): void
    {
        $this->participante(35);
        $jogo = $this->jogo(self::NOVE_NUMEROS);
        $inativo = $this->jogo(self::OITO_NUMEROS, ['ativo' => false]);
        $url = "/api/boloes/{$this->bolao->id}/jogos";

        $this->postJson($url, ['numeros' => self::OITO_NUMEROS])->assertStatus(409);
        $this->postJson("{$url}/gerar", ['quantidade_numeros' => 8, 'quantidade_jogos' => 1])->assertStatus(409);
        $this->putJson("/api/jogos/{$jogo->id}", ['numeros' => self::OITO_NUMEROS])->assertStatus(409);
        $this->putJson("/api/jogos/{$inativo->id}", ['ativo' => true])->assertStatus(409);
        $this->assertSame(self::NOVE_NUMEROS, $jogo->refresh()->numeros);
        $this->assertDatabaseCount('jogos', 2);

        $this->postJson("{$url}/gerar", ['quantidade_numeros' => 9, 'quantidade_jogos' => 1])->assertCreated();
        $this->putJson("/api/jogos/{$jogo->id}", ['ativo' => false])->assertOk();
    }

    #[TestWith([28, 8, 168])]
    #[TestWith([29, 9, 504])]
    #[TestWith([30, 9, 504])]
    #[TestWith([1, 6, 6])]
    public function test_informa_o_menor_jogo_que_as_cotas_permitem(int $cotas, int $numeros, int $valor): void
    {
        $this->participante($cotas);

        $this->getJson("/api/boloes/{$this->bolao->id}")->assertOk()
            ->assertJsonPath('regra_da_cota.menor_jogo', ['quantidade_numeros' => $numeros, 'valor' => $valor])
            ->assertJsonPath('regra_da_cota.valor_minimo_jogo', $cotas * 6);
    }

    #[TestWith([875, 9])]
    #[TestWith([1260, 10])]
    #[TestWith([503.99, null])]
    public function test_sugere_o_jogo_com_mais_numeros_que_o_dinheiro_paga(float $arrecadado, ?int $numeros): void
    {
        Cota::factory()->for($this->bolao)->for($this->participante(35))->create(['valor' => $arrecadado]);

        $this->getJson("/api/boloes/{$this->bolao->id}")
            ->assertJsonPath('regra_da_cota.sugestao.quantidade_numeros', $numeros);
    }

    public function test_dinheiro_livre_desconta_so_os_jogos_permitidos_por_fazer(): void
    {
        Cota::factory()->for($this->bolao)->for($this->participante(35))->create(['valor' => 875]);
        $this->jogo(self::OITO_NUMEROS);
        $this->getJson("/api/boloes/{$this->bolao->id}")->assertJsonPath('regra_da_cota.dinheiro_livre', 875);

        $jogo = $this->jogo(self::NOVE_NUMEROS);
        $this->getJson("/api/boloes/{$this->bolao->id}")->assertJsonPath('regra_da_cota.dinheiro_livre', 371)->assertJsonPath('regra_da_cota.sugestao', null);

        $jogo->update(['valor_pago' => 504]);
        $this->getJson("/api/boloes/{$this->bolao->id}")->assertJsonPath('regra_da_cota.dinheiro_livre', 371);
    }

    public function test_aceita_a_cota_no_limite_e_recusa_a_seguinte(): void
    {
        $this->jogo(self::OITO_NUMEROS);
        $this->jogo(self::NOVE_NUMEROS);
        $participante = $this->participante(27);

        $this->postJson("/api/boloes/{$this->bolao->id}/participantes", ['nome' => 'Cota 28'])->assertCreated();
        $mensagem = $this->postJson("/api/boloes/{$this->bolao->id}/participantes", ['nome' => 'Cota 29'])->assertStatus(409)->json('message');
        $this->putJson("/api/participantes/{$participante->id}", ['quantidade_cotas' => 28])->assertStatus(409);

        $this->assertStringContainsString('O jogo de R$ 168,00 comporta no máximo 28 cotas', $mensagem);
        $this->assertDatabaseMissing('participantes', ['nome' => 'Cota 29']);
        $this->assertSame(27, $participante->refresh()->quantidade_cotas);
    }

    public function test_jogos_que_ja_estavam_abaixo_nao_travam_os_participantes(): void
    {
        $this->jogo(self::NOVE_NUMEROS, ['valor_pago' => 504]);
        $this->jogo(self::OITO_NUMEROS, ['valor_pago' => 168]);
        $participante = $this->participante(35);

        $this->postJson("/api/boloes/{$this->bolao->id}/participantes", ['nome' => 'Ana'])->assertCreated();
        $this->putJson("/api/participantes/{$participante->id}", ['quantidade_cotas' => 30])->assertOk();
        $this->putJson("/api/participantes/{$participante->id}", ['quantidade_cotas' => 84])->assertStatus(409);
    }

    public function test_sem_jogos_as_pessoas_entram_livremente_e_sem_cotas_os_jogos_tambem(): void
    {
        $this->postJson("/api/boloes/{$this->bolao->id}/jogos", ['numeros' => '1,2,3,4,5,6'])->assertCreated();
        $this->getJson("/api/boloes/{$this->bolao->id}")->assertJsonPath('regra_da_cota', null);

        $this->bolao->jogos()->delete();
        $this->participante(500);
        $this->postJson("/api/boloes/{$this->bolao->id}/participantes", ['nome' => 'Ana'])->assertCreated();
    }

    public function test_conta_as_cotas_de_quem_esta_ativo_ou_ja_pagou(): void
    {
        $this->participante(10);
        $inativo = $this->participante(20, ['ativo' => false]);
        $this->getJson("/api/boloes/{$this->bolao->id}")->assertJsonPath('regra_da_cota.cotas', 10);

        Cota::factory()->for($this->bolao)->for($inativo)->create(['concurso' => 3000]);
        $this->getJson("/api/boloes/{$this->bolao->id}")->assertJsonPath('regra_da_cota.cotas', 30);
    }

    public function test_nao_se_aplica_quando_todo_jogo_e_uma_aposta_simples(): void
    {
        $this->bolao->update(['modalidade' => Modalidade::Timemania]);
        $this->participante(35);

        $this->postJson("/api/boloes/{$this->bolao->id}/jogos", ['numeros' => '1,2,3,4,5,6,7,8,9,10'])->assertCreated();
        $this->getJson("/api/boloes/{$this->bolao->id}")->assertJsonPath('regra_da_cota', null);
        $this->postJson("/api/boloes/{$this->bolao->id}/jogos/marcar-feitos")->assertOk()->assertJsonPath('0.valor_pago', 3.5);
    }

    public function test_novo_concurso_copia_so_os_jogos_permitidos(): void
    {
        $this->participante(35);
        $this->jogo(self::OITO_NUMEROS, ['valor_pago' => 168]);
        $this->jogo(self::NOVE_NUMEROS, ['valor_pago' => 504]);

        $this->postJson("/api/boloes/{$this->bolao->id}/concurso/encerrar", ['concurso' => 3000, 'proximo_concurso' => 3001, 'copiar_jogos' => true])->assertOk();

        $this->assertSame([self::NOVE_NUMEROS], $this->bolao->jogos()->where('concurso', 3001)->pluck('numeros')->all());
    }

    public function test_importar_do_grupo_nao_grava_ninguem_quando_passa_do_limite(): void
    {
        $this->jogo('01, 02, 03, 04, 05, 06');

        $this->postJson("/api/boloes/{$this->bolao->id}/participantes/importar", ['participantes' => [
            ['nome' => 'Ana', 'telefone' => '5511900000001'],
            ['nome' => 'Bruno', 'telefone' => '5511900000002'],
        ]])->assertStatus(409);

        $this->assertDatabaseEmpty('participantes');
    }

    public function test_robo_avisa_que_nao_ha_cotas_disponiveis(): void
    {
        config(['services.bot.token' => 'token-do-robo']);
        $this->jogo('01, 02, 03, 04, 05, 06');
        $this->participante(1);

        $resposta = $this->postJson('/api/bot/mensagens', [
            'grupo_id' => 'grupo@g.us', 'telefone' => '5511900000001', 'nome' => 'Ana', 'texto' => '/entrar', 'mensagem_id' => 'm1',
        ], ['X-Bot-Token' => 'token-do-robo'])->assertOk()->json('resposta');

        $this->assertStringContainsString('não há cotas disponíveis', $resposta);
        $this->assertDatabaseCount('participantes', 1);
    }

    #[TestWith(['megasena', 5.99, false])]
    #[TestWith(['megasena', 6, true])]
    #[TestWith(['quina', 3, true])]
    #[TestWith(['supersete', 1, true])]
    public function test_cota_base_nao_pode_ser_menor_que_a_aposta_simples(string $modalidade, float $cotaBase, bool $aceita): void
    {
        $bolao = Bolao::factory()->for($this->bolao->user)->create(['modalidade' => Modalidade::from($modalidade)]);

        $this->putJson("/api/boloes/{$bolao->id}", ['cota_base' => $cotaBase])->assertStatus($aceita ? 200 : 422);

        if (! $aceita) {
            $this->postJson('/api/boloes', ['nome' => 'Bolão', 'modalidade' => $modalidade, 'cota_base' => $cotaBase])
                ->assertJsonPath('message', 'A cota deve ser de pelo menos R$ 6,00, o preço de uma aposta simples desta loteria.');
        }
    }

    /**
     * @param  array<string, mixed>  $atributos
     */
    private function jogo(string $numeros, array $atributos = []): Jogo
    {
        return Jogo::factory()->for($this->bolao)->create(['numeros' => $numeros, ...$atributos]);
    }

    /**
     * @param  array<string, mixed>  $atributos
     */
    private function participante(int $cotas, array $atributos = []): Participante
    {
        return Participante::factory()->for($this->bolao)->create(['quantidade_cotas' => $cotas, ...$atributos]);
    }
}
