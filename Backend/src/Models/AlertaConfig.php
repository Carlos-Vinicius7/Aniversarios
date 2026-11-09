<?php
namespace App\Models;

class AlertaConfig
{
    public function __construct(
        public int $id,
        public int $pessoaId,
        public int $diasAntecedencia = 3,
        public string $horario = '09:00',
        public array $responsaveis = ['RH', 'Gestor'],
        public array $canais = ['E-mail', 'WhatsApp']
    ) {}

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'pessoaId' => $this->pessoaId,
            'diasAntecedencia' => $this->diasAntecedencia,
            'horario' => $this->horario,
            'responsaveis' => $this->responsaveis,
            'canais' => $this->canais,
        ];
    }
}

