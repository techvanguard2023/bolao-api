<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ImportarParticipantesRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'participantes' => ['required', 'array', 'list', 'max:1024'],
            'participantes.*.nome' => ['required', 'string', 'max:255'],
            'participantes.*.telefone' => ['required', 'string', 'digits_between:10,15'],
        ];
    }
}
