<?php

namespace App\Rules;

use App\Enums\Modalidade;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Number;
use Illuminate\Translation\PotentiallyTranslatedString;

class CotaMinima implements ValidationRule
{
    /**
     * @param  ?Modalidade  $modalidade  Null quando a modalidade enviada é inválida, o que outra regra já recusa.
     */
    public function __construct(private ?Modalidade $modalidade) {}

    /**
     * Run the validation rule.
     *
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $minimo = $this->modalidade?->valorMinimoDaCota();

        if ($minimo !== null && is_numeric($value) && $value < $minimo) {
            $moeda = str_replace("\u{00A0}", ' ', Number::currency($minimo, 'BRL', 'pt_BR'));
            $fail("A cota deve ser de pelo menos {$moeda}, o preço de uma aposta simples desta loteria.");
        }
    }
}
