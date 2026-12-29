<?php

namespace Tests\Feature;

use App\Enums\Modalidade;
use App\Models\Bolao;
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

    public function test_jogo_de_outro_usuario_responde_404(): void
    {
        $jogo = Jogo::factory()->create();
        Sanctum::actingAs(User::factory()->create());

        $this->putJson("/api/jogos/{$jogo->id}", ['ativo' => false])->assertNotFound();
        $this->deleteJson("/api/jogos/{$jogo->id}")->assertNotFound();
        $this->assertModelExists($jogo);
    }
}
