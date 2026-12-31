<?php

namespace Tests\Feature;

use App\Models\Bolao;
use App\Models\Participante;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class WhatsappTest extends TestCase
{
    use LazilyRefreshDatabase;

    private const string GRUPO = '120363000000000001@g.us';

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.waha' => ['url' => 'https://waha.test', 'key' => 'chave']]);
        Http::preventStrayRequests();
    }

    public function test_lista_os_grupos_e_mostra_os_ja_vinculados(): void
    {
        $bolao = $this->bolaoDoDono(['nome' => 'Firma', 'whatsapp_group_id' => self::GRUPO]);
        Http::fake(['waha.test/api/minha/groups*' => Http::response([
            ['JID' => '120363000000000002@g.us', 'Name' => 'zebra'],
            ['id' => self::GRUPO, 'subject' => 'Bolão'],
            ['id' => ['_serialized' => '120363000000000003@g.us'], 'name' => 'Amigos'],
            ['id' => '5511999999999@c.us', 'name' => 'Não é grupo'],
        ])]);

        $this->getJson('/api/whatsapp/grupos')->assertOk()->assertExactJson([
            ['id' => '120363000000000003@g.us', 'nome' => 'Amigos', 'bolao' => null],
            ['id' => self::GRUPO, 'nome' => 'Bolão', 'bolao' => $bolao->nome],
            ['id' => '120363000000000002@g.us', 'nome' => 'zebra', 'bolao' => null],
        ]);
        Http::assertSent(fn (Request $request): bool => $request->hasHeader('X-Api-Key', 'chave'));
    }

    public function test_vincula_e_desvincula_um_grupo(): void
    {
        $bolao = $this->bolaoDoDono();
        $this->simularGrupos();

        $this->putJson("/api/boloes/{$bolao->id}/whatsapp", ['grupo_id' => self::GRUPO])->assertOk();
        $this->getJson("/api/boloes/{$bolao->id}")->assertJson(['whatsapp_group_id' => self::GRUPO, 'whatsapp_group_name' => 'Bolão']);

        $this->deleteJson("/api/boloes/{$bolao->id}/whatsapp")->assertNoContent();
        $this->getJson("/api/boloes/{$bolao->id}")->assertJson(['whatsapp_group_id' => null, 'whatsapp_group_name' => null]);
    }

    public function test_nao_vincula_grupo_de_outro_bolao_nem_de_que_nao_participa(): void
    {
        $bolao = $this->bolaoDoDono();
        Bolao::factory()->create(['whatsapp_group_id' => self::GRUPO]);
        $this->simularGrupos();

        $this->putJson("/api/boloes/{$bolao->id}/whatsapp", ['grupo_id' => self::GRUPO])
            ->assertJsonValidationErrors(['grupo_id' => 'já está vinculado a outro bolão']);
        $this->putJson("/api/boloes/{$bolao->id}/whatsapp", ['grupo_id' => '999@g.us'])
            ->assertJsonValidationErrors(['grupo_id' => 'não participa']);
    }

    public function test_lista_membros_com_nome_e_marca_quem_ja_participa(): void
    {
        $bolao = $this->bolaoDoDono(['whatsapp_group_id' => self::GRUPO]);
        Participante::factory()->for($bolao)->create(['telefone' => '71988887777']);
        Http::fake([
            'waha.test/api/minha/groups/*/participants/v2' => Http::response([
                ['id' => '111@lid', 'pn' => '557188887777@c.us', 'role' => 'admin'],
                ['id' => '5511977776666@c.us', 'role' => 'participant'],
                ['id' => '222@lid', 'role' => 'participant'],
                ['id' => '5511900000000@c.us', 'role' => 'left'],
            ]),
            'waha.test/api/contacts/all*' => Http::response([['id' => '557188887777@c.us', 'name' => '', 'pushname' => 'Bia']]),
        ]);

        $this->getJson("/api/boloes/{$bolao->id}/whatsapp/membros")->assertOk()->assertExactJson([
            'membros' => [
                ['telefone' => '557188887777', 'nome' => 'Bia', 'ja_participa' => true],
                ['telefone' => '5511977776666', 'nome' => null, 'ja_participa' => false],
            ],
            'sem_telefone' => 1,
        ]);
    }

    public function test_lista_membros_mesmo_sem_os_nomes_dos_contatos(): void
    {
        $bolao = $this->bolaoDoDono(['whatsapp_group_id' => self::GRUPO]);
        Http::fake([
            '*/participants/v2' => Http::response([['id' => '5511977776666@c.us', 'role' => 'participant']]),
            '*/contacts/all*' => Http::response(null, 500),
        ]);

        $this->getJson("/api/boloes/{$bolao->id}/whatsapp/membros")->assertOk()->assertJsonPath('membros.0.nome', null);
    }

    public function test_membros_exigem_grupo_vinculado(): void
    {
        $bolao = $this->bolaoDoDono();

        $this->getJson("/api/boloes/{$bolao->id}/whatsapp/membros")->assertConflict();
    }

    public function test_importa_so_quem_ainda_nao_participa(): void
    {
        $bolao = $this->bolaoDoDono();
        Participante::factory()->for($bolao)->create(['telefone' => '11977776666']);

        $this->postJson("/api/boloes/{$bolao->id}/participantes/importar", ['participantes' => [
            ['nome' => 'Repetido', 'telefone' => '5511977776666'],
            ['nome' => 'Bia', 'telefone' => '557188887777'],
            ['nome' => 'Bia de novo', 'telefone' => '5571988887777'],
        ]])->assertOk()->assertJsonCount(1)->assertJsonPath('0.nome', 'Bia')->assertJsonPath('0.quantidade_cotas', 1);

        $this->assertSame(2, $bolao->participantes()->count());
        $this->postJson("/api/boloes/{$bolao->id}/participantes/importar", ['participantes' => [['nome' => '', 'telefone' => '12']]])
            ->assertJsonValidationErrors(['participantes.0.nome', 'participantes.0.telefone']);
    }

    public function test_sem_whatsapp_conectado_pede_para_conectar(): void
    {
        $bolao = Bolao::factory()->create(['whatsapp_group_id' => self::GRUPO]);
        Sanctum::actingAs($bolao->user);
        Http::fake();

        $this->getJson('/api/whatsapp/grupos')->assertConflict()->assertJson(['message' => 'Conecte o seu WhatsApp para ver os grupos.']);
        $this->getJson("/api/boloes/{$bolao->id}/whatsapp/membros")->assertConflict();
        $this->putJson("/api/boloes/{$bolao->id}/whatsapp", ['grupo_id' => self::GRUPO])->assertConflict();
        Http::assertNothingSent();
    }

    public function test_bolao_de_outro_usuario_responde_404(): void
    {
        $this->bolaoDoDono();
        $outro = Bolao::factory()->create();

        $this->deleteJson("/api/boloes/{$outro->id}/whatsapp")->assertNotFound();
        $this->getJson("/api/boloes/{$outro->id}/whatsapp/membros")->assertNotFound();
        $this->postJson("/api/boloes/{$outro->id}/participantes/importar", [])->assertNotFound();
    }

    #[DataProvider('falhas')]
    public function test_explica_quando_o_whatsapp_falha(int $status, int $esperado, string $mensagem): void
    {
        $this->bolaoDoDono();
        Http::fake(['*' => Http::response(['error' => 'x'], $status)]);

        $this->getJson('/api/whatsapp/grupos')->assertStatus($esperado)->assertJsonPath('message', fn (string $recebida): bool => str_contains($recebida, $mensagem));
    }

    /**
     * @return array<string, array{int, int, string}>
     */
    public static function falhas(): array
    {
        return ['chave errada' => [401, 424, 'recusou a chave'], 'sessão desconectada' => [422, 409, 'Conecte o seu WhatsApp'], 'erro interno' => [500, 424, 'HTTP 500']];
    }

    public function test_avisa_quando_falta_configurar(): void
    {
        config(['services.waha.key' => null]);
        $this->bolaoDoDono();

        $this->getJson('/api/whatsapp/grupos')->assertStatus(424)->assertJsonPath('message', fn (string $mensagem): bool => str_contains($mensagem, 'WAHA_API_KEY'));
    }

    /**
     * @param  array<string, mixed>  $atributos
     */
    private function bolaoDoDono(array $atributos = []): Bolao
    {
        $bolao = Bolao::factory()->for(User::factory()->create(['whatsapp_sessao' => 'minha']))->create($atributos);
        Sanctum::actingAs($bolao->user);

        return $bolao;
    }

    private function simularGrupos(): void
    {
        Http::fake(['waha.test/api/minha/groups*' => Http::response([['id' => self::GRUPO, 'subject' => 'Bolão']])]);
    }
}
