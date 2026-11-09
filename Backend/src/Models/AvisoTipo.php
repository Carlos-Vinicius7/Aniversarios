<?php
namespace App\Models;

class AvisoTipo
{
    public const ALERTA = 1;
    public const NOTIFICACAO = 2;
    public const MENSAGEM = 3;
    public const ACAO = 4;

    public function __construct(public int $id, public string $descricao) {}

    public static function nomeDoTipo(int $tipoId): string
    {
        return match ($tipoId) {
            self::ALERTA => 'Alerta',
            self::NOTIFICACAO => 'Notificação aos Responsáveis',
            self::MENSAGEM => 'Mensagem ao Aniversariante',
            self::ACAO => 'Ação Comemorativa',
            default => 'Aviso',
        };
    }
}
