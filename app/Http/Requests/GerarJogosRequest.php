<?php

namespace App\Http\Requests;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class GerarJogosRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $volante = $this->route('bolao')->modalidade->volante();

        return [
            'quantidade_numeros' => $volante === null
                ? [fn (string $attribute, mixed $value, Closure $fail) => $fail('A geração automática não está disponível para esta modalidade.')]
                : ['required', 'integer', "between:{$volante['minimo']},{$volante['maximo']}"],
            'quantidade_jogos' => ['required', 'integer', 'between:1,50'],
        ];
    }
}
