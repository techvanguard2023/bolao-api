<?php

namespace Tests\Feature;

use App\Models\PagamentoPendente;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PagamentoPendenteTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_lista_e_confirma_no_concurso_atual(): void
    {
        $pagamento = PagamentoPendente::factory()->create(['valor' => 25.5]);
        $pagamento->bolao->update(['concurso_atual' => 3100]);
        Sanctum::actingAs($pagamento->bolao->user);

        $this->getJson("/api/boloes/{$pagamento->bolao_id}/pagamentos-pendentes")->assertOk()->assertJsonCount(1)
            ->assertJson([['id' => $pagamento->id, 'participante_nome' => $pagamento->participante->nome, 'valor' => 25.5]]);

        $this->postJson("/api/pagamentos-pendentes/{$pagamento->id}/confirmar")->assertCreated()
            ->assertJson(['participante_id' => $pagamento->participante_id, 'valor' => 25.5, 'concurso' => 3100]);
        $this->postJson("/api/pagamentos-pendentes/{$pagamento->id}/confirmar")->assertNotFound();

        $this->assertDatabaseCount('cotas', 1);
        $this->assertDatabaseCount('pagamentos_pendentes', 0);
    }

    public function test_recusar_nao_gera_pagamento(): void
    {
        $pagamento = PagamentoPendente::factory()->create();
        Sanctum::actingAs($pagamento->bolao->user);

        $this->deleteJson("/api/pagamentos-pendentes/{$pagamento->id}")->assertNoContent();

        $this->assertDatabaseCount('cotas', 0);
        $this->assertDatabaseCount('pagamentos_pendentes', 0);
    }

    public function test_pagamento_de_bolao_alheio_responde_404(): void
    {
        $pagamento = PagamentoPendente::factory()->create();
        Sanctum::actingAs(User::factory()->create());

        $this->getJson("/api/boloes/{$pagamento->bolao_id}/pagamentos-pendentes")->assertNotFound();
        $this->postJson("/api/pagamentos-pendentes/{$pagamento->id}/confirmar")->assertNotFound();
        $this->deleteJson("/api/pagamentos-pendentes/{$pagamento->id}")->assertNotFound();
        $this->assertDatabaseCount('pagamentos_pendentes', 1);
    }
}
