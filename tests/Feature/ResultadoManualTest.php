<?php

namespace Tests\Feature;

use App\Enums\Modalidade;
use App\Models\Bolao;
use App\Models\Jogo;
use App\Models\ResultadoLoteria;
use App\Models\ResultadoManual;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class ResultadoManualTest extends TestCase
{
    use LazilyRefreshDatabase;

    private Bolao $bolao;

    private string $url;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bolao = Bolao::factory()->create();
        $this->url = "/api/boloes/{$this->bolao->id}";
        Sanctum::actingAs($this->bolao->user);
    }

    public function test_confere_os_jogos_com_o_resultado_informado_e_permite_corrigir(): void
    {
        Jogo::factory()->for($this->bolao)->create();

        $this->putJson("{$this->url}/concurso/resultado", ['concurso' => 3000, 'dezenas' => '60, 2, 11, 23, 34, 1'])->assertNoContent();
        $this->getJson($this->url)->assertJson(['resultado_atual' => ['manual' => true, 'concurso' => 3000, 'dezenas' => ['01', '02', '11', '23', '34', '60']]]);
        $this->getJson("{$this->url}/jogos")->assertJsonPath('0.conferencia.0.pontos', 4)->assertJsonPath('0.conferencia.0.premiado', true);

        $this->putJson("{$this->url}/concurso/resultado", ['concurso' => 3000, 'dezenas' => '2, 11, 23, 34, 45, 59'])->assertNoContent();
        $this->getJson("{$this->url}/jogos")->assertJsonPath('0.conferencia.0.pontos', 6);
        $this->assertDatabaseCount('resultados_manuais', 1);
    }

    public function test_vale_so_para_o_bolao_e_nao_entra_nos_resultados_oficiais(): void
    {
        $outro = Bolao::factory()->for($this->bolao->user)->create();

        $this->putJson("{$this->url}/concurso/resultado", ['concurso' => 3000, 'dezenas' => '1,2,3,4,5,6'])->assertNoContent();

        $this->getJson("/api/boloes/{$outro->id}")->assertJsonPath('resultado_atual', null);
        $this->assertDatabaseEmpty('resultados_loteria');
    }

    public function test_o_resultado_oficial_substitui_o_informado(): void
    {
        ResultadoManual::factory()->for($this->bolao)->create(['dezenas' => ['01', '02', '03', '04', '05', '06']]);
        ResultadoLoteria::factory()->create(['concurso' => 3000]);

        $this->getJson($this->url)->assertJsonPath('resultado_atual.manual', false)->assertJsonPath('resultado_atual.dezenas.0', '28');
        $this->putJson("{$this->url}/concurso/resultado", ['concurso' => 3000, 'dezenas' => '1,2,3,4,5,6'])->assertConflict();
    }

    public function test_apaga_o_resultado_informado(): void
    {
        ResultadoManual::factory()->for($this->bolao)->create();
        $anterior = ResultadoManual::factory()->for($this->bolao)->create(['concurso' => 2999]);

        $this->deleteJson("{$this->url}/concurso/resultado")->assertNoContent();

        $this->getJson($this->url)->assertJsonPath('resultado_atual', null);
        $this->assertModelExists($anterior);
    }

    public function test_continua_no_historico_depois_de_encerrar(): void
    {
        ResultadoManual::factory()->for($this->bolao)->create();

        $this->postJson("{$this->url}/concurso/encerrar", ['concurso' => 3000, 'proximo_concurso' => 3001])->assertOk();

        $this->getJson("{$this->url}/concursos")->assertJsonPath('0.resultado.manual', true);
        $this->getJson($this->url)->assertJsonPath('resultado_atual', null);
    }

    #[TestWith(['1,2,3,4,5', 'O resultado deve ter 6 números diferentes.'])]
    #[TestWith(['1,2,3,4,5,5', 'O resultado deve ter 6 números diferentes.'])]
    #[TestWith(['1,2,3,4,5,61', 'Os números devem estar entre 1 e 60.'])]
    #[TestWith(['um,2,3,4,5,6', 'Informe apenas números separados por vírgula.'])]
    public function test_recusa_resultado_invalido(string $dezenas, string $mensagem): void
    {
        $this->putJson("{$this->url}/concurso/resultado", ['concurso' => 3000, 'dezenas' => $dezenas])
            ->assertUnprocessable()->assertJsonPath('message', $mensagem);
    }

    public function test_recusa_quando_o_concurso_do_bolao_mudou(): void
    {
        $this->putJson("{$this->url}/concurso/resultado", ['concurso' => 2999, 'dezenas' => '1,2,3,4,5,6'])->assertConflict();
    }

    public function test_dupla_sena_exige_os_dois_sorteios(): void
    {
        $this->bolao->update(['modalidade' => Modalidade::DuplaSena]);
        $dados = ['concurso' => 3000, 'dezenas' => '1,2,3,4,5,6'];

        $this->putJson("{$this->url}/concurso/resultado", $dados)->assertJsonValidationErrors('dezenas_segundo_sorteio');
        $this->putJson("{$this->url}/concurso/resultado", [...$dados, 'dezenas_segundo_sorteio' => '7,8,9,10,11,12'])->assertNoContent();
        $this->getJson($this->url)->assertJsonPath('resultado_atual.dezenas_segundo_sorteio.0', '07');
    }

    public function test_modalidade_sem_dezenas_simples_nao_aceita_resultado_manual(): void
    {
        $this->bolao->update(['modalidade' => Modalidade::SuperSete]);

        $this->putJson("{$this->url}/concurso/resultado", ['concurso' => 3000, 'dezenas' => '1,2,3,4,5,6,7'])->assertUnprocessable();
    }

    public function test_bolao_de_outro_usuario_responde_404(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->putJson("{$this->url}/concurso/resultado", ['concurso' => 3000, 'dezenas' => '1,2,3,4,5,6'])->assertNotFound();
        $this->deleteJson("{$this->url}/concurso/resultado")->assertNotFound();
    }
}
