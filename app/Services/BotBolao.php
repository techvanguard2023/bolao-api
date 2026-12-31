<?php

namespace App\Services;

use App\Exceptions\DivisaoDeCotasException;
use App\Models\Bolao;
use App\Models\Jogo;
use App\Models\PagamentoPendente;
use App\Models\Participante;
use Illuminate\Support\Number;
use Illuminate\Support\Str;

/**
 * Responde aos comandos enviados no grupo do WhatsApp vinculado ao bolão.
 */
class BotBolao
{
    private const int MAXIMO_DE_PENDENTES = 5;

    private const float VALOR_MAXIMO = 99999.99;

    private const string PRECISA_ENTRAR = 'Você ainda não está no bolão. Envie /entrar para participar.';

    public function __construct(private DivisaoDeCotas $divisao) {}

    /**
     * @return ?string Null para conversa comum do grupo, que não começa com barra.
     */
    public function responder(Bolao $bolao, string $telefone, ?string $nome, string $texto, string $mensagemId): ?string
    {
        if (preg_match('/^\/(\p{L}+)\s*(.*)$/su', trim($texto), $partes) !== 1) {
            return null;
        }

        $participante = $this->participante($bolao, $telefone);

        return match (Str::lower(Str::ascii($partes[1]))) {
            'entrar' => $this->entrar($bolao, $telefone, $nome),
            'pagar' => $this->comParticipante($participante, fn (Participante $quem): string => $this->pagar($bolao, $quem, $partes[2], $mensagemId)),
            'saldo' => $this->comParticipante($participante, fn (Participante $quem): string => $this->saldo($bolao, $quem)),
            'jogos' => $this->jogos($bolao),
            'ajuda' => $this->ajuda($bolao),
            default => 'Não conheço esse comando. Envie /ajuda para ver a lista.',
        };
    }

    private function participante(Bolao $bolao, string $telefone): ?Participante
    {
        $chave = Whatsapp::chaveDoTelefone($telefone);

        return $bolao->participantes()->whereNotNull('telefone')->get()
            ->first(fn (Participante $participante): bool => Whatsapp::chaveDoTelefone($participante->telefone) === $chave);
    }

    /**
     * @param  callable(Participante): string  $acao
     */
    private function comParticipante(?Participante $participante, callable $acao): string
    {
        return match (true) {
            $participante === null => self::PRECISA_ENTRAR,
            ! $participante->ativo => 'Sua participação está desativada. Fale com o organizador do bolão.',
            default => $acao($participante),
        };
    }

    private function entrar(Bolao $bolao, string $telefone, ?string $nome): string
    {
        try {
            return $this->divisao->aoMudarCotas($bolao, fn (): string => $this->cadastrar($bolao, $telefone, $nome));
        } catch (DivisaoDeCotasException) {
            return 'No momento não há cotas disponíveis neste bolão, porque cada cota precisa valer pelo menos uma aposta simples. Fale com o organizador.';
        }
    }

    private function cadastrar(Bolao $bolao, string $telefone, ?string $nome): string
    {
        $existente = $this->participante($bolao, $telefone);

        if ($existente !== null) {
            return $this->comParticipante($existente, fn (Participante $quem): string => "{$quem->nome}, você já está no bolão. Envie /saldo para ver a sua situação.");
        }

        $novo = $bolao->participantes()->create(['nome' => trim((string) $nome) ?: $telefone, 'telefone' => $telefone]);

        return "Oi, {$novo->nome}! Você entrou no bolão {$bolao->nome}.\n\n"
            ."A cota é de {$this->moeda((float) $bolao->cota_base)}. Depois de pagar, avise aqui com /pagar e o valor. Exemplo: /pagar {$this->exemploDeValor($bolao)}";
    }

    private function pagar(Bolao $bolao, Participante $participante, string $argumento, string $mensagemId): string
    {
        $valor = $this->interpretarValor($argumento);

        if ($valor === null) {
            return "Não entendi o valor. Use assim: /pagar {$this->exemploDeValor($bolao)}";
        }

        $jaAvisado = PagamentoPendente::where('mensagem_id', $mensagemId)->exists();

        if (! $jaAvisado && $bolao->pagamentosPendentes()->where('participante_id', $participante->id)->count() >= self::MAXIMO_DE_PENDENTES) {
            return 'Você já tem vários pagamentos esperando confirmação. Aguarde o organizador conferir.';
        }

        $bolao->pagamentosPendentes()->createOrFirst(['mensagem_id' => $mensagemId], ['participante_id' => $participante->id, 'valor' => $valor]);

        return "{$participante->nome}, anotei o seu aviso de pagamento de {$this->moeda($valor)}. Ele entra no seu saldo quando o organizador confirmar.";
    }

    private function saldo(Bolao $bolao, Participante $participante): string
    {
        $devido = $participante->valorDevido($bolao);
        $pago = $participante->totalPagoNoConcursoAtual($bolao);
        $aguardando = (float) $bolao->pagamentosPendentes()->where('participante_id', $participante->id)->sum('valor');
        $falta = round($devido - $pago, 2);

        return implode("\n", array_filter([
            "{$participante->nome}, sua situação".($bolao->concurso_atual === null ? '' : " no concurso {$bolao->concurso_atual}").':',
            "Cotas: {$participante->quantidade_cotas} ({$this->moeda($devido)})",
            "Pago: {$this->moeda($pago)}",
            $aguardando > 0 ? "Esperando confirmação: {$this->moeda($aguardando)}" : null,
            $falta > 0 ? "Falta: {$this->moeda($falta)}" : 'Tudo pago. Obrigado!',
        ]));
    }

    private function jogos(Bolao $bolao): string
    {
        $jogos = $bolao->jogosDoConcursoAtual()->where('ativo', true)->orderBy('id')->get();

        if ($jogos->isEmpty()) {
            return 'Ainda não há jogos cadastrados para este concurso.';
        }

        return 'Jogos do bolão'.($bolao->concurso_atual === null ? '' : " para o concurso {$bolao->concurso_atual}").":\n"
            .$jogos->map(fn (Jogo $jogo, int $indice): string => ($indice + 1).") {$jogo->numeros}")->implode("\n");
    }

    private function ajuda(Bolao $bolao): string
    {
        return implode("\n", [
            "Comandos do bolão {$bolao->nome}:",
            '/entrar: participar do bolão',
            "/pagar e o valor: avisar um pagamento. Exemplo: /pagar {$this->exemploDeValor($bolao)}",
            '/saldo: ver quanto você já pagou',
            '/jogos: ver os jogos do concurso',
        ]);
    }

    /**
     * Aceita 25, 25,50, 25.50, R$ 25,00 e 1.250,00.
     */
    private function interpretarValor(string $texto): ?float
    {
        if (preg_match('/^(?:R\$)?\s*(\d{1,3}(?:\.\d{3})+|\d+)(?:[.,](\d{1,2}))?(?:\s*reais)?$/iu', trim($texto), $partes) !== 1) {
            return null;
        }

        $valor = (float) (str_replace('.', '', $partes[1]).'.'.($partes[2] ?? '0'));

        return $valor > 0 && $valor <= self::VALOR_MAXIMO ? $valor : null;
    }

    private function exemploDeValor(Bolao $bolao): string
    {
        $cota = (float) $bolao->cota_base;

        return number_format($cota, fmod($cota, 1.0) === 0.0 ? 0 : 2, ',', '');
    }

    private function moeda(float $valor): string
    {
        return str_replace("\u{00A0}", ' ', Number::currency($valor, 'BRL', 'pt_BR'));
    }
}
