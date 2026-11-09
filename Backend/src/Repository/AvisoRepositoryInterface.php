<?php
namespace App\Repository;

use App\Models\Aviso;

interface AvisoRepositoryInterface
{
    public function all(): array;
    public function save(Aviso $aviso): void;
    public function proximoId(): int;
    public function porPessoa(int $pessoaId): array;
    public function porTipo(int $avisoTipoId): array;
    public function porAtor(string $ator): array;
}
