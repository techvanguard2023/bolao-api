<?php

namespace Tests\Feature;

use App\Enums\Modalidade;
use App\Models\Bolao;
use App\Models\Cota;
use App\Models\Jogo;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class JogoTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_cria_jogo_com_numeros_padronizados(): void
    {
        $bolao = Bolao::factory()->create();
        Sanctum::actingAs($bolao->user);

        $this->postJson("/api/boloes/{$bolao->id}/jogos", ['numeros' => '59 2, 11,23;34 - 45'])
            ->assertCreated()
            ->assertJson(['bolao_id' => $bolao->id, 'numeros' => '02, 11, 23, 34, 45, 59', 'ativo' => true, 'concurso' => 3000, 'conferencia' => null]);
        $this->getJson("/api/boloes/{$bolao->id}/jogos")->assertOk()->assertJsonCount(1);
    }

    #[DataProvider('jogosInvalidos')]
    public function test_recusa_jogo_invalido(Modalidade $modalidade, string $numeros, string $mensagem): void
    {
        $bolao = Bolao::factory()->create(['modalidade' => $modalidade]);
        Sanctum::actingAs($bolao->user);

        $this->postJson("/api/boloes/{$bolao->id}/jogos", ['numeros' => $numeros])
            ->assertUnprocessable()
            ->assertJsonPath('message', $mensagem);
    }

    /**
     * @return array<string, array{Modalidade, string, string}>
     */
    public static function jogosInvalidos(): array
    {
        return [
            'texto' => [Modalidade::MegaSena, 'um, dois', 'Informe apenas números separados por vírgula.'],
            'repetido' => [Modalidade::MegaSena, '1, 01, 3, 4, 5, 6', 'O jogo tem números repetidos.'],
            'fora do volante' => [Modalidade::MegaSena, '1, 2, 3, 4, 5, 61', 'Os números devem estar entre 1 e 60.'],
            'poucos números' => [Modalidade::MegaSena, '1, 2, 3, 4, 5', 'O jogo deve ter de 6 a 20 números.'],
            'quantidade fixa' => [Modalidade::Timemania, '1, 2, 3', 'O jogo deve ter 10 números.'],
        ];
    }

    public function test_super_sete_aceita_colunas_repetidas_e_mantem_a_ordem(): void
    {
        $bolao = Bolao::factory()->create(['modalidade' => Modalidade::SuperSete]);
        Sanctum::actingAs($bolao->user);

        $this->postJson("/api/boloes/{$bolao->id}/jogos", ['numeros' => '7, 0, 7, 3, 1, 9, 2'])
            ->assertCreated()
            ->assertJsonPath('numeros', '7, 0, 7, 3, 1, 9, 2');
    }

    public function test_atualiza_e_remove_jogo(): void
    {
        $jogo = Jogo::factory()->create();
        Sanctum::actingAs($jogo->bolao->user);

        $this->putJson("/api/jogos/{$jogo->id}", ['ativo' => false])->assertOk()->assertJson(['ativo' => false, 'numeros' => $jogo->numeros]);
        $this->putJson("/api/jogos/{$jogo->id}", ['numeros' => '6,5,4,3,2,1'])->assertOk()->assertJsonPath('numeros', '01, 02, 03, 04, 05, 06');
        $this->deleteJson("/api/jogos/{$jogo->id}")->assertNoContent();

        $this->assertModelMissing($jogo);
    }

    public function test_marca_jogo_como_feito_e_desconta_do_saldo(): void
    {
        $bolao = Bolao::factory()->create(['saldo_anterior' => 10.5]);
        Cota::factory()->for($bolao)->create(['valor' => 50]);
        Cota::factory()->for($bolao)->create(['valor' => 99, 'concurso' => 2999]);
        Jogo::factory()->for($bolao)->create(['valor_pago' => 77, 'concurso' => 2999]);
        $jogo = Jogo::factory()->for($bolao)->create();
        Sanctum::actingAs($bolao->user);
        $url = "/api/boloes/{$bolao->id}";

        $this->getJson($url)->assertJson(['total_arrecadado' => 50, 'saldo_anterior' => 10.5, 'total_gasto' => 0, 'saldo' => 60.5]);

        $this->putJson("/api/jogos/{$jogo->id}", ['valor_pago' => 6.1])->assertOk()->assertJson(['valor' => 6, 'valor_pago' => 6.1]);
        $this->getJson($url)->assertJson(['total_gasto' => 6.1, 'saldo' => 54.4]);
        $this->getJson('/api/boloes')->assertJsonPath('data.0.saldo', 54.4);

        $this->deleteJson("/api/jogos/{$jogo->id}")->assertConflict()->assertJsonPath('message', 'Este jogo já foi feito. Desfaça a marcação antes de remover.');

        $this->putJson("/api/jogos/{$jogo->id}", ['valor_pago' => null])->assertOk()->assertJsonPath('valor_pago', null);
        $this->getJson($url)->assertJson(['total_gasto' => 0, 'saldo' => 60.5]);
        $this->deleteJson("/api/jogos/{$jogo->id}")->assertNoContent();
    }

    public function test_recusa_valor_pago_invalido(): void
    {
        $jogo = Jogo::factory()->create();
        Sanctum::actingAs($jogo->bolao->user);

        foreach ([0, -5, 1.234, 'seis'] as $valor) {
            $this->putJson("/api/jogos/{$jogo->id}", ['valor_pago' => $valor])->assertJsonValidationErrors('valor_pago');
        }
    }

    public function test_marca_todos_os_jogos_ativos_como_feitos(): void
    {
        $bolao = Bolao::factory()->create();
        Jogo::factory()->for($bolao)->create();
        Jogo::factory()->for($bolao)->create(['numeros' => '01, 02, 03, 04, 05, 06, 07']);
        Jogo::factory()->for($bolao)->create(['valor_pago' => 5]);
        Jogo::factory()->for($bolao)->create(['ativo' => false]);
        $encerrado = Jogo::factory()->for($bolao)->create(['concurso' => 2999]);
        Sanctum::actingAs($bolao->user);

        $jogos = $this->postJson("/api/boloes/{$bolao->id}/jogos/marcar-feitos")->assertOk()->assertJsonCount(4)->json();

        $this->assertEquals([6, 42, 5, null], array_column($jogos, 'valor_pago'));
        $this->assertNull($encerrado->refresh()->valor_pago);
    }

    public function test_marcar_todos_ignora_jogos_sem_preco_conhecido(): void
    {
        $bolao = Bolao::factory()->create(['modalidade' => Modalidade::SuperSete]);
        $jogo = Jogo::factory()->for($bolao)->create(['numeros' => '7, 0, 7, 3, 1, 9, 2']);
        Sanctum::actingAs($bolao->user);

        $this->postJson("/api/boloes/{$bolao->id}/jogos/marcar-feitos")->assertOk()->assertJsonPath('0.valor_pago', null);
        $this->putJson("/api/jogos/{$jogo->id}", ['valor_pago' => 3])->assertOk()->assertJsonPath('valor_pago', 3);
    }

    public function test_jogo_de_outro_usuario_responde_404(): void
    {
        $jogo = Jogo::factory()->create();
        Sanctum::actingAs(User::factory()->create());

        $this->putJson("/api/jogos/{$jogo->id}", ['ativo' => false])->assertNotFound();
        $this->deleteJson("/api/jogos/{$jogo->id}")->assertNotFound();
        $this->assertModelExists($jogo);
    }
}
