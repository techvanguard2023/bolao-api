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

class ApostaTest extends TestCase
{
    use LazilyRefreshDatabase;

    /**
     * Valores publicados pela Caixa para o menor e o maior jogo de cada modalidade.
     */
    #[DataProvider('tabelaDaCaixa')]
    public function test_lista_o_valor_por_quantidade_de_numeros(string $modalidade, array $menor, array $maior, int $opcoes): void
    {
        Sanctum::actingAs(User::factory()->create());

        $apostas = $this->getJson("/api/loterias/{$modalidade}/apostas")->assertOk()->assertJsonCount($opcoes)->json();

        $this->assertEquals(['quantidade_numeros' => $menor[0], 'valor' => $menor[1]], $apostas[0]);
        $this->assertEquals(['quantidade_numeros' => $maior[0], 'valor' => $maior[1]], end($apostas));
    }

    /**
     * @return array<string, array{string, array{int, float}, array{int, float}, int}>
     */
    public static function tabelaDaCaixa(): array
    {
        return [
            'mega-sena' => ['megasena', [6, 6.0], [20, 232560.0], 15],
            'lotofácil' => ['lotofacil', [15, 3.5], [20, 54264.0], 6],
            'quina' => ['quina', [5, 3.0], [15, 9009.0], 11],
            'lotomania' => ['lotomania', [50, 3.0], [50, 3.0], 1],
            'dupla sena' => ['duplasena', [6, 3.0], [15, 15015.0], 10],
            'timemania' => ['timemania', [10, 3.5], [10, 3.5], 1],
            'dia de sorte' => ['diadesorte', [7, 2.5], [15, 16087.5], 9],
        ];
    }

    public function test_modalidade_sem_dezenas_simples_nao_tem_apostas(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/loterias/supersete/apostas')->assertOk()->assertExactJson([]);
    }

    public function test_gera_jogos_validos_e_diferentes_com_o_valor(): void
    {
        $bolao = Bolao::factory()->create();
        Sanctum::actingAs($bolao->user);

        $jogos = $this->postJson("/api/boloes/{$bolao->id}/jogos/gerar", ['quantidade_numeros' => 7, 'quantidade_jogos' => 50])
            ->assertCreated()
            ->assertJsonCount(50)
            ->assertJsonPath('0.valor', 42)
            ->json();

        $this->assertDatabaseCount('jogos', 50);
        $this->assertCount(50, array_unique(array_column($jogos, 'numeros')));

        foreach ($jogos as $jogo) {
            $dezenas = array_map(intval(...), explode(', ', $jogo['numeros']));
            $ordenadas = $dezenas;
            sort($ordenadas);
            $this->assertCount(7, array_unique($dezenas));
            $this->assertSame($ordenadas, $dezenas);
            $this->assertGreaterThanOrEqual(1, min($dezenas));
            $this->assertLessThanOrEqual(60, max($dezenas));
        }
    }

    public function test_recusa_quantidades_fora_do_limite(): void
    {
        $bolao = Bolao::factory()->create();
        Sanctum::actingAs($bolao->user);

        $this->postJson("/api/boloes/{$bolao->id}/jogos/gerar", ['quantidade_numeros' => 21, 'quantidade_jogos' => 51])
            ->assertJsonValidationErrors([
                'quantidade_numeros' => 'O campo quantidade de números deve estar entre 6 e 20.',
                'quantidade_jogos' => 'O campo quantidade de jogos deve estar entre 1 e 50.',
            ]);
        $this->assertDatabaseEmpty('jogos');
    }

    public function test_recusa_gerar_em_modalidade_sem_dezenas_simples(): void
    {
        $bolao = Bolao::factory()->create(['modalidade' => Modalidade::Federal]);
        Sanctum::actingAs($bolao->user);

        $this->postJson("/api/boloes/{$bolao->id}/jogos/gerar", ['quantidade_numeros' => 6, 'quantidade_jogos' => 1])
            ->assertJsonPath('message', 'A geração automática não está disponível para esta modalidade.');
    }

    public function test_nao_gera_jogo_em_bolao_de_outro_usuario(): void
    {
        $bolao = Bolao::factory()->create();
        Sanctum::actingAs(User::factory()->create());

        $this->postJson("/api/boloes/{$bolao->id}/jogos/gerar", ['quantidade_numeros' => 6, 'quantidade_jogos' => 1])->assertNotFound();
        $this->assertDatabaseEmpty('jogos');
    }

    public function test_listagem_de_jogos_traz_o_valor_sem_consulta_por_jogo(): void
    {
        $bolao = Bolao::factory()->create();
        Jogo::factory(3)->for($bolao)->create();
        Sanctum::actingAs($bolao->user);

        $this->expectsDatabaseQueryCount(3);

        $this->getJson("/api/boloes/{$bolao->id}/jogos")->assertOk()->assertJsonPath('2.valor', 6);
    }
}
