<?php

namespace App\Http\Requests;

use App\Enums\Modalidade;
use App\Rules\DezenasSorteadas;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class InformarResultadoRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $modalidade = $this->route('bolao')->modalidade;

        return [
            'concurso' => ['required', 'integer'],
            'dezenas' => ['required', 'string', new DezenasSorteadas($modalidade)],
            'dezenas_segundo_sorteio' => $modalidade === Modalidade::DuplaSena
                ? ['required', 'string', new DezenasSorteadas($modalidade)]
                : ['prohibited'],
        ];
    }
}
