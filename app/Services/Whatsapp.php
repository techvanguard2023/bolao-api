<?php

namespace App\Services;

use App\Enums\StatusWhatsapp;
use App\Exceptions\WhatsappIndisponivelException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Cada usuário conecta o próprio WhatsApp em uma sessão do WAHA. O formato dos grupos muda conforme o motor (GOWS, NOWEB, WEBJS).
 */
class Whatsapp
{
    /**
     * @return array{status: StatusWhatsapp, nome: ?string, telefone: ?string, qr_code: ?string}
     *
     * @throws WhatsappIndisponivelException
     */
    public function conexao(?string $sessao): array
    {
        $dados = $sessao === null ? null : $this->sessao($sessao);
        $status = StatusWhatsapp::doWaha($dados['status'] ?? null);
        $eu = $status === StatusWhatsapp::Conectado ? ($dados['me'] ?? null) : null;

        return [
            'status' => $status,
            'nome' => $eu['pushName'] ?? null,
            'telefone' => $this->telefone($eu['id'] ?? null) ?? $this->telefone($eu['jid'] ?? null),
            'qr_code' => $status === StatusWhatsapp::AguardandoQr ? $this->qrCode($sessao) : null,
        ];
    }

    /**
     * Cria a sessão na primeira vez e a religa quando ela parou, mantendo o aparelho já conectado.
     *
     * @throws WhatsappIndisponivelException
     */
    public function conectar(string $sessao): void
    {
        $dados = $this->sessao($sessao);

        match ($dados === null ? null : $dados['status']) {
            null => $this->exigirSucesso($this->enviar('post', 'sessions', [
                'name' => $sessao,
                'start' => true,
                'config' => [
                    'client' => ['browserName' => 'Chrome', 'deviceName' => 'Bolão Web'],
                    'noweb' => ['markOnline' => false, 'store' => ['enabled' => true, 'fullSync' => false]],
                    'gows' => ['storage' => ['messages' => false, 'chats' => false, 'labels' => false, 'messageSecrets' => false, 'groups' => true, 'contacts' => true]],
                ],
            ])),
            'STOPPED' => $this->exigirSucesso($this->enviar('post', "sessions/{$sessao}/start")),
            'FAILED' => $this->exigirSucesso($this->enviar('post', "sessions/{$sessao}/restart")),
            default => null,
        };
    }

    /**
     * @throws WhatsappIndisponivelException
     */
    public function desconectar(string $sessao): void
    {
        $resposta = $this->enviar('delete', "sessions/{$sessao}");

        if (! $resposta->notFound()) {
            $this->exigirSucesso($resposta);
        }
    }

    /**
     * @return Collection<int, array{id: string, nome: string}>
     *
     * @throws WhatsappIndisponivelException
     */
    public function grupos(string $sessao): Collection
    {
        return collect($this->buscar("{$sessao}/groups", ['exclude' => 'participants'])->json())
            ->map($this->interpretarGrupo(...))
            ->filter()
            ->sortBy('nome', SORT_NATURAL | SORT_FLAG_CASE)
            ->values();
    }

    /**
     * @return ?array{id: string, nome: string} Null quando o WhatsApp do usuário não está no grupo.
     *
     * @throws WhatsappIndisponivelException
     */
    public function grupo(string $sessao, string $id): ?array
    {
        return $this->grupos($sessao)->firstWhere('id', $id);
    }

    /**
     * @return array{membros: list<array{telefone: string, nome: ?string}>, sem_telefone: int}
     *
     * @throws WhatsappIndisponivelException
     */
    public function membros(string $sessao, string $grupoId): array
    {
        $ativos = collect($this->buscar("{$sessao}/groups/{$grupoId}/participants/v2")->json())
            ->where('role', '!=', 'left');
        $nomes = $this->nomesDosContatos($sessao);

        $membros = $ativos
            ->map(function (array $membro) use ($nomes): ?array {
                $telefone = $this->telefone($membro['pn'] ?? null) ?? $this->telefone($membro['id']);

                return $telefone === null ? null : [
                    'telefone' => $telefone,
                    'nome' => $nomes[$membro['pn'] ?? ''] ?? $nomes[$membro['id']] ?? null,
                ];
            })
            ->filter()
            ->unique('telefone')
            ->sortBy(fn (array $membro): string => $membro['nome'] === null ? '~' : Str::lower($membro['nome']))
            ->values();

        return ['membros' => $membros->all(), 'sem_telefone' => $ativos->count() - $membros->count()];
    }

    /**
     * @throws WhatsappIndisponivelException
     */
    public function enviarTexto(string $sessao, string $conversa, string $texto): void
    {
        $resposta = $this->enviar('post', 'sendText', ['session' => $sessao, 'chatId' => $conversa, 'text' => $texto]);

        if ($resposta->notFound() || $resposta->unprocessableEntity()) {
            throw WhatsappIndisponivelException::desconectado();
        }

        $this->exigirSucesso($resposta);
    }

