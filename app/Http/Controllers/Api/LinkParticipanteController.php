<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Participante;

/**
 * Link pessoal que o organizador manda para o participante ver o bolão sem conta.
 */
class LinkParticipanteController extends Controller
{
    /**
     * Devolve o link atual, criando um na primeira vez.
     *
     * @return array{token: string}
     */
    public function store(Participante $participante): array
    {
        $this->recusarInativo($participante);

        return ['token' => $participante->token_acesso ?? $participante->trocarTokenDeAcesso()];
    }

    /**
     * Cria outro link; o anterior para de funcionar na hora.
     *
     * @return array{token: string}
     */
    public function update(Participante $participante): array
    {
        $this->recusarInativo($participante);

        return ['token' => $participante->trocarTokenDeAcesso()];
    }

    private function recusarInativo(Participante $participante): void
    {
        abort_unless($participante->ativo, 409, 'Ative o participante para usar o link dele.');
    }
}
