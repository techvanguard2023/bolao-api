<?php

namespace App\Http\Requests;

use App\Enums\Modalidade;
use App\Rules\DezenasDoVolante;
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

        $dezenas = new DezenasDoVolante($modalidade, $modalidade->quantidadeSorteada(), 'O resultado');

        return [
            'concurso' => ['required', 'integer'],
            'dezenas' => ['required', 'string', $dezenas],
            'dezenas_segundo_sorteio' => $modalidade === Modalidade::DuplaSena
                ? ['required', 'string', $dezenas]
                : ['prohibited'],
        ];
    }
}
