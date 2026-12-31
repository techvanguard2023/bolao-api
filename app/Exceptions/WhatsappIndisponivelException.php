<?php

namespace App\Exceptions;

use Exception;
use Illuminate\Http\JsonResponse;
use Throwable;

class WhatsappIndisponivelException extends Exception
{
    public function __construct(string $message, private int $status = 424, ?Throwable $previous = null)
    {
        parent::__construct($message, previous: $previous);
    }

    public static function semConexao(): self
    {
        return new self('Conecte o seu WhatsApp para ver os grupos.', 409);
    }

    /**
     * Render the exception as an HTTP response.
     */
    public function render(): JsonResponse
    {
        return response()->json(['message' => $this->getMessage()], $this->status);
    }
}
