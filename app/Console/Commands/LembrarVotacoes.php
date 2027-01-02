<?php

namespace App\Console\Commands;

use App\Models\Votacao;
use App\Services\AvisosDaVotacao;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

#[Signature('votacoes:lembrar')]
#[Description('Avisa nos grupos do WhatsApp que o prazo de votação está perto')]
class LembrarVotacoes extends Command
{
    /** Também é o intervalo mínimo entre o aviso de abertura e o lembrete. */
    private const int HORAS_ANTES = 2;

    /**
     * Cada prazo tem uma só tentativa: repetir depois de uma falha poderia duplicar a mensagem no grupo.
     */
    public function handle(AvisosDaVotacao $avisos): int
    {
        Votacao::query()
            ->where('avisar_grupo', true)
            ->whereNull('lembrete_em')
            ->whereBetween('encerra_em', [now(), now()->addHours(self::HORAS_ANTES)])
            ->whereRaw('COALESCE(abertura_avisada_em, created_at) <= ?', [now()->subHours(self::HORAS_ANTES)])
            ->whereHas('bolao', fn (Builder $bolao) => $bolao->where('ativo', true)->whereNotNull('whatsapp_group_id')->whereColumn('concurso_atual', 'votacoes.concurso'))
            ->with('bolao.user')
            ->get()
            ->filter(fn (Votacao $votacao): bool => $votacao->aberta() && $votacao->faltamVotar()->isNotEmpty())
            ->each(function (Votacao $votacao) use ($avisos): void {
                $avisos->lembrete($votacao);
                $this->line("Votação {$votacao->id}: ".($votacao->erro_do_aviso ?? 'lembrete enviado'));
            });

        return self::SUCCESS;
    }
}
