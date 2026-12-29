<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class MensagemBotRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'mensagem_id' => ['required', 'string', 'max:255'],
            'grupo_id' => ['required', 'string', 'max:255'],
            'telefone' => ['required', 'string', 'digits_between:10,15'],
            'nome' => ['nullable', 'string', 'max:255'],
            'texto' => ['required', 'string', 'max:5000'],
        ];
    }
}
