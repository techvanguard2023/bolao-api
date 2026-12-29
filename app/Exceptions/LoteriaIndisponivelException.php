<?php

namespace App\Exceptions;

use Exception;
use Illuminate\Http\JsonResponse;

class LoteriaIndisponivelException extends Exception
{
    /**
     * Render the exception as an HTTP response.
     */
    public function render(): JsonResponse
    {
        return response()->json([
            'message' => 'O serviço de resultados da Caixa está indisponível para esta modalidade. Tente novamente mais tarde.',
        ], 502);
    }
}
