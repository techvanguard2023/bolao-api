<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

class UpdateParticipanteRequest extends StoreParticipanteRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'nome' => ['sometimes', 'required', 'string', 'max:255'],
            'telefone' => ['sometimes', 'nullable', 'string', 'digits_between:10,15', Rule::unique('participantes')->where('bolao_id', $this->route('participante')->bolao_id)->ignore($this->route('participante'))],
            'quantidade_cotas' => ['sometimes', 'required', 'integer', 'between:1,1000'],
            'ativo' => ['sometimes', 'required', 'boolean'],
        ];
    }
}
