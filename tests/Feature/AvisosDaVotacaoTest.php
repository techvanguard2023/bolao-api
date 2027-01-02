<?php

namespace Tests\Feature;

use App\Models\Bolao;
use App\Models\Participante;
use App\Models\ResultadoLoteria;
use App\Models\User;
use App\Models\Votacao;
use App\Models\Voto;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AvisosDaVotacaoTest extends TestCase
{
    use LazilyRefreshDatabase;

    private const string GRUPO = '120363000000000001@g.us';

    private Bolao $bolao;

    private string $url;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.waha' => ['url' => 'https://waha.test', 'key' => 'chave']]);
        Http::preventStrayRequests();
        $this->travelTo('2027-01-02 12:00:00');

        $dono = User::factory()->create();
        $dono->forceFill(['whatsapp_sessao' => 'minha'])->save();
        $this->bolao = Bolao::factory()->for($dono)->create(['nome' => 'Firma', 'whatsapp_group_id' => self::GRUPO]);
        $this->url = "/api/boloes/{$this->bolao->id}/votacao";
        Participante::factory()->for($this->bolao)->create(['nome' => 'Ana']);
        Sanctum::actingAs($dono);
    }

    public function test_avisa_o_grupo_ao_abrir(): void
    {
        $this->simularEnvio();

        $this->abrir(['avisar_grupo' => true])->assertCreated()->assertJson(['abertura_avisada_em' => '2027-01-02T12:00:00.000000Z', 'erro_do_aviso' => null]);

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => $request['session'] === 'minha' && $request['chatId'] === self::GRUPO
            && str_contains($request['text'], 'Votação aberta: Firma')
            && str_contains($request['text'], 'concurso 3000. Cada um marca 6 números, até domingo, 03/01 às 18:00.'));
    }

    public function test_nao_avisa_sem_pedir_nem_sem_grupo(): void
    {
        Http::fake();
        $this->abrir()->assertCreated()->assertJson(['avisar_grupo' => false]);
        $this->deleteJson($this->url)->assertNoContent();

        $this->bolao->update(['whatsapp_group_id' => null]);
        $this->abrir(['avisar_grupo' => true])->assertCreated();
        $this->postJson("{$this->url}/avisar")->assertConflict();

        Http::assertNothingSent();
    }

    public function test_falha_no_envio_nao_impede_a_votacao_e_da_para_avisar_de_novo(): void
    {
        Http::fake(['waha.test/api/sendText' => Http::sequence()->push([], 500)->push([], 422)->push(['id' => '1'], 201)->push(['id' => '2'], 201)]);

        $this->abrir(['avisar_grupo' => true])->assertCreated()
            ->assertJson(['aberta' => true, 'abertura_avisada_em' => null, 'erro_do_aviso' => 'O servidor do WhatsApp respondeu com erro (HTTP 500).']);
        $this->postJson("{$this->url}/avisar")->assertOk()->assertJson(['erro_do_aviso' => 'O seu WhatsApp não está conectado. Conecte na página WhatsApp.']);
        $this->postJson("{$this->url}/avisar")->assertOk()->assertJson(['erro_do_aviso' => null, 'lembrete_em' => null]);
        $this->postJson("{$this->url}/avisar")->assertOk()->assertJson(['lembrete_em' => '2027-01-02T12:00:00.000000Z']);
    }

    public function test_sem_conexao_do_organizador_guarda_o_erro(): void
    {
        Http::fake();
        $this->bolao->user->forceFill(['whatsapp_sessao' => null])->save();

        $this->abrir(['avisar_grupo' => true])->assertCreated()->assertJson(['erro_do_aviso' => 'O seu WhatsApp não está conectado. Conecte na página WhatsApp.']);
        Http::assertNothingSent();
    }

    public function test_reabrir_avisa_de_novo_e_mudar_o_prazo_so_libera_o_lembrete(): void
    {
        $this->simularEnvio();
        $votacao = $this->votacao(['encerra_em' => now()->addHour(), 'lembrete_em' => now()]);

        $this->putJson($this->url, ['quantidade_numeros' => 6, 'encerra_em' => '2027-01-04T18:00:00-03:00'])->assertOk()->assertJson(['lembrete_em' => null, 'avisar_grupo' => true]);
        Http::assertNothingSent();

        $votacao->refresh()->update(['encerra_em' => now()->subMinute()]);
        $this->putJson($this->url, ['quantidade_numeros' => 6, 'encerra_em' => '2027-01-04T18:00:00-03:00'])->assertOk();
        Http::assertSentCount(1);
    }

    public function test_lembra_uma_vez_quando_o_prazo_esta_perto(): void
    {
        $this->simularEnvio();
        $votacao = $this->votacao(['encerra_em' => now()->addHours(3)]);
        Participante::factory()->for($this->bolao)->create();
        Voto::factory()->for($votacao)->create();

        $this->artisan('votacoes:lembrar')->assertSuccessful();
        Http::assertNothingSent();

        $this->travel(61)->minutes();
        $this->artisan('votacoes:lembrar')->assertSuccessful();
        $this->artisan('votacoes:lembrar')->assertSuccessful();

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => str_contains($request['text'], 'até hoje às 12:00. Faltam 2 pessoas.') && ! str_contains($request['text'], 'Ana'));
    }

    public function test_lembrete_que_falhou_nao_se_repete(): void
    {
        Http::fake(['waha.test/api/sendText' => Http::response([], 500)]);
        $votacao = $this->votacao();

        $this->artisan('votacoes:lembrar')->assertSuccessful();
        $this->artisan('votacoes:lembrar')->assertSuccessful();

        Http::assertSentCount(1);
        $this->assertNotNull($votacao->refresh()->erro_do_aviso);
    }

    /**
     * @param  callable(self, Votacao): mixed  $mudar
     */
    #[DataProvider('situacoesSemLembrete')]
    public function test_nao_lembra_quando_nao_deve(callable $mudar): void
    {
        Http::fake();
        $mudar($this, $this->votacao());

        $this->artisan('votacoes:lembrar')->assertSuccessful();

        Http::assertNothingSent();
    }

    /**
     * @return array<string, array{callable(self, Votacao): mixed}>
     */
    public static function situacoesSemLembrete(): array
    {
        return [
            'sem avisos' => [fn (self $teste, Votacao $votacao) => $votacao->update(['avisar_grupo' => false])],
            'prazo vencido' => [fn (self $teste, Votacao $votacao) => $votacao->update(['encerra_em' => now()->subMinute()])],
            'abertura recente' => [fn (self $teste, Votacao $votacao) => $votacao->update(['abertura_avisada_em' => now()->subHour()])],
            'todos votaram' => [fn (self $teste, Votacao $votacao) => Voto::factory()->for($votacao)->for($teste->bolao->participantes()->sole())->create()],
            'bolão inativo' => [fn (self $teste) => $teste->bolao->update(['ativo' => false])],
            'sem grupo' => [fn (self $teste) => $teste->bolao->update(['whatsapp_group_id' => null])],
            'outro concurso' => [fn (self $teste) => $teste->bolao->update(['concurso_atual' => 3001])],
            'já sorteado' => [fn () => ResultadoLoteria::factory()->create(['concurso' => 3000])],
        ];
    }

    private function simularEnvio(): void
    {
        Http::fake(['waha.test/api/sendText' => Http::response(['id' => '1'], 201)]);
    }

    /**
     * @param  array<string, mixed>  $dados
     */
    private function abrir(array $dados = []): TestResponse
    {
        return $this->postJson($this->url, ['quantidade_numeros' => 6, 'encerra_em' => '2027-01-03T18:00:00-03:00', ...$dados]);
    }

    /**
     * Uma votação avisada ontem e que termina em uma hora.
     *
     * @param  array<string, mixed>  $dados
     */
    private function votacao(array $dados = []): Votacao
    {
        return Votacao::factory()->for($this->bolao)->create(['avisar_grupo' => true, 'abertura_avisada_em' => now()->subDay(), 'encerra_em' => now()->addHour(), ...$dados]);
    }
}
