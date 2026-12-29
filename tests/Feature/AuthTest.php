<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_registro_cria_usuario_e_devolve_token_utilizavel(): void
    {
        $response = $this->postJson('/api/register', [
            'name' => 'Ana Souza',
            'email' => 'ana@example.com',
            'password' => 'senha-segura',
            'password_confirmation' => 'senha-segura',
        ]);

        $response->assertCreated()->assertJsonStructure(['user' => ['id', 'name', 'email', 'created_at'], 'token']);
        $this->assertSame(['id', 'name', 'email', 'created_at'], array_keys($response->json('user')));
        $this->withToken($response->json('token'))->getJson('/api/me')
            ->assertOk()
            ->assertJsonPath('user.email', 'ana@example.com');
    }

    public function test_registro_recusa_email_ja_usado(): void
    {
        User::factory()->create(['email' => 'ana@example.com']);

        $this->postJson('/api/register', [
            'name' => 'Ana',
            'email' => 'ana@example.com',
            'password' => 'senha-segura',
            'password_confirmation' => 'senha-segura',
        ])->assertUnprocessable()->assertJsonPath('message', 'Este e-mail já está em uso.');
    }

    public function test_varios_erros_sao_resumidos_em_portugues(): void
    {
        $this->postJson('/api/register', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'email', 'password'])
            ->assertJsonPath('message', 'O campo nome é obrigatório. (e mais 2 erros)');
    }

    public function test_login_devolve_token(): void
    {
        $user = User::factory()->create();

        $this->postJson('/api/login', ['email' => $user->email, 'password' => 'password'])
            ->assertOk()
            ->assertJsonPath('user.id', $user->id)
            ->assertJsonStructure(['token']);
    }

    public function test_login_recusa_senha_errada(): void
    {
        $user = User::factory()->create();

        $this->postJson('/api/login', ['email' => $user->email, 'password' => 'errada'])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'E-mail ou senha incorretos.');
    }

    public function test_login_bloqueia_apos_cinco_tentativas_no_mesmo_email(): void
    {
        foreach (range(1, 5) as $tentativa) {
            $this->postJson('/api/login', ['email' => 'ana@example.com', 'password' => 'errada'])->assertUnprocessable();
        }

        $this->postJson('/api/login', ['email' => 'ana@example.com', 'password' => 'errada'])->assertTooManyRequests();
        $this->postJson('/api/login', ['email' => 'outra@example.com', 'password' => 'errada'])->assertUnprocessable();
    }

    public function test_logout_revoga_apenas_o_token_atual(): void
    {
        $user = User::factory()->create();
        $user->createToken('outro');
        $token = $user->createToken('web')->plainTextToken;

        $this->withToken($token)->postJson('/api/logout')->assertNoContent();

        $this->assertSame(['outro'], $user->tokens()->pluck('name')->all());
    }

    public function test_rotas_protegidas_exigem_token_mesmo_sem_cabecalho_json(): void
    {
        $this->getJson('/api/me')->assertUnauthorized()->assertJsonPath('message', 'Sessão expirada. Faça login novamente.');
        $this->get('/api/boloes/1')->assertUnauthorized();
    }

    public function test_cadastro_fechado_nao_cria_conta(): void
    {
        config(['auth.cadastro_aberto' => false]);

        $this->postJson('/api/register', [
            'name' => 'Ana',
            'email' => 'ana@example.com',
            'password' => 'senha-segura',
            'password_confirmation' => 'senha-segura',
        ])->assertForbidden()->assertJson(['message' => 'O cadastro de novas contas está fechado.']);

        $this->assertDatabaseCount('users', 0);
    }
}
