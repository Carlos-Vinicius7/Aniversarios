<?php
namespace App\Models;

class PreferenciaCelebracao
{
    public function __construct(
        public int $pessoaId,
        public bool $consentimento,
        public string $canalPreferido = 'WhatsApp',
        public int $diasAntecedencia = 3,
        public string $observacoes = ''
    ) {}

    public function toArray(): array
    {
        return [
            'pessoaId' => $this->pessoaId,
            'consentimento' => $this->consentimento,
            'canalPreferido' => $this->canalPreferido,
            'diasAntecedencia' => $this->diasAntecedencia,
            'observacoes' => $this->observacoes,
        ];
    }
}
