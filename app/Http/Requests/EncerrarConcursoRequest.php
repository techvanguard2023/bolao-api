<?php

namespace App\Http\Requests;

use App\Rules\CotaMinima;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class EncerrarConcursoRequest extends FormRequest
{
    /**
     * Get the error messages for the defined validation rules.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['proximo_concurso.unique' => 'Este concurso já foi encerrado neste bolão.'];
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'concurso' => ['required', 'integer'],
            'proximo_concurso' => ['required', 'integer', 'gt:concurso', 'max:4294967295', Rule::unique('concursos_encerrados', 'concurso')->where('bolao_id', $this->route('bolao')->id)],
            'copiar_jogos' => ['sometimes', 'boolean'],
            'cota_base' => ['sometimes', 'required', 'numeric', 'decimal:0,2', 'gt:0', 'max:99999999.99', new CotaMinima($this->route('bolao')->modalidade)],
        ];
    }
}
