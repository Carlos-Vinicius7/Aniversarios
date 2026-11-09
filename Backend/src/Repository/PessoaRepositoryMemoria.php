<?php
namespace App\Repository;

use App\Models\Pessoa;

class PessoaRepositoryMemoria implements PessoaRepositoryInterface
{
    private array $pessoas = [];
    private int $proximoId = 1;

    public function __construct(array $pessoasIniciais = [])
    {
        foreach ($pessoasIniciais as $pessoa) {
            $this->save($pessoa);
        }
    }

    public function all(): array
    {
        return array_values($this->pessoas);
    }

    public function find(int $id): ?Pessoa
    {
        return $this->pessoas[$id] ?? null;
    }

    public function save(Pessoa $pessoa): void
    {
        if ($pessoa->id <= 0) {
            $pessoa->id = $this->proximoId++;
        } else if ($pessoa->id >= $this->proximoId) {
            $this->proximoId = $pessoa->id + 1;
        }
        $this->pessoas[$pessoa->id] = $pessoa;
    }

    public function delete(int $id): bool
    {
        if (isset($this->pessoas[$id])) {
            unset($this->pessoas[$id]);
            return true;
        }
        return false;
    }

    public function filtrar(
        ?string $nome = null,
        ?int $mes = null,
        ?int $pessoaTipoId = null,
        ?string $equipe = null,
        ?string $cargo = null
    ): array {
        return array_values(array_filter($this->pessoas, function (Pessoa $elementoAtual) use ($nome, $mes, $pessoaTipoId, $equipe, $cargo) {
            if ($nome !== null && $nome !== '') {
                $termo = strtolower($nome);
                $correspondeNome = str_contains(strtolower($elementoAtual->nome), $termo);
                $correspondeEmail = str_contains(strtolower($elementoAtual->email), $termo);
                if (!$correspondeNome && !$correspondeEmail) {
                    return false;
                }
            }
            if ($mes !== null && $mes > 0) {
                if ((int)$elementoAtual->nascimento->format('m') !== $mes) {
                    return false;
                }
            }
            if ($pessoaTipoId !== null && $pessoaTipoId > 0) {
                if ($elementoAtual->pessoaTipoId !== $pessoaTipoId) {
                    return false;
                }
            }
            if ($equipe !== null && $equipe !== '') {
                if (strtolower($elementoAtual->departamento) !== strtolower($equipe)) {
                    return false;
                }
            }
            if ($cargo !== null && $cargo !== '') {
                if (!str_contains(strtolower($elementoAtual->cargo), strtolower($cargo))) {
                    return false;
                }
            }
            return true;
        }));
    }
}