    /**
     * Identifica o mesmo número com ou sem o 55 e com ou sem o nono dígito, que o WhatsApp às vezes omite.
     */
    public static function chaveDoTelefone(string $telefone): string
    {
        $nacional = preg_match('/^55\d{10,11}$/', $telefone) === 1 ? substr($telefone, 2) : $telefone;

        return preg_match('/^\d{2}9\d{8}$/', $nacional) === 1 ? substr($nacional, 0, 2).substr($nacional, 3) : $nacional;
    }

    /**
     * Os nomes são só uma ajuda no preenchimento, então a falta deles não impede listar os membros.
     *
     * @return array<string, string>
     */
    private function nomesDosContatos(string $sessao): array
    {
        try {
            $contatos = $this->buscar('contacts/all', ['session' => $sessao])->json();
        } catch (WhatsappIndisponivelException $exception) {
            report($exception);

            return [];
        }

        return collect($contatos)
            ->mapWithKeys(fn (array $contato): array => [
                $this->identificador($contato['id'] ?? null) => ($contato['name'] ?? null) ?: ($contato['pushname'] ?? null),
            ])
            ->filter()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $grupo
     * @return ?array{id: string, nome: string}
     */
    private function interpretarGrupo(array $grupo): ?array
    {
        $id = $this->identificador($grupo['id'] ?? $grupo['JID'] ?? null);

        if (! str_ends_with($id, '@g.us')) {
            return null;
        }

        return ['id' => $id, 'nome' => ($grupo['subject'] ?? $grupo['name'] ?? $grupo['Name'] ?? null) ?: 'Grupo sem nome'];
    }

    private function identificador(mixed $id): string
    {
        return (string) (is_array($id) ? ($id['_serialized'] ?? '') : $id);
    }

    private function telefone(?string $id): ?string
    {
        return preg_match('/^(\d{10,15})(?::\d+)?@(c\.us|s\.whatsapp\.net)$/', (string) $id, $partes) === 1 ? $partes[1] : null;
    }

    /**
     * @return ?array<string, mixed> Null quando a sessão não existe no WAHA.
     *
     * @throws WhatsappIndisponivelException
     */
    private function sessao(string $sessao): ?array
    {
        $resposta = $this->enviar('get', "sessions/{$sessao}");

        return $resposta->notFound() ? null : $this->exigirSucesso($resposta)->json();
    }

    /**
     * O código é trocado a cada poucos segundos e pode sumir entre a consulta do status e esta.
     *
     * @throws WhatsappIndisponivelException
     */
    private function qrCode(string $sessao): ?string
    {
        $resposta = $this->enviar('get', "{$sessao}/auth/qr", ['format' => 'image']);

        return $resposta->successful() && filled($resposta->json('data'))
            ? "data:{$resposta->json('mimetype')};base64,{$resposta->json('data')}"
            : null;
    }

    /**
     * @param  array<string, string>  $filtros
     *
     * @throws WhatsappIndisponivelException
     */
    private function buscar(string $caminho, array $filtros = []): Response
    {
        $resposta = $this->enviar('get', $caminho, $filtros);

        if ($resposta->notFound() || $resposta->unprocessableEntity()) {
            throw WhatsappIndisponivelException::semConexao();
        }

        return $this->exigirSucesso($resposta);
    }

    /**
     * @param  array<string, mixed>  $dados
     *
     * @throws WhatsappIndisponivelException
     */
    private function enviar(string $metodo, string $caminho, array $dados = []): Response
    {
        if (blank(config('services.waha.url')) || blank(config('services.waha.key'))) {
            throw new WhatsappIndisponivelException('O WhatsApp ainda não foi configurado no servidor. Preencha WAHA_URL e WAHA_API_KEY no arquivo .env da API.');
        }

        try {
            return Http::baseUrl(rtrim(config('services.waha.url'), '/').'/api')
                ->withHeader('X-Api-Key', config('services.waha.key'))
                ->acceptJson()
                ->connectTimeout(5)
                ->timeout(25)
                ->{$metodo}($caminho, $dados);
        } catch (ConnectionException $exception) {
            throw new WhatsappIndisponivelException('O servidor do WhatsApp não respondeu. Tente novamente em instantes.', previous: $exception);
        }
    }

    /**
     * @throws WhatsappIndisponivelException
     */
    private function exigirSucesso(Response $resposta): Response
    {
        if ($resposta->successful()) {
            return $resposta;
        }

        throw new WhatsappIndisponivelException($resposta->unauthorized() || $resposta->forbidden()
            ? 'O servidor do WhatsApp recusou a chave de acesso. Confira WAHA_API_KEY no arquivo .env da API.'
            : "O servidor do WhatsApp respondeu com erro (HTTP {$resposta->status()}).");
    }
}
