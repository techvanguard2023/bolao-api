<?php

use App\Http\Controllers\Api\AcessoParticipanteController;
use App\Http\Controllers\Api\ApostaController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BolaoController;
use App\Http\Controllers\Api\BotController;
use App\Http\Controllers\Api\ConcursoController;
use App\Http\Controllers\Api\ConexaoWhatsappController;
use App\Http\Controllers\Api\CotaController;
use App\Http\Controllers\Api\EstatisticaController;
use App\Http\Controllers\Api\JogoController;
use App\Http\Controllers\Api\LinkParticipanteController;
use App\Http\Controllers\Api\PagamentoPendenteController;
use App\Http\Controllers\Api\ParticipanteController;
use App\Http\Controllers\Api\RelatorioController;
use App\Http\Controllers\Api\ResultadoLoteriaController;
use App\Http\Controllers\Api\VotacaoController;
use App\Http\Controllers\Api\WhatsappController;
use App\Http\Middleware\AutenticarBot;
use Illuminate\Support\Facades\Route;

Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:register');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');

Route::post('/bot/mensagens', [BotController::class, 'mensagem'])->middleware([AutenticarBot::class, 'throttle:300,1']);

Route::middleware('throttle:acesso')->where(['acesso' => '[A-Za-z0-9]{40}'])->group(function (): void {
    Route::get('/acesso/{acesso}', [AcessoParticipanteController::class, 'show']);
    Route::post('/acesso/{acesso}/conferir', [AcessoParticipanteController::class, 'conferir']);
    Route::put('/acesso/{acesso}/voto', [AcessoParticipanteController::class, 'votar']);
});

Route::middleware('auth:sanctum')->group(function (): void {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);

    Route::apiResource('boloes', BolaoController::class)->parameters(['boloes' => 'bolao']);

    Route::get('/boloes/{bolao}/participantes', [ParticipanteController::class, 'index']);
    Route::post('/boloes/{bolao}/participantes', [ParticipanteController::class, 'store']);
    Route::put('/participantes/{participante}', [ParticipanteController::class, 'update']);
    Route::delete('/participantes/{participante}', [ParticipanteController::class, 'destroy']);
    Route::get('/participantes/{participante}/saldo', [ParticipanteController::class, 'saldo']);
    Route::post('/participantes/{participante}/link', [LinkParticipanteController::class, 'store']);
    Route::put('/participantes/{participante}/link', [LinkParticipanteController::class, 'update']);

    Route::post('/boloes/{bolao}/participantes/importar', [WhatsappController::class, 'importar']);
    Route::delete('/boloes/{bolao}/whatsapp', [WhatsappController::class, 'desvincular']);
    Route::middleware('throttle:whatsapp')->group(function (): void {
        Route::get('/whatsapp', [ConexaoWhatsappController::class, 'show']);
        Route::post('/whatsapp/conectar', [ConexaoWhatsappController::class, 'conectar']);
        Route::delete('/whatsapp', [ConexaoWhatsappController::class, 'desconectar']);
        Route::get('/whatsapp/grupos', [WhatsappController::class, 'grupos']);
        Route::put('/boloes/{bolao}/whatsapp', [WhatsappController::class, 'vincular']);
        Route::get('/boloes/{bolao}/whatsapp/membros', [WhatsappController::class, 'membros']);
    });

    Route::get('/boloes/{bolao}/cotas', [CotaController::class, 'index']);
    Route::post('/boloes/{bolao}/cotas', [CotaController::class, 'store']);
    Route::put('/cotas/{cota}', [CotaController::class, 'update']);
    Route::delete('/cotas/{cota}', [CotaController::class, 'destroy']);

    Route::get('/boloes/{bolao}/pagamentos-pendentes', [PagamentoPendenteController::class, 'index']);
    Route::post('/pagamentos-pendentes/{pagamento_pendente}/confirmar', [PagamentoPendenteController::class, 'confirmar']);
    Route::delete('/pagamentos-pendentes/{pagamento_pendente}', [PagamentoPendenteController::class, 'recusar']);

    Route::get('/boloes/{bolao}/jogos', [JogoController::class, 'index']);
    Route::post('/boloes/{bolao}/jogos', [JogoController::class, 'store']);
    Route::post('/boloes/{bolao}/jogos/gerar', [JogoController::class, 'gerar']);
    Route::post('/boloes/{bolao}/jogos/marcar-feitos', [JogoController::class, 'marcarFeitos']);
    Route::put('/jogos/{jogo}', [JogoController::class, 'update']);
    Route::delete('/jogos/{jogo}', [JogoController::class, 'destroy']);

    Route::get('/boloes/{bolao}/votacao', [VotacaoController::class, 'show']);
    Route::post('/boloes/{bolao}/votacao', [VotacaoController::class, 'store']);
    Route::put('/boloes/{bolao}/votacao', [VotacaoController::class, 'update']);
    Route::delete('/boloes/{bolao}/votacao', [VotacaoController::class, 'destroy']);
    Route::post('/boloes/{bolao}/votacao/encerrar', [VotacaoController::class, 'encerrar']);
    Route::post('/boloes/{bolao}/votacao/avisar', [VotacaoController::class, 'avisar'])->middleware('throttle:whatsapp');
    Route::post('/boloes/{bolao}/votacao/sugestao', [VotacaoController::class, 'sugerir']);

    Route::get('/boloes/{bolao}/concursos', [ConcursoController::class, 'index']);
    Route::put('/boloes/{bolao}/concurso', [ConcursoController::class, 'definir']);
    Route::post('/boloes/{bolao}/concurso/conferir', [ConcursoController::class, 'conferir'])->middleware('throttle:20,1');
    Route::put('/boloes/{bolao}/concurso/resultado', [ConcursoController::class, 'informarResultado']);
    Route::delete('/boloes/{bolao}/concurso/resultado', [ConcursoController::class, 'apagarResultado']);
    Route::post('/boloes/{bolao}/concurso/encerrar', [ConcursoController::class, 'encerrar']);

    Route::get('/boloes/{bolao}/pdf/{relatorio}', RelatorioController::class)->middleware('throttle:30,1');

    Route::get('/loterias/{modalidade}/apostas', [ApostaController::class, 'index']);
    Route::get('/loterias/{modalidade}/estatisticas', [EstatisticaController::class, 'show']);
    Route::get('/loterias/{modalidade}/resultado', [ResultadoLoteriaController::class, 'show']);
    Route::post('/loterias/{modalidade}/resultado/atualizar', [ResultadoLoteriaController::class, 'atualizar'])
        ->middleware('throttle:10,1');
});
