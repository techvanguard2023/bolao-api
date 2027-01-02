<?php

namespace App\Services;

use App\Exceptions\WhatsappIndisponivelException;
use App\Models\Votacao;
use Illuminate\Support\Str;

/**
 * Avisa o grupo do WhatsApp vinculado ao bolão, pela conexão do organizador.
 *
 * Uma falha no envio não atrapalha a votação: ela fica guardada para o organizador ver e avisar de novo.
 */
class AvisosDaVotacao
{
    private const string COMO_VOTAR = 'Vote pelo seu link pessoal. Se você ainda não recebeu o seu, peça ao organizador.';

    public function __construct(private Whatsapp $whatsapp) {}

    public function abertura(Votacao $votacao): void
    {
        $numeros = $votacao->quantidade_numeros === 1 ? '1 número' : "{$votacao->quantidade_numeros} números";

        $enviou = $this->enviar($votacao, implode("\n", [
            "🗳️ *Votação aberta: {$votacao->bolao->nome}*",
            "Escolha os números do concurso {$votacao->concurso}. Cada um marca {$numeros}, até {$this->prazo($votacao)}.",
            '',
            self::COMO_VOTAR,
        ]));

        if ($enviou) {
            $votacao->update(['abertura_avisada_em' => now()]);
        }
    }

    /**
     * Diz só quantos faltam, sem expor os nomes no grupo.
     */
    public function lembrete(Votacao $votacao): void
    {
        $faltam = $votacao->faltamVotar()->count();
        $votacao->update(['lembrete_em' => now()]);

        $this->enviar($votacao, implode("\n", [
            "⏰ *A votação está acabando: {$votacao->bolao->nome}*",
            "Dá para votar até {$this->prazo($votacao)}. ".($faltam === 1 ? 'Falta 1 pessoa.' : "Faltam {$faltam} pessoas."),
            '',
            self::COMO_VOTAR,
        ]));
    }

    private function enviar(Votacao $votacao, string $texto): bool
    {
        $bolao = $votacao->bolao;

        try {
            $sessao = $bolao->user->whatsapp_sessao ?? throw WhatsappIndisponivelException::desconectado();
            $this->whatsapp->enviarTexto($sessao, $bolao->whatsapp_group_id, $texto);
        } catch (WhatsappIndisponivelException $exception) {
            report($exception);
            $votacao->update(['erro_do_aviso' => Str::limit($exception->getMessage(), 250)]);

            return false;
        }

        $votacao->update(['erro_do_aviso' => null]);

        return true;
    }

    private function prazo(Votacao $votacao): string
    {
        $prazo = $votacao->encerra_em->copy()->timezone('America/Sao_Paulo')->locale('pt_BR');

        return ($prazo->isToday() ? 'hoje' : $prazo->translatedFormat('l, d/m')).' às '.$prazo->format('H:i');
    }
}
