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

    #[TestWith([self::OITO_NUMEROS, 168, 5.6, 28, false])]
    #[TestWith([self::NOVE_NUMEROS, 504, 16.8, 84, true])]
    public function test_divide_o_valor_do_jogo_por_30_cotas(string $numeros, int $total, float $porCota, int $maximo, bool $permitida): void
    {
        $jogo = $this->jogo($numeros);
        $this->participante(30);

        $this->getJson("/api/boloes/{$this->bolao->id}")->assertOk()->assertJsonPath('divisao', [
            'total_jogos' => $total, 'cotas' => 30, 'valor_por_cota' => $porCota, 'valor_minimo' => 6, 'maximo_cotas' => $maximo, 'permitida' => $permitida,
        ]);

        $this->putJson("/api/jogos/{$jogo->id}", ['valor_pago' => $total])->assertStatus($permitida ? 200 : 409);
        $this->postJson("/api/boloes/{$this->bolao->id}/jogos/marcar-feitos")->assertStatus($permitida ? 200 : 409);
        $this->assertSame($permitida, $jogo->refresh()->feito());
    }

    public function test_aceita_a_cota_no_limite_e_recusa_a_seguinte(): void
    {
        $this->jogo(self::OITO_NUMEROS);
        $participante = $this->participante(27);

        $this->postJson("/api/boloes/{$this->bolao->id}/participantes", ['nome' => 'Cota 28'])->assertCreated();
        $mensagem = $this->postJson("/api/boloes/{$this->bolao->id}/participantes", ['nome' => 'Cota 29'])->assertStatus(409)->json('message');
        $this->putJson("/api/participantes/{$participante->id}", ['quantidade_cotas' => 28])->assertStatus(409);

        $this->assertStringContainsString('no máximo 28 cotas', $mensagem);
        $this->assertDatabaseMissing('participantes', ['nome' => 'Cota 29']);
        $this->assertSame(27, $participante->refresh()->quantidade_cotas);
    }

    public function test_sem_jogos_as_pessoas_entram_livremente(): void
    {
        $this->participante(500);

        $this->postJson("/api/boloes/{$this->bolao->id}/participantes", ['nome' => 'Ana'])->assertCreated();
        $this->getJson("/api/boloes/{$this->bolao->id}")->assertJsonPath('divisao', null);
    }

    public function test_abaixo_do_minimo_ainda_da_para_reduzir_cotas_editar_nome_e_montar_jogos(): void
    {
        $this->jogo(self::OITO_NUMEROS);
        $participante = $this->participante(40);

        $this->putJson("/api/participantes/{$participante->id}", ['nome' => 'Novo nome'])->assertOk();
        $this->putJson("/api/participantes/{$participante->id}", ['quantidade_cotas' => 35])->assertOk();
        $this->postJson("/api/boloes/{$this->bolao->id}/jogos", ['numeros' => self::NOVE_NUMEROS])->assertCreated();
        $this->getJson("/api/boloes/{$this->bolao->id}")->assertJsonPath('divisao.permitida', true)->assertJsonPath('divisao.total_jogos', 672);
    }

    public function test_conta_so_jogos_ativos_e_cotas_de_quem_esta_ativo_ou_ja_pagou(): void
    {
        $this->jogo(self::OITO_NUMEROS);
        $this->jogo(self::NOVE_NUMEROS, ['ativo' => false]);
        $this->jogo(self::NOVE_NUMEROS, ['concurso' => 2999]);
        $this->participante(10);
        $inativo = $this->participante(20, ['ativo' => false]);

        $this->getJson("/api/boloes/{$this->bolao->id}")->assertJsonPath('divisao.cotas', 10)->assertJsonPath('divisao.total_jogos', 168);
        $this->putJson("/api/participantes/{$inativo->id}", ['ativo' => true])->assertStatus(409);

        Cota::factory()->for($this->bolao)->for($inativo)->create(['concurso' => 3000]);
        $this->getJson("/api/boloes/{$this->bolao->id}")->assertJsonPath('divisao.cotas', 30);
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
