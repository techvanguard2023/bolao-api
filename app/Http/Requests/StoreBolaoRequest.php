<?php

namespace App\Http\Requests;

use App\Enums\Modalidade;
use App\Rules\CotaMinima;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreBolaoRequest extends FormRequest
{
    /**
     * Get the error messages for the defined validation rules.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'criar_grupo_whatsapp.declined' => 'A criação automática de grupo no WhatsApp ainda não está disponível. Desmarque essa opção para criar o bolão.',
        ];
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'nome' => ['required', 'string', 'min:2', 'max:255'],
            'modalidade' => ['required', Rule::enum(Modalidade::class)],
            'cota_base' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:99999999.99', new CotaMinima($this->enum('modalidade', Modalidade::class))],
            'criar_grupo_whatsapp' => ['sometimes', 'boolean', 'declined'],
        ];
    }
}
