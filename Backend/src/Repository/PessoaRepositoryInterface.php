<?php
namespace App\Repository;

use App\Models\Pessoa;

interface PessoaRepositoryInterface
{
    public function all(): array;
    public function find(int $id): ?Pessoa;
    public function save(Pessoa $pessoa): void;
    public function delete(int $id): bool;
    public function filtrar(
        ?string $nome = null,
        ?int $mes = null,
        ?int $pessoaTipoId = null,
        ?string $equipe = null,
        ?string $cargo = null
    ): array;
}
