<?php

namespace App\Rules;

use App\Enums\Modalidade;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

class DezenasSorteadas implements ValidationRule
{
    public function __construct(private Modalidade $modalidade) {}

    /**
     * Run the validation rule.
     *
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $volante = $this->modalidade->volante();
        $sorteadas = $this->modalidade->quantidadeSorteada();

        if ($volante === null || $sorteadas === null) {
            $fail('O resultado manual não está disponível para esta modalidade.');

            return;
        }

        $dezenas = is_string($value) ? Modalidade::separarNumeros($value) : [];

        if (array_filter($dezenas, fn (string $dezena): bool => ! preg_match('/^\d{1,2}$/', $dezena)) !== []) {
            $fail('Informe apenas números separados por vírgula.');

            return;
        }

        $dezenas = array_unique(array_map(intval(...), $dezenas));

        if (count($dezenas) !== $sorteadas) {
            $fail("O resultado deve ter {$sorteadas} números diferentes.");
        } elseif (min($dezenas) < $volante['menor'] || max($dezenas) > $volante['maior']) {
            $fail("Os números devem estar entre {$volante['menor']} e {$volante['maior']}.");
        }
    }
}
