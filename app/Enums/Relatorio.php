<?php

namespace App\Enums;

/**
 * Relatórios do bolão que podem ser baixados em PDF. O valor é também o nome da view.
 */
enum Relatorio: string
{
    case Historico = 'historico';
    case Jogos = 'jogos';
    case Pagamentos = 'pagamentos';
    case Participantes = 'participantes';

    public function titulo(): string
    {
        return match ($this) {
            self::Historico => 'Histórico do bolão',
            self::Jogos => 'Jogos feitos',
            self::Pagamentos => 'Cotas e pagamentos',
            self::Participantes => 'Participantes',
        };
    }
}
