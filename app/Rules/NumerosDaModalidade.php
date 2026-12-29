<?php

namespace App\Rules;

use App\Enums\Modalidade;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

class NumerosDaModalidade implements ValidationRule
{
    public function __construct(private Modalidade $modalidade) {}

    /**
     * Run the validation rule.
     *
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $dezenas = is_string($value) ? Modalidade::separarNumeros($value) : [];

        if ($dezenas === [] || array_filter($dezenas, fn (string $dezena): bool => ! preg_match('/^\d{1,6}$/', $dezena)) !== []) {
            $fail('Informe apenas números separados por vírgula.');

            return;
        }

        $volante = $this->modalidade->volante();

        if ($volante === null) {
            return;
        }

        $dezenas = array_map(intval(...), $dezenas);

        if (count(array_unique($dezenas)) !== count($dezenas)) {
            $fail('O jogo tem números repetidos.');
        } elseif (min($dezenas) < $volante['menor'] || max($dezenas) > $volante['maior']) {
            $fail("Os números devem estar entre {$volante['menor']} e {$volante['maior']}.");
        } elseif (count($dezenas) < $volante['minimo'] || count($dezenas) > $volante['maximo']) {
            $fail($volante['minimo'] === $volante['maximo']
                ? "O jogo deve ter {$volante['minimo']} números."
                : "O jogo deve ter de {$volante['minimo']} a {$volante['maximo']} números.");
        }
    }
}
