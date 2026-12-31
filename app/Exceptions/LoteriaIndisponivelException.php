<?php

namespace App\Exceptions;

use Exception;
use Illuminate\Http\JsonResponse;

class LoteriaIndisponivelException extends Exception
{
    /**
     * Usa 424, e não 502, porque o proxy do servidor troca as respostas 502 por uma página de erro própria.
     */
    public function render(): JsonResponse
    {
        return response()->json([
            'message' => 'O serviço de resultados da Caixa está indisponível para esta modalidade. Tente novamente mais tarde.',
        ], 424);
    }
}
