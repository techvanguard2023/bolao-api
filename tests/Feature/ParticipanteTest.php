<?php

namespace Tests\Feature;

use App\Models\Bolao;
use App\Models\Cota;
use App\Models\Participante;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ParticipanteTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_cria_e_lista_participantes_com_telefone_so_em_digitos(): void
    {
        $bolao = Bolao::factory()->create();
        Sanctum::actingAs($bolao->user);

        $criado = $this->postJson("/api/boloes/{$bolao->id}/participantes", ['nome' => 'Ana', 'telefone' => '(11) 98888-7777'])
            ->assertCreated()
            ->assertJson(['bolao_id' => $bolao->id, 'nome' => 'Ana', 'telefone' => '11988887777', 'quantidade_cotas' => 1, 'ativo' => true]);

        $this->getJson("/api/boloes/{$bolao->id}/participantes")->assertOk()->assertExactJson([$criado->json()]);
    }

    public function test_telefone_e_opcional_e_pode_faltar_em_varios(): void
    {
        $bolao = Bolao::factory()->create();
        Sanctum::actingAs($bolao->user);

        $this->postJson("/api/boloes/{$bolao->id}/participantes", ['nome' => 'Ana', 'telefone' => null])->assertCreated();
        $this->postJson("/api/boloes/{$bolao->id}/participantes", ['nome' => 'Bia', 'telefone' => null])->assertCreated();
    }

    public function test_telefone_nao_repete_no_mesmo_bolao(): void
    {
        $existente = Participante::factory()->create(['telefone' => '11988887777']);
        $outro = Participante::factory()->for($existente->bolao)->create();
        Sanctum::actingAs($existente->bolao->user);
        $mensagem = 'Já existe um participante com este telefone no bolão.';

        $this->postJson("/api/boloes/{$existente->bolao_id}/participantes", ['nome' => 'Bia', 'telefone' => '11 98888-7777'])
            ->assertJsonValidationErrors(['telefone' => $mensagem]);
        $this->putJson("/api/participantes/{$outro->id}", ['telefone' => '11988887777'])
            ->assertJsonValidationErrors(['telefone' => $mensagem]);
        $this->putJson("/api/participantes/{$existente->id}", ['telefone' => '11988887777'])->assertOk();
    }

    public function test_atualiza_situacao_do_participante(): void
    {
        $participante = Participante::factory()->create();
        Sanctum::actingAs($participante->bolao->user);

        $this->putJson("/api/participantes/{$participante->id}", ['ativo' => false])
            ->assertOk()
            ->assertJson(['nome' => $participante->nome, 'ativo' => false]);
    }

    public function test_remover_participante_preserva_os_pagamentos(): void
    {
        $participante = Participante::factory()->create();
        $cota = Cota::factory()->for($participante->bolao)->for($participante)->create();
        Sanctum::actingAs($participante->bolao->user);

        $this->deleteJson("/api/participantes/{$participante->id}")->assertNoContent();

        $this->assertModelMissing($participante);
        $this->assertDatabaseHas('cotas', ['id' => $cota->id, 'participante_id' => null]);
    }

    public function test_saldo_soma_so_os_pagamentos_do_participante(): void
    {
        $participante = Participante::factory()->create();
        Cota::factory()->for($participante->bolao)->for($participante)->create(['valor' => 10.10]);
        Cota::factory()->for($participante->bolao)->for($participante)->create(['valor' => 5.20]);
        Cota::factory()->for($participante->bolao)->create(['valor' => 100]);
        Sanctum::actingAs($participante->bolao->user);

        $this->getJson("/api/participantes/{$participante->id}/saldo")
            ->assertOk()
            ->assertExactJson(['total_pago' => 15.3, 'cota_base' => 25, 'quantidade_cotas' => 1, 'valor_devido' => 25, 'falta' => 9.7]);
    }

    public function test_define_a_quantidade_de_cotas_e_recalcula_o_que_falta(): void
    {
        $participante = Participante::factory()->create();
        Cota::factory()->for($participante->bolao)->for($participante)->create(['valor' => 30]);
        Sanctum::actingAs($participante->bolao->user);

        $this->putJson("/api/participantes/{$participante->id}", ['quantidade_cotas' => 3])
            ->assertOk()
            ->assertJson(['nome' => $participante->nome, 'quantidade_cotas' => 3]);

        $this->getJson("/api/participantes/{$participante->id}/saldo")
            ->assertJson(['quantidade_cotas' => 3, 'valor_devido' => 75, 'falta' => 45]);
    }

    public function test_recusa_quantidade_de_cotas_invalida(): void
    {
        $participante = Participante::factory()->create();
        Sanctum::actingAs($participante->bolao->user);

        foreach ([0, 1001, 1.5, null] as $quantidade) {
            $this->putJson("/api/participantes/{$participante->id}", ['quantidade_cotas' => $quantidade])
                ->assertJsonValidationErrors('quantidade_cotas');
        }

        $this->assertSame(1, $participante->refresh()->quantidade_cotas);
    }

    public function test_falta_nao_fica_negativa(): void
    {
        $participante = Participante::factory()->create();
        Cota::factory()->for($participante->bolao)->for($participante)->create(['valor' => 40]);
        Sanctum::actingAs($participante->bolao->user);

        $this->getJson("/api/participantes/{$participante->id}/saldo")->assertJsonPath('falta', 0);
    }

    public function test_participante_de_outro_usuario_responde_404(): void
    {
        $participante = Participante::factory()->create();
        Sanctum::actingAs(User::factory()->create());

        $this->putJson("/api/participantes/{$participante->id}", ['nome' => 'Invadido'])->assertNotFound();
        $this->deleteJson("/api/participantes/{$participante->id}")->assertNotFound();
        $this->getJson("/api/participantes/{$participante->id}/saldo")->assertNotFound();
        $this->assertModelExists($participante);
    }
}
