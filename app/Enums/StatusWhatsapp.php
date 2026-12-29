<?php

namespace App\Enums;

enum StatusWhatsapp: string
{
    case Desconectado = 'desconectado';
    case Iniciando = 'iniciando';
    case AguardandoQr = 'aguardando_qr';
    case Conectado = 'conectado';
    case RequerPasskey = 'requer_passkey';
    case Falhou = 'falhou';

    /**
     * @param  ?string  $status  Status da sessão no WAHA; null quando ela não existe.
     */
    public static function doWaha(?string $status): self
    {
        return match ($status) {
            null, 'STOPPED' => self::Desconectado,
            'STARTING' => self::Iniciando,
            'SCAN_QR_CODE' => self::AguardandoQr,
            'WORKING' => self::Conectado,
            'PASSKEY_REQUIRED', 'PASSKEY_CONFIRMATION_REQUIRED' => self::RequerPasskey,
            default => self::Falhou,
        };
    }
}
