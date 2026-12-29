<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DefinirConcursoRequest extends FormRequest
{
    /**
     * Get the error messages for the defined validation rules.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['concurso.unique' => 'Este concurso já foi encerrado neste bolão.'];
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'concurso' => ['required', 'integer', 'min:1', 'max:4294967295', Rule::unique('concursos_encerrados', 'concurso')->where('bolao_id', $this->route('bolao')->id)],
        ];
    }
}
