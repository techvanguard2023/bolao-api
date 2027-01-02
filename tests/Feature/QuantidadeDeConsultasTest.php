<?php

namespace Tests\Feature;

use App\Models\Bolao;
use App\Models\ConcursoEncerrado;
use App\Models\Cota;
use App\Models\Jogo;
use App\Models\PagamentoPendente;
use App\Models\Participante;
use App\Models\ResultadoLoteria;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class QuantidadeDeConsultasTest extends TestCase
{
    use LazilyRefreshDatabase;

    #[TestWith(['GET', '/api/boloes'])]
    #[TestWith(['GET', '/api/boloes/{id}'])]
    #[TestWith(['GET', '/api/boloes/{id}/participantes'])]
    #[TestWith(['GET', '/api/boloes/{id}/cotas'])]
    #[TestWith(['GET', '/api/boloes/{id}/pagamentos-pendentes'])]
    #[TestWith(['GET', '/api/boloes/{id}/jogos'])]
    #[TestWith(['GET', '/api/boloes/{id}/votacao'])]
    #[TestWith(['GET', '/api/boloes/{id}/concursos'])]
    #[TestWith(['GET', '/api/boloes/{id}/pdf/historico'])]
    #[TestWith(['GET', '/api/boloes/{id}/pdf/jogos'])]
    #[TestWith(['GET', '/api/boloes/{id}/pdf/pagamentos'])]
    #[TestWith(['GET', '/api/boloes/{id}/pdf/participantes'])]
    #[TestWith(['POST', '/api/boloes/{id}/concurso/conferir'])]
    #[TestWith(['GET', '/api/loterias/megasena/estatisticas'])]
    public function test_consultas_nao_crescem_com_a_quantidade_de_registros(string $metodo, string $rota): void
    {
        Http::preventStrayRequests();

        $this->assertSame($this->contarConsultas($metodo, $rota, 2), $this->contarConsultas($metodo, $rota, 5));
    }

    private function contarConsultas(string $metodo, string $rota, int $quantidade): int
    {
        ResultadoLoteria::query()->delete();
        $usuario = User::factory()->create();
        $bolao = Bolao::factory()->for($usuario)->create(['concurso_atual' => 3000]);
        Bolao::factory()->count($quantidade)->for($usuario)->create();
        ResultadoLoteria::factory()->create(['concurso' => 3000]);
        Jogo::factory()->count($quantidade)->for($bolao)->create();

        foreach (range(1, $quantidade) as $indice) {
            $participante = Participante::factory()->for($bolao)->create();
            Cota::factory()->for($bolao)->for($participante)->create();
            PagamentoPendente::factory()->for($participante)->create();
            ResultadoLoteria::factory()->create(['concurso' => 3000 - $indice]);
            ConcursoEncerrado::factory()->for($bolao)->create(['concurso' => 3000 - $indice]);
            Jogo::factory()->count(2)->for($bolao)->create(['concurso' => 3000 - $indice]);
        }

        Sanctum::actingAs($usuario);
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->json($metodo, str_replace('{id}', (string) $bolao->id, $rota))->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    }
}
