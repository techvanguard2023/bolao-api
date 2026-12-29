<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreParticipanteRequest extends FormRequest
{
    /**
     * Prepare the data for validation.
     */
    protected function prepareForValidation(): void
    {
        if (is_string($this->telefone)) {
            $this->merge(['telefone' => preg_replace('/\D/', '', $this->telefone)]);
        }
    }

    /**
     * Get the error messages for the defined validation rules.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['telefone.unique' => 'Já existe um participante com este telefone no bolão.'];
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'nome' => ['required', 'string', 'max:255'],
            'telefone' => ['nullable', 'string', 'digits_between:10,15', Rule::unique('participantes')->where('bolao_id', $this->route('bolao')->id)],
            'quantidade_cotas' => ['sometimes', 'required', 'integer', 'between:1,1000'],
        ];
    }
}
