<?php
namespace App\Repository;

use App\Models\AcaoComemorativa;

class AcaoRepositoryMemoria implements AcaoRepositoryInterface
{
    private array $acoes = [];
    private int $proximoId = 1;

    public function all(): array
    {
        $lista = array_values($this->acoes);
        usort($lista, fn(AcaoComemorativa $itemA, AcaoComemorativa $itemB) => $itemB->dataPlanejada <=> $itemA->dataPlanejada);
        return $lista;
    }

    public function find(int $id): ?AcaoComemorativa
    {
        return $this->acoes[$id] ?? null;
    }

    public function save(AcaoComemorativa $acao): void
    {
        if ($acao->id <= 0) {
            $acao->id = $this->proximoId++;
        } else if ($acao->id >= $this->proximoId) {
            $this->proximoId = $acao->id + 1;
        }
        $this->acoes[$acao->id] = $acao;
    }

    public function delete(int $id): bool
    {
        if (isset($this->acoes[$id])) {
            unset($this->acoes[$id]);
            return true;
        }
        return false;
    }

    public function porPessoa(int $pessoaId): array
    {
        $filtrados = array_filter($this->acoes, fn(AcaoComemorativa $itemA) => $itemA->pessoaId === $pessoaId);
        usort($filtrados, fn(AcaoComemorativa $itemA, AcaoComemorativa $itemB) => $itemB->dataPlanejada <=> $itemA->dataPlanejada);
        return array_values($filtrados);
    }

    public function porStatus(string $status): array
    {
        $filtrados = array_filter($this->acoes, fn(AcaoComemorativa $itemA) => strtolower($itemA->status) === strtolower($status));
        usort($filtrados, fn(AcaoComemorativa $itemA, AcaoComemorativa $itemB) => $itemB->dataPlanejada <=> $itemA->dataPlanejada);
        return array_values($filtrados);
    }
}
