<?php

namespace App\Http\Requests;

use App\Enums\Modalidade;
use App\Rules\CotaMinima;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateBolaoRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'nome' => ['sometimes', 'required', 'string', 'min:2', 'max:255'],
            'modalidade' => ['sometimes', 'required', Rule::enum(Modalidade::class), $this->impedirTrocaComJogos(...)],
            'cota_base' => ['sometimes', 'required', 'numeric', 'decimal:0,2', 'gt:0', 'max:99999999.99', new CotaMinima($this->enum('modalidade', Modalidade::class) ?? $this->route('bolao')->modalidade)],
            'ativo' => ['sometimes', 'required', 'boolean'],
        ];
    }

    /**
     * Os jogos são validados pela modalidade, então ela não pode mudar depois do primeiro jogo.
     */
    private function impedirTrocaComJogos(string $attribute, mixed $value, Closure $fail): void
    {
        $bolao = $this->route('bolao');

        if ($value !== $bolao->modalidade->value && ($bolao->jogos()->exists() || $bolao->concursosEncerrados()->exists())) {
            $fail('Não é possível trocar a modalidade de um bolão que já tem jogos ou concursos encerrados.');
        }
    }
}
