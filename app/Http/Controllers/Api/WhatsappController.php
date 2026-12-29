<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\WhatsappIndisponivelException;
use App\Http\Controllers\Controller;
use App\Http\Requests\ImportarParticipantesRequest;
use App\Http\Requests\VincularGrupoRequest;
use App\Http\Resources\ParticipanteResource;
use App\Models\Bolao;
use App\Services\Whatsapp;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WhatsappController extends Controller
{
    /**
     * @return Collection<int, array{id: string, nome: string, bolao: ?string}>
     */
    public function grupos(Request $request, Whatsapp $whatsapp): Collection
    {
        $vinculados = $request->user()->boloes()->whereNotNull('whatsapp_group_id')->pluck('nome', 'whatsapp_group_id');

        return $whatsapp->grupos($this->sessao($request))->map(fn (array $grupo): array => [...$grupo, 'bolao' => $vinculados[$grupo['id']] ?? null]);
    }

    /**
     * @return array{whatsapp_group_id: string, whatsapp_group_name: string}
     */
    public function vincular(VincularGrupoRequest $request, Bolao $bolao, Whatsapp $whatsapp): array
    {
        $grupo = $whatsapp->grupo($this->sessao($request), $request->validated('grupo_id'))
            ?? throw ValidationException::withMessages(['grupo_id' => 'O seu WhatsApp não participa deste grupo.']);

        $bolao->update(['whatsapp_group_id' => $grupo['id'], 'whatsapp_group_name' => $grupo['nome']]);

        return $bolao->only(['whatsapp_group_id', 'whatsapp_group_name']);
    }

    public function desvincular(Bolao $bolao): Response
    {
        $bolao->update(['whatsapp_group_id' => null, 'whatsapp_group_name' => null]);

        return response()->noContent();
    }

    /**
     * @return array{membros: list<array{telefone: string, nome: ?string, ja_participa: bool}>, sem_telefone: int}
     */
    public function membros(Request $request, Bolao $bolao, Whatsapp $whatsapp): array
    {
        abort_if($bolao->whatsapp_group_id === null, 409, 'Vincule um grupo do WhatsApp a este bolão primeiro.');

        $grupo = $whatsapp->membros($this->sessao($request), $bolao->whatsapp_group_id);
        $jaParticipam = $this->telefonesDoBolao($bolao);

        return [
            'membros' => array_map(fn (array $membro): array => [
                ...$membro,
                'ja_participa' => $jaParticipam->contains(Whatsapp::chaveDoTelefone($membro['telefone'])),
            ], $grupo['membros']),
            'sem_telefone' => $grupo['sem_telefone'],
        ];
    }

    /**
     * Cadastra os escolhidos e devolve só os novos; quem já está no bolão é ignorado.
     */
    public function importar(ImportarParticipantesRequest $request, Bolao $bolao): AnonymousResourceCollection
    {
        $criados = DB::transaction(function () use ($request, $bolao): Collection {
            Bolao::lockForUpdate()->findOrFail($bolao->id);
            $jaParticipam = $this->telefonesDoBolao($bolao);

            return $request->collect('participantes')
                ->unique(fn (array $novo): string => Whatsapp::chaveDoTelefone($novo['telefone']))
                ->reject(fn (array $novo): bool => $jaParticipam->contains(Whatsapp::chaveDoTelefone($novo['telefone'])))
                ->map(fn (array $novo) => $bolao->participantes()->create(['nome' => $novo['nome'], 'telefone' => $novo['telefone']]))
                ->values();
        });

        return ParticipanteResource::collection($criados);
    }

    private function sessao(Request $request): string
    {
        return $request->user()->whatsapp_sessao ?? throw WhatsappIndisponivelException::semConexao();
    }

    /**
     * @return Collection<int, string>
     */
    private function telefonesDoBolao(Bolao $bolao): Collection
    {
        return $bolao->participantes()->whereNotNull('telefone')->pluck('telefone')->map(Whatsapp::chaveDoTelefone(...));
    }
}
