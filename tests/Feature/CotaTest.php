<?php

namespace Tests\Feature;

use App\Models\Bolao;
use App\Models\Cota;
use App\Models\Participante;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CotaTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_registra_pagamento_e_guarda_a_data_em_utc(): void
    {
        $participante = Participante::factory()->create();
        Sanctum::actingAs($participante->bolao->user);

        $this->postJson("/api/boloes/{$participante->bolao_id}/cotas", [
            'participante_id' => $participante->id,
            'valor' => 12.5,
            'data_pagamento' => '2026-12-28T22:30:00-03:00',
        ])->assertCreated()->assertJson([
            'bolao_id' => $participante->bolao_id,
            'participante_id' => $participante->id,
            'valor' => 12.5,
            'concurso' => 3000,
            'data_pagamento' => '2026-12-29T01:30:00.000000Z',
        ]);

        $this->assertDatabaseHas('cotas', ['valor' => 12.5, 'data_pagamento' => '2026-12-29 01:30:00']);
    }

    public function test_lista_pagamentos_do_mais_novo_para_o_mais_antigo(): void
    {
        $bolao = Bolao::factory()->create();
        [$antiga, $nova] = Cota::factory(2)->for($bolao)->create();
        Cota::factory()->create();
        Sanctum::actingAs($bolao->user);

        $response = $this->getJson("/api/boloes/{$bolao->id}/cotas")->assertOk();

        $this->assertSame([$nova->id, $antiga->id], $response->json('*.id'));
    }

    public function test_recusa_participante_de_outro_bolao(): void
    {
        $bolao = Bolao::factory()->create();
        $deOutroBolao = Participante::factory()->create();
        Sanctum::actingAs($bolao->user);

        $this->postJson("/api/boloes/{$bolao->id}/cotas", ['participante_id' => $deOutroBolao->id, 'valor' => 25])
            ->assertJsonValidationErrors('participante_id');
    }

    public function test_recusa_valor_zero_ou_com_fracao_de_centavo(): void
    {
        $bolao = Bolao::factory()->create();
        Sanctum::actingAs($bolao->user);

        foreach ([0, -5, 1.234] as $valor) {
            $this->postJson("/api/boloes/{$bolao->id}/cotas", ['participante_id' => null, 'valor' => $valor])
                ->assertJsonValidationErrors('valor');
        }
    }

    public function test_corrige_so_o_valor_do_pagamento(): void
    {
        $participante = Participante::factory()->create();
        $cota = Cota::factory()->for($participante->bolao)->for($participante)->create(['valor' => 50]);
        Sanctum::actingAs($participante->bolao->user);

        $this->putJson("/api/cotas/{$cota->id}", ['valor' => 25.5, 'participante_id' => null, 'concurso' => 1])
            ->assertOk()
            ->assertJson(['id' => $cota->id, 'valor' => 25.5, 'participante_id' => $participante->id, 'concurso' => 3000]);
        $this->putJson("/api/cotas/{$cota->id}", ['valor' => 0])->assertJsonValidationErrors('valor');

        $this->getJson("/api/boloes/{$participante->bolao_id}")->assertJsonPath('total_arrecadado', 25.5);
    }

    public function test_exclui_o_pagamento_e_desconta_do_arrecadado(): void
    {
        $bolao = Bolao::factory()->create();
        [$errado, $certo] = Cota::factory(2)->for($bolao)->create();
        Sanctum::actingAs($bolao->user);

        $this->deleteJson("/api/cotas/{$errado->id}")->assertNoContent();

        $this->assertModelMissing($errado);
        $this->assertModelExists($certo);
        $this->getJson("/api/boloes/{$bolao->id}")->assertJsonPath('total_arrecadado', 25);
    }

    public function test_pagamento_de_concurso_encerrado_nao_muda(): void
    {
        $cota = Cota::factory()->create(['concurso' => 2999]);
        Sanctum::actingAs($cota->bolao->user);

        $this->putJson("/api/cotas/{$cota->id}", ['valor' => 1])
            ->assertConflict()
            ->assertJsonPath('message', 'Este pagamento é de um concurso já encerrado.');
        $this->deleteJson("/api/cotas/{$cota->id}")->assertConflict();
        $this->assertModelExists($cota);
    }

    public function test_pagamento_de_outro_usuario_responde_404(): void
    {
        $cota = Cota::factory()->create();
        Sanctum::actingAs(User::factory()->create());

        $this->putJson("/api/cotas/{$cota->id}", ['valor' => 1])->assertNotFound();
        $this->deleteJson("/api/cotas/{$cota->id}")->assertNotFound();
        $this->assertEquals(25, $cota->refresh()->valor);
    }
}
