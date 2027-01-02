<?php

namespace App\Rules;

use App\Enums\Modalidade;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

/**
 * Uma quantidade exata de dezenas diferentes do volante, como as sorteadas ou as de um voto.
 */
class DezenasDoVolante implements ValidationRule
{
    /**
     * @param  ?int  $quantidade  Null quando a modalidade não usa dezenas simples.
     * @param  string  $sujeito  Começo da mensagem de erro, ex.: "O resultado".
     */
    public function __construct(private Modalidade $modalidade, private ?int $quantidade, private string $sujeito) {}

    /**
     * Run the validation rule.
     *
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $volante = $this->modalidade->volante();

        if ($volante === null || $this->quantidade === null) {
            $fail("{$this->sujeito} não está disponível para esta modalidade.");

            return;
        }

        $dezenas = is_string($value) ? Modalidade::separarNumeros($value) : [];

        if (array_filter($dezenas, fn (string $dezena): bool => ! preg_match('/^\d{1,2}$/', $dezena)) !== []) {
            $fail('Informe apenas números separados por vírgula.');

            return;
        }

        $dezenas = array_unique(array_map(intval(...), $dezenas));

        if (count($dezenas) !== $this->quantidade) {
            $fail("{$this->sujeito} deve ter {$this->quantidade} números diferentes.");
        } elseif (min($dezenas) < $volante['menor'] || max($dezenas) > $volante['maior']) {
            $fail("Os números devem estar entre {$volante['menor']} e {$volante['maior']}.");
        }
    }
}
