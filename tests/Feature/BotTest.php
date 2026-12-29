<?php

namespace Tests\Feature;

use App\Models\Bolao;
use App\Models\Cota;
use App\Models\Jogo;
use App\Models\PagamentoPendente;
use App\Models\Participante;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class BotTest extends TestCase
{
    use LazilyRefreshDatabase;

    private const string GRUPO = '120363000000000001@g.us';

    private const string TELEFONE = '557188887777';

    private Bolao $bolao;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.bot.token' => 'segredo']);
        $this->bolao = Bolao::factory()->create(['nome' => 'Firma', 'cota_base' => 25, 'concurso_atual' => 3100, 'whatsapp_group_id' => self::GRUPO]);
    }

    public function test_exige_o_token_do_robo(): void
    {
        $this->postJson('/api/bot/mensagens', [], ['X-Bot-Token' => 'errado'])->assertUnauthorized();
        $this->postJson('/api/bot/mensagens')->assertUnauthorized();

        config(['services.bot.token' => null]);
        $this->postJson('/api/bot/mensagens', [], ['X-Bot-Token' => ''])->assertUnauthorized();
    }

    public function test_ignora_conversa_comum_grupo_sem_bolao_e_bolao_inativo(): void
    {
        $this->assertNull($this->enviar('pagar amanhã eu vejo'));
        $this->assertNull($this->enviar('/ajuda', grupo: '999@g.us'));

        $this->bolao->update(['ativo' => false]);
        $this->assertNull($this->enviar('/ajuda'));
    }

    public function test_entrar_cadastra_uma_vez_so(): void
    {
        $this->assertStringContainsString('Oi, Bia! Você entrou no bolão Firma.', $this->enviar('/entrar'));
        $this->assertStringContainsString('já está no bolão', $this->enviar('/Entrar', telefone: '5571988887777'));

        $this->assertDatabaseCount('participantes', 1);
        $this->assertDatabaseHas('participantes', ['bolao_id' => $this->bolao->id, 'nome' => 'Bia', 'telefone' => self::TELEFONE]);
    }

    public function test_quem_foi_desativado_nao_volta_sozinho(): void
    {
        $participante = $this->participar(['ativo' => false]);

        $this->assertStringContainsString('desativada', $this->enviar('/entrar'));
        $this->assertStringContainsString('desativada', $this->enviar('/pagar 25'));
        $this->assertFalse($participante->refresh()->ativo);
    }

    #[TestWith(['/pagar 25', 25.0])]
    #[TestWith(['/pagar 25,50', 25.5])]
    #[TestWith(['/pagar 25.50', 25.5])]
    #[TestWith(['/pagar R$ 1.250,00', 1250.0])]
    #[TestWith(['/pagar 1.250', 1250.0])]
    public function test_pagar_espera_a_confirmacao_e_nao_entra_no_saldo(string $texto, float $valor): void
    {
        $this->participar();

        $this->assertStringContainsString('quando o organizador confirmar', $this->enviar($texto));

        $this->assertDatabaseCount('cotas', 0);
        $this->assertSame($valor, (float) PagamentoPendente::sole()->valor);
    }

    #[TestWith(['/pagar'])]
    #[TestWith(['/pagar 0'])]
    #[TestWith(['/pagar -25'])]
    #[TestWith(['/pagar vinte'])]
    #[TestWith(['/pagar 25 50'])]
    #[TestWith(['/pagar 100000'])]
    public function test_pagar_recusa_valor_que_nao_entende(string $texto): void
    {
        $this->participar();

        $this->assertSame('Não entendi o valor. Use assim: /pagar 25', $this->enviar($texto));
        $this->assertDatabaseCount('pagamentos_pendentes', 0);
    }

    public function test_a_mesma_mensagem_nao_registra_dois_pagamentos(): void
    {
        $this->participar();

        $this->enviar('/pagar 25', mensagem: 'abc');
        $this->enviar('/pagar 25', mensagem: 'abc');
        $this->enviar('/pagar 25', mensagem: 'def');

        $this->assertDatabaseCount('pagamentos_pendentes', 2);
    }

    public function test_limita_os_avisos_esperando_confirmacao(): void
    {
        PagamentoPendente::factory()->count(5)->for($this->participar())->create();

        $this->assertStringContainsString('vários pagamentos esperando', $this->enviar('/pagar 25'));
        $this->assertDatabaseCount('pagamentos_pendentes', 5);
    }

    public function test_quem_nao_participa_e_convidado_a_entrar(): void
    {
        $this->assertStringContainsString('/entrar', $this->enviar('/pagar 25'));
        $this->assertStringContainsString('/entrar', $this->enviar('/saldo'));
        $this->assertDatabaseCount('pagamentos_pendentes', 0);
    }

    public function test_saldo_considera_so_o_concurso_atual(): void
    {
        $participante = $this->participar(['quantidade_cotas' => 2]);
        Cota::factory()->for($this->bolao)->for($participante)->create(['valor' => 20]);
        Cota::factory()->for($this->bolao)->for($participante)->create(['valor' => 50, 'concurso' => 3099]);
        PagamentoPendente::factory()->for($participante)->create(['valor' => 10]);

        $this->assertSame("Bia, sua situação no concurso 3100:\nCotas: 2 (R$ 50,00)\nPago: R$ 20,00\nEsperando confirmação: R$ 10,00\nFalta: R$ 30,00", $this->enviar('/saldo'));
    }

    public function test_jogos_lista_so_os_ativos_do_concurso(): void
    {
        $this->assertStringContainsString('Ainda não há jogos', $this->enviar('/jogos'));

        Jogo::factory()->for($this->bolao)->create(['numeros' => '01, 02, 03, 04, 05, 06', 'concurso' => 3100]);
        Jogo::factory()->for($this->bolao)->create(['numeros' => '11, 12, 13, 14, 15, 16', 'concurso' => 3100, 'ativo' => false]);
        Jogo::factory()->for($this->bolao)->create(['numeros' => '21, 22, 23, 24, 25, 26', 'concurso' => 3099]);

        $this->assertSame("Jogos do bolão para o concurso 3100:\n1) 01, 02, 03, 04, 05, 06", $this->enviar('/jogos'));
    }

    public function test_ajuda_e_comando_desconhecido(): void
    {
        $this->assertStringContainsString('Comandos do bolão Firma', $this->enviar('/ajuda'));
        $this->assertStringContainsString('/ajuda', $this->enviar('/xyz'));
    }

    /**
     * @param  array<string, mixed>  $atributos
     */
    private function participar(array $atributos = []): Participante
    {
        return Participante::factory()->for($this->bolao)->create(['nome' => 'Bia', 'telefone' => self::TELEFONE, ...$atributos]);
    }

    private function enviar(string $texto, string $grupo = self::GRUPO, string $telefone = self::TELEFONE, ?string $mensagem = null): ?string
    {
        return $this->postJson('/api/bot/mensagens', [
            'mensagem_id' => $mensagem ?? fake()->uuid(),
            'grupo_id' => $grupo,
            'telefone' => $telefone,
            'nome' => 'Bia',
            'texto' => $texto,
        ], ['X-Bot-Token' => 'segredo'])->assertOk()->json('resposta');
    }
}
