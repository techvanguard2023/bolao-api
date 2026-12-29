<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\MensagemBotRequest;
use App\Models\Bolao;
use App\Services\BotBolao;

class BotController extends Controller
{
    /**
     * Recebe uma mensagem do grupo e devolve o texto a enviar, ou null quando não há o que responder.
     *
     * @return array{resposta: ?string}
     */
    public function mensagem(MensagemBotRequest $request, BotBolao $bot): array
    {
        $bolao = Bolao::where('ativo', true)->firstWhere('whatsapp_group_id', $request->validated('grupo_id'));

        return ['resposta' => $bolao === null ? null : $bot->responder(
            $bolao,
            $request->validated('telefone'),
            $request->validated('nome'),
            $request->validated('texto'),
            $request->validated('mensagem_id'),
        )];
    }
}
