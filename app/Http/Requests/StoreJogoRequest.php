<?php

namespace App\Http\Requests;

use App\Rules\NumerosDaModalidade;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreJogoRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'numeros' => ['required', 'string', 'max:255', new NumerosDaModalidade($this->route('bolao')->modalidade)],
        ];
    }
}
