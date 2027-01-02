<?php

namespace Tests\Feature;

use App\Enums\Modalidade;
use App\Models\Bolao;
use App\Models\Participante;
use App\Models\ResultadoLoteria;
use App\Models\User;
use App\Models\Votacao;
use App\Models\Voto;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class VotacaoTest extends TestCase
{
    use LazilyRefreshDatabase;

    private Bolao $bolao;

    private string $url;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bolao = Bolao::factory()->create();
        $this->url = "/api/boloes/{$this->bolao->id}/votacao";
        Sanctum::actingAs($this->bolao->user);
    }

    public function test_abre_a_votacao_com_prazo_e_mostra_quem_falta(): void
    {
        $this->getJson($this->url)->assertOk()->assertExactJson(['votacao' => null]);
        Participante::factory()->for($this->bolao)->create(['nome' => 'Ana']);
        Participante::factory()->for($this->bolao)->create(['ativo' => false]);
        $this->travelTo('2027-01-02 12:00:00');

        $this->postJson($this->url, ['quantidade_numeros' => 6, 'encerra_em' => '2027-01-03T12:00:00-03:00'])->assertCreated();

        $this->getJson($this->url)->assertExactJson(['votacao' => [
            'concurso' => 3000, 'quantidade_numeros' => 6, 'encerra_em' => '2027-01-03T15:00:00.000000Z', 'aberta' => true,
            'votos' => 0, 'participantes' => 1, 'faltam' => ['Ana'], 'numeros' => [],
            'avisar_grupo' => false, 'abertura_avisada_em' => null, 'lembrete_em' => null, 'erro_do_aviso' => null,
        ]]);
        $this->postJson($this->url, ['quantidade_numeros' => 6, 'encerra_em' => '2027-01-03T12:00:00-03:00'])->assertConflict();
    }

    #[TestWith([['quantidade_numeros' => 6, 'encerra_em' => '2020-01-01T12:00:00-03:00'], 'encerra_em'])]
    #[TestWith([['quantidade_numeros' => 21, 'encerra_em' => 'tomorrow'], 'quantidade_numeros'])]
    #[TestWith([['quantidade_numeros' => 0, 'encerra_em' => 'tomorrow'], 'quantidade_numeros'])]
    public function test_recusa_votacao_invalida(array $dados, string $campo): void
    {
        $this->postJson($this->url, $dados)->assertUnprocessable()->assertJsonValidationErrors($campo);
    }

    public function test_nao_abre_sem_volante_nem_depois_do_sorteio(): void
    {
        $federal = Bolao::factory()->for($this->bolao->user)->create(['modalidade' => Modalidade::Federal]);
        $dados = ['quantidade_numeros' => 6, 'encerra_em' => now()->addDay()->toIso8601String()];

        $this->postJson("/api/boloes/{$federal->id}/votacao", $dados)->assertUnprocessable();
        ResultadoLoteria::factory()->create(['concurso' => 3000]);
        $this->postJson($this->url, $dados)->assertConflict();
    }

    public function test_participante_vota_e_muda_o_voto_pelo_link(): void
    {
        $votacao = Votacao::factory()->for($this->bolao)->create();
        $ana = Participante::factory()->for($this->bolao)->create();
        $link = '/api/acesso/'.$ana->trocarTokenDeAcesso();

        $this->getJson($link)->assertJsonPath('votacao.aberta', true)->assertJsonPath('votacao.meus_numeros', null)->assertJsonPath('votacao.numeros', null);
        $this->putJson("{$link}/voto", ['numeros' => '6, 5, 4, 3, 2, 1'])->assertNoContent();
        $this->putJson("{$link}/voto", ['numeros' => '60, 5, 4, 3, 2, 1'])->assertNoContent();

        $this->getJson($link)->assertJsonPath('votacao.meus_numeros', ['01', '02', '03', '04', '05', '60']);
        $this->assertDatabaseCount('votos', 1);
        $this->getJson($this->url)->assertJsonPath('votacao.votos', 1)->assertJsonPath('votacao.faltam', []);

        $this->postJson("{$this->url}/encerrar")->assertOk()->assertJsonPath('aberta', false);
        $this->putJson("{$link}/voto", ['numeros' => '1, 2, 3, 4, 5, 6'])->assertConflict();
        $this->getJson($link)->assertJsonPath('votacao.aberta', false)->assertJsonPath('votacao.numeros.0', ['numero' => '01', 'votos' => 1]);
        $this->assertSame(['01', '02', '03', '04', '05', '60'], $votacao->votos()->sole()->numeros);
    }

    #[TestWith(['1, 2, 3, 4, 5'])]
    #[TestWith(['1, 2, 3, 4, 5, 5'])]
    #[TestWith(['1, 2, 3, 4, 5, 61'])]
    #[TestWith(['1, 2, 3, 4, 5, x'])]
    public function test_recusa_voto_invalido(string $numeros): void
    {
        Votacao::factory()->for($this->bolao)->create();
        $token = Participante::factory()->for($this->bolao)->create()->trocarTokenDeAcesso();

        $this->putJson("/api/acesso/{$token}/voto", ['numeros' => $numeros])->assertUnprocessable();
    }

    public function test_nao_vota_sem_votacao_nem_depois_do_sorteio(): void
    {
        $token = Participante::factory()->for($this->bolao)->create()->trocarTokenDeAcesso();
        $this->putJson("/api/acesso/{$token}/voto", ['numeros' => '1, 2, 3, 4, 5, 6'])->assertConflict();

        Votacao::factory()->for($this->bolao)->create();
        ResultadoLoteria::factory()->create(['concurso' => 3000]);
        $this->putJson("/api/acesso/{$token}/voto", ['numeros' => '1, 2, 3, 4, 5, 6'])->assertConflict();
    }

    public function test_monta_o_jogo_com_os_mais_votados_e_sorteia_o_empate(): void
    {
        $votacao = Votacao::factory()->for($this->bolao)->create(['encerra_em' => now()->subMinute()]);
        Voto::factory()->for($votacao)->create(['numeros' => ['01', '02', '03', '04', '05', '06']]);
        Voto::factory()->for($votacao)->create(['numeros' => ['01', '02', '03', '04', '05', '60']]);
        Voto::factory()->for($votacao)->for(Participante::factory()->for($this->bolao)->create(['ativo' => false]))->create(['numeros' => ['50', '51', '52', '53', '54', '55']]);

        $seis = $this->postJson("{$this->url}/sugestao", ['quantidade_numeros' => 6])->assertOk()->json();
        $this->assertContains($seis, [
            ['numeros' => '01, 02, 03, 04, 05, 06', 'sorteados' => ['06']],
            ['numeros' => '01, 02, 03, 04, 05, 60', 'sorteados' => ['60']],
        ]);

        $this->postJson("{$this->url}/sugestao", ['quantidade_numeros' => 7])->assertExactJson(['numeros' => '01, 02, 03, 04, 05, 06, 60', 'sorteados' => []]);

        $nove = $this->postJson("{$this->url}/sugestao", ['quantidade_numeros' => 9])->json();
        $this->assertCount(9, array_unique(explode(', ', $nove['numeros'])));
        $this->assertCount(2, $nove['sorteados']);
        $this->assertDatabaseEmpty('jogos');
    }

    public function test_so_monta_o_jogo_com_a_votacao_encerrada_e_com_votos(): void
    {
        $votacao = Votacao::factory()->for($this->bolao)->create();
        $this->postJson("{$this->url}/sugestao", ['quantidade_numeros' => 6])->assertConflict();

        $votacao->update(['encerra_em' => now()->subMinute()]);
        $this->postJson("{$this->url}/sugestao", ['quantidade_numeros' => 6])->assertConflict();
        $this->postJson("{$this->url}/sugestao", ['quantidade_numeros' => 5])->assertUnprocessable();
    }

    public function test_muda_o_prazo_e_so_troca_a_quantidade_sem_votos(): void
    {
        $votacao = Votacao::factory()->for($this->bolao)->create(['encerra_em' => now()->subMinute()]);
        $prazo = now()->addDays(2)->toIso8601String();

        $this->putJson($this->url, ['quantidade_numeros' => 8, 'encerra_em' => $prazo])->assertOk()->assertJson(['aberta' => true, 'quantidade_numeros' => 8]);
        Voto::factory()->for($votacao)->create();
        $this->putJson($this->url, ['quantidade_numeros' => 6, 'encerra_em' => $prazo])->assertConflict();
        $this->putJson($this->url, ['quantidade_numeros' => 8, 'encerra_em' => $prazo])->assertOk();

        $this->deleteJson($this->url)->assertNoContent();
        $this->assertDatabaseEmpty('votos');
        $this->deleteJson($this->url)->assertNotFound();
    }

    public function test_a_votacao_acompanha_a_correcao_do_concurso_e_some_com_a_troca_de_loteria(): void
    {
        Votacao::factory()->for($this->bolao)->create();

        $this->putJson("/api/boloes/{$this->bolao->id}/concurso", ['concurso' => 3005])->assertOk();
        $this->getJson($this->url)->assertJsonPath('votacao.concurso', 3005);

        ResultadoLoteria::factory()->create(['modalidade' => Modalidade::Quina, 'concurso' => 7000, 'numero_concurso_proximo' => 7001]);
        $this->putJson("/api/boloes/{$this->bolao->id}", ['modalidade' => 'quina'])->assertOk();
        $this->assertDatabaseEmpty('votacoes');
    }

    public function test_outro_usuario_nao_ve_a_votacao(): void
    {
        Votacao::factory()->for($this->bolao)->create();
        Sanctum::actingAs(User::factory()->create());

        $this->getJson($this->url)->assertNotFound();
        $this->deleteJson($this->url)->assertNotFound();
    }
}
