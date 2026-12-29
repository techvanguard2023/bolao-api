<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class ConexaoWhatsappTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.waha' => ['url' => 'https://waha.test', 'key' => 'chave']]);
        Http::preventStrayRequests();
    }

    public function test_quem_nunca_conectou_aparece_desconectado(): void
    {
        $this->entrar(null);
        Http::fake();

        $this->getJson('/api/whatsapp')->assertOk()->assertExactJson(['status' => 'desconectado', 'nome' => null, 'telefone' => null, 'qr_code' => null]);
        Http::assertNothingSent();
    }

    public function test_conectar_cria_uma_sessao_propria_e_devolve_o_qr_code(): void
    {
        $usuario = $this->entrar(null);
        Http::fake([
            'waha.test/api/sessions' => Http::response(['name' => 'x', 'status' => 'STARTING'], 201),
            'waha.test/api/sessions/*' => Http::sequence()->push(['message' => 'não existe'], 404)->push(['status' => 'SCAN_QR_CODE']),
            'waha.test/api/*/auth/qr*' => Http::response(['mimetype' => 'image/png', 'data' => 'QUJD']),
        ]);

        $this->postJson('/api/whatsapp/conectar')->assertOk()->assertJson(['status' => 'aguardando_qr', 'qr_code' => 'data:image/png;base64,QUJD']);

        $sessao = $usuario->refresh()->whatsapp_sessao;
        $this->assertStringStartsWith('bolao-', $sessao);
        Http::assertSent(fn (Request $request): bool => $request->method() === 'POST' && $request['name'] === $sessao && $request->hasHeader('X-Api-Key', 'chave'));
    }

    #[TestWith(['STOPPED', 'start'])]
    #[TestWith(['FAILED', 'restart'])]
    public function test_conectar_religa_a_sessao_que_parou(string $status, string $acao): void
    {
        $this->entrar('minha');
        Http::fake([
            "waha.test/api/sessions/minha/{$acao}" => Http::response(['status' => 'STARTING'], 201),
            'waha.test/api/sessions/minha' => Http::sequence()->push(['status' => $status])->push(['status' => 'STARTING']),
        ]);

        $this->postJson('/api/whatsapp/conectar')->assertOk()->assertJson(['status' => 'iniciando', 'qr_code' => null]);
    }

    public function test_mostra_o_numero_conectado(): void
    {
        $this->entrar('minha');
        Http::fake(['waha.test/api/sessions/minha' => Http::response([
            'status' => 'WORKING',
            'me' => ['id' => '111@lid', 'jid' => '5511988887777:12@s.whatsapp.net', 'pushName' => 'Robson'],
        ])]);

        $this->getJson('/api/whatsapp')->assertExactJson(['status' => 'conectado', 'nome' => 'Robson', 'telefone' => '5511988887777', 'qr_code' => null]);
    }

    #[TestWith([200])]
    #[TestWith([404])]
    public function test_desconectar_apaga_a_sessao(int $status): void
    {
        $usuario = $this->entrar('minha');
        Http::fake(['waha.test/api/sessions/minha' => Http::response(null, $status)]);

        $this->deleteJson('/api/whatsapp')->assertNoContent();

        $this->assertNull($usuario->refresh()->whatsapp_sessao);
        Http::assertSent(fn (Request $request): bool => $request->method() === 'DELETE');
    }

    public function test_mantem_a_sessao_quando_o_servidor_falha_ao_desconectar(): void
    {
        $usuario = $this->entrar('minha');
        Http::fake(['*' => Http::response(null, 500)]);

        $this->deleteJson('/api/whatsapp')->assertStatus(502);

        $this->assertSame('minha', $usuario->refresh()->whatsapp_sessao);
    }

    public function test_cada_usuario_ve_so_a_propria_conexao(): void
    {
        User::factory()->create(['whatsapp_sessao' => 'de-outra-pessoa']);
        $this->entrar('minha');
        Http::fake(['waha.test/api/minha/groups*' => Http::response([])]);

        $this->getJson('/api/whatsapp/grupos')->assertOk()->assertExactJson([]);
    }

    private function entrar(?string $sessao): User
    {
        $usuario = User::factory()->create(['whatsapp_sessao' => $sessao]);
        Sanctum::actingAs($usuario);

        return $usuario;
    }
}
