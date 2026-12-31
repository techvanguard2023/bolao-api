<?php

namespace App\Exceptions;

use Exception;
use Illuminate\Http\JsonResponse;

class DivisaoDeCotasException extends Exception
{
    /**
     * Render the exception as an HTTP response.
     */
    public function render(): JsonResponse
    {
        return response()->json(['message' => $this->getMessage()], 409);
    }
}
