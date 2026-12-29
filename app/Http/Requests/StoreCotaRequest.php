<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCotaRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'participante_id' => ['present', 'nullable', 'integer', Rule::exists('participantes', 'id')->where('bolao_id', $this->route('bolao')->id)],
            'valor' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:99999999.99'],
            'data_pagamento' => ['nullable', 'date'],
        ];
    }
}
