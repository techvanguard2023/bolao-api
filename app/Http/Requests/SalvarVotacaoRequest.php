<?php

namespace App\Http\Requests;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class SalvarVotacaoRequest extends FormRequest
{
    /**
     * Get the error messages for the defined validation rules.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'encerra_em.after' => 'O prazo precisa ser no futuro.',
            'encerra_em.before' => 'O prazo pode ser de no máximo 90 dias.',
        ];
    }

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
                ? [fn (string $attribute, mixed $value, Closure $fail) => $fail('A votação não está disponível para esta modalidade.')]
                : ['required', 'integer', "between:1,{$volante['maximo']}"],
            'encerra_em' => ['required', 'date', 'after:now', 'before:+90 days'],
            'avisar_grupo' => ['sometimes', 'boolean'],
        ];
    }
}
