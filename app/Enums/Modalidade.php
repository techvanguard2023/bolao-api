<?php

namespace App\Enums;

use Random\Randomizer;

enum Modalidade: string
{
    case MegaSena = 'megasena';
    case Lotofacil = 'lotofacil';
    case Quina = 'quina';
    case Lotomania = 'lotomania';
    case DuplaSena = 'duplasena';
    case Timemania = 'timemania';
    case DiaDeSorte = 'diadesorte';
    case SuperSete = 'supersete';
    case MaisMilionaria = 'maismilionaria';
    case Federal = 'federal';

    public function nome(): string
    {
        return match ($this) {
            self::MegaSena => 'Mega-Sena',
            self::Lotofacil => 'Lotofácil',
            self::Quina => 'Quina',
            self::Lotomania => 'Lotomania',
            self::DuplaSena => 'Dupla-Sena',
            self::Timemania => 'Timemania',
            self::DiaDeSorte => 'Dia de Sorte',
            self::SuperSete => 'Super Sete',
            self::MaisMilionaria => '+Milionária',
            self::Federal => 'Federal',
        };
    }

    /**
     * Cor da loteria nos PDFs, a mesma que o site usa.
     */
    public function cor(): string
    {
        return match ($this) {
            self::MegaSena => '#066a42',
            self::Lotofacil => '#781771',
            self::Quina => '#2c2a8d',
            self::Lotomania => '#9d3b06',
            self::DuplaSena => '#98162e',
            self::Timemania => '#0b5e66',
            self::DiaDeSorte => '#754a0a',
            self::SuperSete => '#495f11',
            self::MaisMilionaria => '#1f3a6f',
            self::Federal => '#0b5789',
        };
    }

    /**
     * Limites do volante, ou null quando a aposta não é um conjunto simples de dezenas.
     *
     * @return array{menor: int, maior: int, minimo: int, maximo: int}|null
     */
    public function volante(): ?array
    {
        return match ($this) {
            self::MegaSena => ['menor' => 1, 'maior' => 60, 'minimo' => 6, 'maximo' => 20],
            self::Lotofacil => ['menor' => 1, 'maior' => 25, 'minimo' => 15, 'maximo' => 20],
            self::Quina => ['menor' => 1, 'maior' => 80, 'minimo' => 5, 'maximo' => 15],
            self::Lotomania => ['menor' => 0, 'maior' => 99, 'minimo' => 50, 'maximo' => 50],
            self::DuplaSena => ['menor' => 1, 'maior' => 50, 'minimo' => 6, 'maximo' => 15],
            self::Timemania => ['menor' => 1, 'maior' => 80, 'minimo' => 10, 'maximo' => 10],
            self::DiaDeSorte => ['menor' => 1, 'maior' => 31, 'minimo' => 7, 'maximo' => 15],
            self::SuperSete, self::MaisMilionaria, self::Federal => null,
        };
    }

    /**
     * Preço da aposta simples em centavos, conforme o site das Loterias Caixa em dezembro de 2026.
     */
    private function precoSimplesEmCentavos(): ?int
    {
        return match ($this) {
            self::MegaSena => 600,
            self::Lotofacil, self::Timemania => 350,
            self::Quina, self::Lotomania, self::DuplaSena => 300,
            self::DiaDeSorte => 250,
            self::SuperSete, self::MaisMilionaria, self::Federal => null,
        };
    }

    /**
     * Uma aposta com mais números custa o preço simples vezes a quantidade de apostas simples que ela contém.
     */
    public function valorAposta(int $quantidadeNumeros): ?float
    {
        $volante = $this->volante();

        if ($volante === null || $quantidadeNumeros < $volante['minimo'] || $quantidadeNumeros > $volante['maximo']) {
            return null;
        }

        $combinacoes = 1;

        for ($i = 1; $i <= $volante['minimo']; $i++) {
            $combinacoes = intdiv($combinacoes * ($quantidadeNumeros - $volante['minimo'] + $i), $i);
        }

        return $combinacoes * $this->precoSimplesEmCentavos() / 100;
    }

    /**
     * Uma cota não pode valer menos que uma aposta simples. Null quando o preço não é conhecido.
     */
    public function valorMinimoDaCota(): ?float
    {
        $volante = $this->volante();

        return $volante === null ? null : $this->valorAposta($volante['minimo']);
    }

    /**
     * Quantidades de números aceitas e o valor de cada aposta. Vazio quando a modalidade não usa dezenas simples.
     *
     * @return list<array{quantidade_numeros: int, valor: float}>
     */
    public function apostas(): array
    {
        $volante = $this->volante();

        if ($volante === null) {
            return [];
        }

        return array_map(fn (int $quantidade): array => [
            'quantidade_numeros' => $quantidade,
            'valor' => $this->valorAposta($quantidade),
        ], range($volante['minimo'], $volante['maximo']));
    }

    /**
     * Quantas dezenas saem em cada sorteio, ou null quando a aposta não é um conjunto simples de dezenas.
     */
    public function quantidadeSorteada(): ?int
    {
        return match ($this) {
            self::Quina => 5,
            self::MegaSena, self::DuplaSena => 6,
            self::Timemania, self::DiaDeSorte => 7,
            self::Lotofacil => 15,
            self::Lotomania => 20,
            self::SuperSete, self::MaisMilionaria, self::Federal => null,
        };
    }

    /**
     * Quantidades de acertos que dão prêmio.
     *
     * @return list<int>
     */
    public function pontosPremiados(): array
    {
        return match ($this) {
            self::MegaSena => [4, 5, 6],
            self::Lotofacil => [11, 12, 13, 14, 15],
            self::Quina => [2, 3, 4, 5],
            self::Lotomania => [0, 15, 16, 17, 18, 19, 20],
            self::DuplaSena => [3, 4, 5, 6],
            self::Timemania => [3, 4, 5, 6, 7],
            self::DiaDeSorte => [4, 5, 6, 7],
            self::SuperSete, self::MaisMilionaria, self::Federal => [],
        };
    }

    /**
     * Sorteia um jogo já no formato "02, 11, 23".
     */
    public function sortearNumeros(int $quantidadeNumeros): string
    {
        $volante = $this->volante();
        $dezenas = array_flip(range($volante['menor'], $volante['maior']));

        return $this->formatarNumeros(implode(',', (new Randomizer)->pickArrayKeys($dezenas, $quantidadeNumeros)));
    }

    /**
     * Padroniza as dezenas como "02, 11, 23", em ordem crescente.
     */
    public function formatarNumeros(string $numeros): string
    {
        if ($this->volante() === null) {
            return trim($numeros);
        }

        $dezenas = array_map(intval(...), self::separarNumeros($numeros));
        sort($dezenas);

        return implode(', ', array_map(fn (int $dezena): string => sprintf('%02d', $dezena), $dezenas));
    }

    /**
     * @return list<string>
     */
    public static function separarNumeros(string $numeros): array
    {
        return preg_split('/[\s,;-]+/', $numeros, flags: PREG_SPLIT_NO_EMPTY) ?: [];
    }
}
