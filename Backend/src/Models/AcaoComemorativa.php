<?php
namespace App\Models;

class AcaoComemorativa
{
    public const TIPO_BRINDE = 'Brinde / Presente';
    public const TIPO_CARTAO = 'Cartão Comemorativo';
    public const TIPO_EVENTO = 'Bolo / Evento Interno';
    public const TIPO_ALMOCO = 'Almoço / Happy Hour';
    public const TIPO_OUTRO = 'Outra Ação';

    public const STATUS_PLANEJADA = 'Planejada';
    public const STATUS_EM_ANDAMENTO = 'Em Andamento';
    public const STATUS_CONCLUIDA = 'Concluída';
    public const STATUS_CANCELADA = 'Cancelada';

    public function __construct(
        public int $id,
        public int $pessoaId,
        public string $tipoAcao,
        public string $descricao,
        public string $responsavel,
        public \DateTimeImmutable $dataPlanejada,
        public float $orcamento = 0.0,
        public string $status = self::STATUS_PLANEJADA,
        public ?\DateTimeImmutable $criadoEm = null,
        public ?string $pessoaNome = null
    ) {
        $this->criadoEm ??= new \DateTimeImmutable();
    }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'pessoaId' => $this->pessoaId,
            'pessoaNome' => $this->pessoaNome,
            'tipoAcao' => $this->tipoAcao,
            'descricao' => $this->descricao,
            'responsavel' => $this->responsavel,
            'dataPlanejada' => $this->dataPlanejada->format('Y-m-d'),
            'dataPlanejadaBR' => $this->dataPlanejada->format('d/m/Y'),
            'orcamento' => $this->orcamento,
            'status' => $this->status,
            'criadoEm' => $this->criadoEm?->format('Y-m-d H:i:s'),
        ];
    }
}

