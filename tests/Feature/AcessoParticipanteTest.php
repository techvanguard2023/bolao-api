<?php

namespace Tests\Feature;

use App\Models\Bolao;
use App\Models\ConcursoEncerrado;
use App\Models\Cota;
use App\Models\Jogo;
use App\Models\Participante;
use App\Models\ResultadoLoteria;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AcessoParticipanteTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_organizador_cria_o_link_uma_vez_e_pode_trocar(): void
    {
        $participante = Participante::factory()->create();
        Sanctum::actingAs($participante->bolao->user);

        $token = $this->postJson("/api/participantes/{$participante->id}/link")->assertOk()->json('token');
        $this->assertSame(40, strlen($token));
        $this->postJson("/api/participantes/{$participante->id}/link")->assertExactJson(['token' => $token]);

        $novo = $this->putJson("/api/participantes/{$participante->id}/link")->assertOk()->json('token');
        $this->assertNotSame($token, $novo);
        $this->getJson("/api/acesso/{$token}")->assertNotFound();
        $this->getJson("/api/acesso/{$novo}")->assertOk();
    }

    public function test_so_o_dono_do_bolao_cria_o_link(): void
    {
        $participante = Participante::factory()->create();

        $this->postJson("/api/participantes/{$participante->id}/link")->assertUnauthorized();
        Sanctum::actingAs(User::factory()->create());
        $this->postJson("/api/participantes/{$participante->id}/link")->assertNotFound();
        $this->putJson("/api/participantes/{$participante->id}/link")->assertNotFound();
    }

    public function test_participante_inativo_nao_tem_acesso(): void
    {
        $participante = Participante::factory()->create();
        $token = $participante->trocarTokenDeAcesso();
        $participante->update(['ativo' => false]);

        $this->getJson("/api/acesso/{$token}")->assertNotFound();
        $this->postJson("/api/acesso/{$token}/conferir")->assertNotFound();

        Sanctum::actingAs($participante->bolao->user);
        $this->postJson("/api/participantes/{$participante->id}/link")->assertConflict();
    }

    public function test_mostra_o_bolao_sem_expor_os_outros_participantes(): void
    {
        $bolao = Bolao::factory()->create();
        $ana = Participante::factory()->for($bolao)->create(['nome' => 'Ana', 'quantidade_cotas' => 2, 'telefone' => '5511911112222']);
        $outro = Participante::factory()->for($bolao)->create(['nome' => 'Outra Pessoa', 'telefone' => '5511933334444']);
        Cota::factory()->for($bolao)->for($ana)->create(['valor' => 30]);
        Cota::factory()->for($bolao)->for($outro)->create(['valor' => 17]);
        ResultadoLoteria::factory()->create(['concurso' => 3000, 'dezenas' => ['02', '11', '23', '34', '01', '03']]);
        $feito = Jogo::factory()->for($bolao)->create(['valor_pago' => 6]);
        Jogo::factory()->for($bolao)->create(['ativo' => false]);
        $antigo = Jogo::factory()->for($bolao)->create(['concurso' => 2999]);
        ConcursoEncerrado::factory()->for($bolao)->create(['participantes' => [['nome' => 'Outra Pessoa', 'quantidade_cotas' => 1, 'valor_devido' => 25, 'total_pago' => 0]]]);

        $resposta = $this->getJson('/api/acesso/'.$ana->trocarTokenDeAcesso())
            ->assertOk()
            ->assertJsonPath('participante', ['nome' => 'Ana', 'quantidade_cotas' => 2, 'valor_devido' => 50, 'total_pago' => 30, 'falta' => 20])
            ->assertJsonPath('bolao.resultado_atual.concurso', 3000)
            ->assertJsonCount(1, 'jogos')
            ->assertJsonPath('jogos.0.id', $feito->id)
            ->assertJsonPath('jogos.0.conferencia.0.pontos', 4)
            ->assertJsonPath('historico.0.concurso', 2999)
            ->assertJsonPath('historico.0.jogos.0.id', $antigo->id);

        foreach (['Outra Pessoa', '5511933334444', '5511911112222', 'token'] as $segredo) {
            $this->assertStringNotContainsString($segredo, $resposta->getContent());
        }
    }

    public function test_conferir_consulta_a_caixa_uma_vez_por_minuto(): void
    {
        Http::fake(['*' => Http::response(status: 500)]);
        $participante = Participante::factory()->create();
        $token = $participante->trocarTokenDeAcesso();

        $this->postJson("/api/acesso/{$token}/conferir");
        $consultas = Http::recorded()->count();
        $this->assertGreaterThan(0, $consultas);

        $this->postJson("/api/acesso/{$token}/conferir")->assertOk()->assertExactJson(['sorteado' => false]);
        $this->assertCount($consultas, Http::recorded());

        ResultadoLoteria::factory()->create(['concurso' => 3000]);
        $this->postJson("/api/acesso/{$token}/conferir")->assertExactJson(['sorteado' => true]);
    }

    public function test_consultas_nao_crescem_com_o_historico(): void
    {
        $contar = function (int $quantidade): int {
            $participante = Participante::factory()->create();
            $token = $participante->trocarTokenDeAcesso();

            foreach (range(1, $quantidade) as $indice) {
                ConcursoEncerrado::factory()->for($participante->bolao)->create(['concurso' => 3000 - $indice]);
                Jogo::factory()->count(2)->for($participante->bolao)->create(['concurso' => 3000 - $indice]);
            }

            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->getJson("/api/acesso/{$token}")->assertOk();

            return count(DB::getQueryLog());
        };

        $this->assertSame($contar(2), $contar(5));
    }
}
