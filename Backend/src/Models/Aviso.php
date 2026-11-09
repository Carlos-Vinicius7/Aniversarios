<?php
namespace App\Models;

class Aviso
{
    public function __construct(
        public int $id,
        public string $aviso,
        public int $pessoaId,
        public int $avisoTipoId,
        public string $observacao,
        public \DateTimeImmutable $atualizadoEm,
        public string $ator = 'Sistema',
        public string $canal = 'Sistema',
        public ?string $pessoaNome = null
    ) {}

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'aviso' => $this->aviso,
            'pessoaId' => $this->pessoaId,
            'pessoaNome' => $this->pessoaNome,
            'avisoTipoId' => $this->avisoTipoId,
            'tipoDescricao' => AvisoTipo::nomeDoTipo($this->avisoTipoId),
            'observacao' => $this->observacao,
            'ator' => $this->ator,
            'canal' => $this->canal,
            'atualizadoEm' => $this->atualizadoEm->format('Y-m-d H:i:s'),
            'data' => $this->atualizadoEm->format('d/m/Y H:i'),
        ];
    }
}
