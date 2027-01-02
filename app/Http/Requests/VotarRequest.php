<?php

namespace App\Http\Requests;

use App\Models\Votacao;
use App\Rules\DezenasDoVolante;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class VotarRequest extends FormRequest
{
    private ?Votacao $votacao = null;

    public function votacao(): Votacao
    {
        $this->votacao ??= $this->route('acesso')->bolao->votacaoAtual();
        abort_if($this->votacao === null, 409, 'Não há votação aberta neste bolão.');

        return $this->votacao;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $votacao = $this->votacao();

        return [
            'numeros' => ['required', 'string', 'max:255', new DezenasDoVolante($votacao->bolao->modalidade, $votacao->quantidade_numeros, 'O voto')],
        ];
    }
}
