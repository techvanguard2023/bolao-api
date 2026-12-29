<?php

namespace App\Console\Commands;

use App\Enums\Modalidade;
use App\Exceptions\LoteriaIndisponivelException;
use App\Services\LoteriaCaixa;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Validation\Rule;

#[Signature('loterias:importar {modalidade?* : Ex.: megasena quina. Sem nada, todas as que têm estatísticas} {--ultimos= : Só os N concursos mais recentes}')]
#[Description('Baixa da Caixa os resultados que faltam para as estatísticas')]
class ImportarResultados extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(LoteriaCaixa $loteriaCaixa): int
    {
        $comEstatisticas = array_filter(Modalidade::cases(), fn (Modalidade $modalidade): bool => $modalidade->volante() !== null);
        $escolhidas = $this->argument('modalidade') ?: array_column($comEstatisticas, 'value');

        validator(
            ['modalidade' => $escolhidas, 'ultimos' => $this->option('ultimos')],
            ['modalidade.*' => [Rule::enum(Modalidade::class)->only($comEstatisticas)], 'ultimos' => ['nullable', 'integer', 'min:1']],
        )->validate();

        $ultimos = $this->option('ultimos') === null ? null : (int) $this->option('ultimos');
        $falhou = false;

        foreach ($escolhidas as $valor) {
            try {
                $total = $loteriaCaixa->importarHistorico(
                    Modalidade::from($valor),
                    $ultimos,
                    fn (int $feitos, int $faltavam) => $feitos % 500 === 0 ? $this->line("{$valor}: {$feitos} de {$faltavam}") : null,
                );
                $this->info("{$valor}: {$total['importados']} importados, {$total['falhas']} falhas");
                $falhou = $falhou || $total['falhas'] > 0;
            } catch (LoteriaIndisponivelException $exception) {
                $this->error("{$valor}: {$exception->getMessage()}");
                $falhou = true;
            }
        }

        return $falhou ? self::FAILURE : self::SUCCESS;
    }
}
