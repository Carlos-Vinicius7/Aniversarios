<?php
namespace App\Repository;

use App\Models\Aviso;

class AvisoRepositoryMemoria implements AvisoRepositoryInterface
{
    private array $avisos = [];
    private int $proximoId = 1;

    public function all(): array
    {
        // Ordenado do mais recente para o mais antigo
        $lista = array_values($this->avisos);
        usort($lista, fn(Aviso $itemA, Aviso $itemB) => $itemB->atualizadoEm <=> $itemA->atualizadoEm);
        return $lista;
    }

    public function save(Aviso $aviso): void
    {
        if ($aviso->id <= 0) {
            $aviso->id = $this->proximoId++;
        } else if ($aviso->id >= $this->proximoId) {
            $this->proximoId = $aviso->id + 1;
        }
        $this->avisos[$aviso->id] = $aviso;
    }

    public function proximoId(): int
    {
        return $this->proximoId;
    }

    public function porPessoa(int $pessoaId): array
    {
        $filtrados = array_filter($this->avisos, fn(Aviso $itemA) => $itemA->pessoaId === $pessoaId);
        usort($filtrados, fn(Aviso $itemA, Aviso $itemB) => $itemB->atualizadoEm <=> $itemA->atualizadoEm);
        return array_values($filtrados);
    }

    public function porTipo(int $avisoTipoId): array
    {
        $filtrados = array_filter($this->avisos, fn(Aviso $itemA) => $itemA->avisoTipoId === $avisoTipoId);
        usort($filtrados, fn(Aviso $itemA, Aviso $itemB) => $itemB->atualizadoEm <=> $itemA->atualizadoEm);
        return array_values($filtrados);
    }

    public function porAtor(string $ator): array
    {
        $filtrados = array_filter($this->avisos, fn(Aviso $itemA) => strtolower($itemA->ator) === strtolower($ator));
        usort($filtrados, fn(Aviso $itemA, Aviso $itemB) => $itemB->atualizadoEm <=> $itemA->atualizadoEm);
        return array_values($filtrados);
    }
}
