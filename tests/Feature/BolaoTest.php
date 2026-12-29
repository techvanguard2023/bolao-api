<?php

namespace Tests\Feature;

use App\Models\Bolao;
use App\Models\Cota;
use App\Models\Jogo;
use App\Models\Participante;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class BolaoTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake(['*' => Http::response(null, 500)]);
    }

    public function test_lista_paginada_traz_so_os_boloes_do_usuario(): void
    {
        $bolao = Bolao::factory()->create();
        Bolao::factory()->create();
        Sanctum::actingAs($bolao->user);

        $this->getJson('/api/boloes')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $bolao->id)
            ->assertJsonPath('meta.total', 1)
            ->assertJsonStructure(['meta' => ['current_page', 'last_page', 'per_page', 'total']]);
    }

    public function test_cria_bolao_no_formato_do_front(): void
    {
        $user = Sanctum::actingAs(User::factory()->create());

        $response = $this->postJson('/api/boloes', [
            'nome' => 'Bolão do escritório',
            'modalidade' => 'megasena',
            'cota_base' => 25.5,
            'criar_grupo_whatsapp' => false,
            'whatsapp_group_name' => '',
        ]);

        $response->assertCreated()->assertJson([
            'nome' => 'Bolão do escritório',
            'modalidade' => 'megasena',
            'ativo' => true,
            'cota_base' => 25.5,
            'total_arrecadado' => 0,
            'whatsapp_group_id' => null,
        ]);
        $this->assertDatabaseHas('boloes', ['id' => $response->json('id'), 'user_id' => $user->id, 'cota_base' => 25.5]);
    }

    public function test_resume_o_total_arrecadado_e_quem_ja_pagou(): void
    {
        $bolao = Bolao::factory()->create();
        [$ana, $bia] = Participante::factory(3)->for($bolao)->create();
        Cota::factory(2)->for($bolao)->for($ana)->create(['valor' => 10.10]);
        Cota::factory()->for($bolao)->for($bia)->create(['valor' => 25]);
        Cota::factory()->for($bolao)->create(['valor' => 5]);
        Cota::factory()->create(['valor' => 999]);
        $semPagamento = Bolao::factory()->for($bolao->user)->create();
        Sanctum::actingAs($bolao->user);
        $resumo = ['total_arrecadado' => 50.2, 'participantes_count' => 3, 'pagantes_count' => 2];

        $this->getJson("/api/boloes/{$bolao->id}")->assertOk()->assertJson($resumo);
        $this->getJson('/api/boloes')->assertOk()->assertJson(['data' => [
            ['id' => $semPagamento->id, 'total_arrecadado' => 0, 'participantes_count' => 0, 'pagantes_count' => 0],
            ['id' => $bolao->id, ...$resumo],
        ]]);
    }

    public function test_recusa_criacao_automatica_de_grupo(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/boloes', [
            'nome' => 'Bolão',
            'modalidade' => 'megasena',
            'cota_base' => 25,
            'criar_grupo_whatsapp' => true,
            'whatsapp_group_name' => 'Grupo',
        ])->assertUnprocessable()->assertJsonValidationErrors(['criar_grupo_whatsapp' => 'ainda não está disponível']);

        $this->assertDatabaseEmpty('boloes');
    }

    public function test_recusa_dados_invalidos(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/boloes', ['nome' => 'B', 'modalidade' => 'bingo', 'cota_base' => 0])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['nome', 'modalidade', 'cota_base']);
    }

    public function test_atualizacao_parcial_mantem_os_outros_campos(): void
    {
        $bolao = Bolao::factory()->create(['nome' => 'Original']);
        Sanctum::actingAs($bolao->user);

        $this->putJson("/api/boloes/{$bolao->id}", ['ativo' => false])
            ->assertOk()
            ->assertJson(['nome' => 'Original', 'ativo' => false]);
    }

    public function test_modalidade_nao_muda_depois_do_primeiro_jogo(): void
    {
        $bolao = Bolao::factory()->create();
        Sanctum::actingAs($bolao->user);

        $this->putJson("/api/boloes/{$bolao->id}", ['modalidade' => 'quina'])->assertOk();
        Jogo::factory()->for($bolao)->create();
        $this->putJson("/api/boloes/{$bolao->id}", ['modalidade' => 'lotofacil'])->assertJsonValidationErrors('modalidade');
        $this->putJson("/api/boloes/{$bolao->id}", ['modalidade' => 'quina'])->assertOk();
    }

    public function test_remove_bolao(): void
    {
        $bolao = Bolao::factory()->create();
        Sanctum::actingAs($bolao->user);

        $this->deleteJson("/api/boloes/{$bolao->id}")->assertNoContent();

        $this->assertModelMissing($bolao);
    }

    public function test_bolao_de_outro_usuario_responde_404(): void
    {
        $bolao = Bolao::factory()->create();
        Sanctum::actingAs(User::factory()->create());

        $this->getJson("/api/boloes/{$bolao->id}")->assertNotFound()->assertJsonPath('message', 'Registro não encontrado.');
        $this->putJson("/api/boloes/{$bolao->id}", ['nome' => 'Invadido'])->assertNotFound();
        $this->deleteJson("/api/boloes/{$bolao->id}")->assertNotFound();
        $this->assertModelExists($bolao);

        foreach (['participantes', 'cotas', 'jogos'] as $recurso) {
            $this->getJson("/api/boloes/{$bolao->id}/{$recurso}")->assertNotFound();
            $this->postJson("/api/boloes/{$bolao->id}/{$recurso}", [])->assertNotFound();
        }
    }
}
