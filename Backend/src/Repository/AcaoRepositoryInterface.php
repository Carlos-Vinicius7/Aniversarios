<?php
namespace App\Repository;

use App\Models\AcaoComemorativa;

interface AcaoRepositoryInterface
{
    public function all(): array;
    public function find(int $id): ?AcaoComemorativa;
    public function save(AcaoComemorativa $acao): void;
    public function delete(int $id): bool;
    public function porPessoa(int $pessoaId): array;
    public function porStatus(string $status): array;
}

