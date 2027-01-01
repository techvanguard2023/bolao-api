<?php

namespace App\Services;

use App\Enums\Relatorio;
use App\Models\Bolao;
use App\Models\Cota;
use App\Models\Jogo;
use App\Models\Participante;
use Barryvdh\DomPDF\Facade\Pdf as PdfFacade;
use Barryvdh\DomPDF\PDF;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Number;
use Illuminate\Support\Str;

/**
 * Monta os PDFs do bolão. Foram pensados para mandar no grupo, por isso não levam telefones.
 */
class RelatorioPdf
{
    private const FUSO = 'America/Sao_Paulo';

    public function gerar(Bolao $bolao, Relatorio $relatorio): PDF
    {
        $this->reservarRecursos();

        $pdf = PdfFacade::loadHTML($this->html($bolao, $relatorio));
        $pdf->render();

        $canvas = $pdf->getDomPDF()->getCanvas();
        $fonte = $pdf->getDomPDF()->getFontMetrics()->getFont('helvetica');
        $canvas->page_text($canvas->get_width() - 82, $canvas->get_height() - 25, 'Página {PAGE_NUM} de {PAGE_COUNT}', $fonte, 6.75, [0.35, 0.4, 0.38]);

        return $pdf;
    }

    /**
     * O histórico de um bolão antigo passa dos 128 MB e 30 segundos padrão do PHP.
     */
    private function reservarRecursos(): void
    {
        $limite = ini_parse_quantity((string) ini_get('memory_limit'));

        if ($limite > 0 && $limite < ini_parse_quantity('512M')) {
            ini_set('memory_limit', '512M');
        }

        set_time_limit(120);
    }

    public function html(Bolao $bolao, Relatorio $relatorio): string
    {
        return view("relatorios.{$relatorio->value}", [
            'bolao' => $bolao,
            'titulo' => $relatorio->titulo(),
            'geradoEm' => now(self::FUSO)->format('d/m/Y \à\s H:i'),
            ...match ($relatorio) {
                Relatorio::Historico => ['concursos' => $bolao->historico()],
                Relatorio::Jogos => $this->dadosDosJogos($bolao),
                Relatorio::Pagamentos => $this->dadosDosPagamentos($bolao),
                Relatorio::Participantes => ['participantes' => $this->situacaoDosParticipantes($bolao)],
            },
        ])->render();
    }

    public function nomeDoArquivo(Bolao $bolao, Relatorio $relatorio): string
    {
        $concurso = $relatorio === Relatorio::Historico || $bolao->concurso_atual === null ? '' : "-concurso-{$bolao->concurso_atual}";

        return Str::slug("{$relatorio->value} {$bolao->nome}").$concurso.'.pdf';
    }

    public static function moeda(float|string $valor): string
    {
        return str_replace("\u{00A0}", ' ', Number::currency((float) $valor, 'BRL', 'pt_BR'));
    }

    public static function data(?CarbonInterface $momento): string
    {
        return $momento?->setTimezone(self::FUSO)->format('d/m/Y') ?? 'Sem data';
    }

    /**
     * Null quando nenhum jogo ativo foi conferido.
     *
     * @param  Collection<int, Jogo>  $jogos
     */
    public static function resumoDaConferencia(Collection $jogos): ?string
    {
        $conferencias = $jogos->where('ativo', true)->map(fn (Jogo $jogo): ?array => $jogo->conferencia())->filter();

        if ($conferencias->isEmpty()) {
            return null;
        }

        $premiados = $conferencias->filter(fn (array $sorteios): bool => in_array(true, array_column($sorteios, 'premiado'), true))->count();
        $melhor = $conferencias->flatten(1)->max('pontos');

        return match ($premiados) {
            0 => 'Nenhum jogo premiado.',
            1 => '1 jogo premiado!',
            default => "{$premiados} jogos premiados!",
        }.' Maior pontuação: '.$melhor.($melhor === 1 ? ' ponto.' : ' pontos.');
    }

    /**
     * @return array{jogos: Collection<int, Jogo>, porFazer: int}
     */
    private function dadosDosJogos(Bolao $bolao): array
    {
        [$feitos, $outros] = $bolao->jogosDoConcursoAtual()->orderBy('id')->get()->partition(fn (Jogo $jogo): bool => $jogo->feito());

        return ['jogos' => $feitos->values(), 'porFazer' => $outros->where('ativo', true)->count()];
    }

    /**
     * @return array{participantes: Collection<int, array{nome: string, ativo: bool, cotas: int, devido: float, pago: float, falta: float}>, pagamentos: Collection<int, Cota>, arrecadado: float}
     */
    private function dadosDosPagamentos(Bolao $bolao): array
    {
        $pagamentos = $bolao->cotasDoConcursoAtual()->with('participante')->orderBy('data_pagamento')->orderBy('id')->get();

        return [
            'participantes' => $this->situacaoDosParticipantes($bolao)->filter(fn (array $pessoa): bool => $pessoa['ativo'] || $pessoa['pago'] > 0),
            'pagamentos' => $pagamentos,
            'arrecadado' => (float) $pagamentos->sum('valor'),
        ];
    }

    /**
     * Quem está inativo não deve nada no concurso atual.
     *
     * @return Collection<int, array{nome: string, ativo: bool, cotas: int, devido: float, pago: float, falta: float}>
     */
    private function situacaoDosParticipantes(Bolao $bolao): Collection
    {
        return $bolao->participantes()
            ->withSum(['cotas' => fn ($query) => $query->where('concurso', $bolao->concurso_atual)], 'valor')
            ->orderBy('id')
            ->get()
            ->toBase()
            ->map(function (Participante $participante) use ($bolao): array {
                $devido = $participante->ativo ? $participante->valorDevido($bolao) : 0.0;
                $pago = (float) $participante->cotas_sum_valor;

                return [
                    'nome' => $participante->nome,
                    'ativo' => $participante->ativo,
                    'cotas' => $participante->quantidade_cotas,
                    'devido' => $devido,
                    'pago' => $pago,
                    'falta' => max(0.0, round($devido - $pago, 2)),
                ];
            });
    }
}
