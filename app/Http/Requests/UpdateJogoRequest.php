<?php

namespace App\Http\Requests;

use App\Rules\NumerosDaModalidade;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateJogoRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'numeros' => ['sometimes', 'required', 'string', 'max:255', new NumerosDaModalidade($this->route('jogo')->bolao->modalidade)],
            'ativo' => ['sometimes', 'required', 'boolean'],
        ];
    }
}
