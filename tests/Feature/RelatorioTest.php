<?php

namespace Tests\Feature;

use App\Enums\Relatorio;
use App\Models\Bolao;
use App\Models\ConcursoEncerrado;
use App\Models\Cota;
use App\Models\Jogo;
use App\Models\Participante;
use App\Models\ResultadoLoteria;
use App\Services\RelatorioPdf;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class RelatorioTest extends TestCase
{
    use LazilyRefreshDatabase;

    private Bolao $bolao;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bolao = Bolao::factory()->create(['nome' => 'Bolão da Família']);
        Sanctum::actingAs($this->bolao->user);
    }

    #[TestWith(['historico', 'historico-bolao-da-familia.pdf'])]
    #[TestWith(['jogos', 'jogos-bolao-da-familia-concurso-3000.pdf'])]
    #[TestWith(['pagamentos', 'pagamentos-bolao-da-familia-concurso-3000.pdf'])]
    #[TestWith(['participantes', 'participantes-bolao-da-familia-concurso-3000.pdf'])]
    public function test_baixa_o_pdf_mesmo_com_o_bolao_vazio(string $relatorio, string $arquivo): void
    {
        $resposta = $this->get("/api/boloes/{$this->bolao->id}/pdf/{$relatorio}")
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertDownload($arquivo);

        $this->assertStringStartsWith('%PDF-', $resposta->getContent());
    }

    public function test_recusa_relatorio_desconhecido_e_bolao_de_outro_usuario(): void
    {
        $this->getJson("/api/boloes/{$this->bolao->id}/pdf/outro")->assertNotFound();
        $this->getJson('/api/boloes/'.Bolao::factory()->create()->id.'/pdf/jogos')->assertNotFound();
    }

    public function test_jogos_traz_so_os_feitos_do_concurso_atual(): void
    {
        ResultadoLoteria::factory()->create(['concurso' => 3000, 'dezenas' => ['01', '02', '03', '04', '05', '06']]);
        Jogo::factory()->for($this->bolao)->create(['numeros' => '01, 02, 03, 04, 50, 60', 'valor_pago' => 6]);
        Jogo::factory()->for($this->bolao)->create(['numeros' => '10, 20, 30, 40, 41, 42']);
        Jogo::factory()->for($this->bolao)->create(['numeros' => '11, 21, 31, 43, 44, 45', 'valor_pago' => 6, 'concurso' => 2999]);

        $texto = $this->textoDo(Relatorio::Jogos);

        $this->assertStringContainsString('1 jogo premiado! Maior pontuação: 4 pontos.', $texto);
        $this->assertStringContainsString('1 jogo ainda não foi apostado', $texto);
        $this->assertStringContainsString('R$ 6,00', $texto);
        $this->assertStringNotContainsString('41', $texto);
        $this->assertStringNotContainsString('44', $texto);
    }

    public function test_pagamentos_mostra_quem_falta_e_cada_pagamento(): void
    {
        $ana = Participante::factory()->for($this->bolao)->create(['nome' => 'Ana', 'quantidade_cotas' => 2]);
        Participante::factory()->for($this->bolao)->create(['nome' => 'Inativo sem pagar', 'ativo' => false]);
        Cota::factory()->for($this->bolao)->for($ana)->create(['valor' => 30, 'data_pagamento' => Carbon::parse('2026-12-20 01:00', 'UTC')]);
        Cota::factory()->for($this->bolao)->create(['valor' => 10]);

        $texto = $this->textoDo(Relatorio::Pagamentos);

        $this->assertStringContainsString('Falta R$ 20,00', $texto);
        $this->assertStringContainsString('19/12/2026', $texto);
        $this->assertStringContainsString('Participante removido', $texto);
        $this->assertStringContainsString('R$ 40,00', $texto);
        $this->assertStringNotContainsString('Inativo sem pagar', $texto);
    }

    public function test_participantes_nao_expoe_o_telefone(): void
    {
        $quitado = Participante::factory()->for($this->bolao)->create(['nome' => 'Ana <b>', 'telefone' => '5511987654321']);
        Participante::factory()->for($this->bolao)->create(['nome' => 'Bruno', 'ativo' => false]);
        Cota::factory()->for($this->bolao)->for($quitado)->create();

        $texto = $this->textoDo(Relatorio::Participantes);

        $this->assertMatchesRegularExpression('/Ana <b>\s+1\s+Quitado\s+2\s+Bruno\s+1\s+Inativo/', $texto);
        $this->assertStringNotContainsString('987654321', $texto);
    }

    public function test_historico_traz_dinheiro_jogos_e_participantes_de_cada_concurso(): void
    {
        ConcursoEncerrado::factory()->for($this->bolao)->create([
            'total_arrecadado' => 50,
            'total_gasto' => 42,
            'participantes' => [['nome' => 'Ana', 'quantidade_cotas' => 2, 'valor_devido' => 50, 'total_pago' => 50]],
        ]);
        Jogo::factory()->for($this->bolao)->create(['concurso' => 2999, 'valor_pago' => 42]);

        $texto = $this->textoDo(Relatorio::Historico);

        $this->assertMatchesRegularExpression('/Concurso 2999.*Sobrou\s*R\$ 8,00.*Resultado ainda não disponível.*02\s*11\s*23.*Ana \(2 cotas\): pagou R\$ 50,00\s/su', $texto);
    }

    /**
     * Texto da página que vira PDF: dentro do arquivo ele fica comprimido.
     */
    private function textoDo(Relatorio $relatorio): string
    {
        $html = app(RelatorioPdf::class)->html($this->bolao, $relatorio);

        return html_entity_decode(strip_tags(preg_replace('/<style>.*<\/style>/s', '', $html)));
    }
}
