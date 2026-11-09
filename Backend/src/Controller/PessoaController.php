<?php
namespace App\Controller;

use App\Service\PessoaService;

class PessoaController
{
    public function __construct(private PessoaService $servico) {}

    public function cadastrar(array $dados): array
    {
        $pessoa = $this->servico->cadastrar($dados);
        return [
            'status' => 'criado',
            'pessoa' => $pessoa->toArray(),
        ];
    }

    public function editar(array $dados): array
    {
        $id = (int)($dados['id'] ?? 0);
        if (!empty($dados['data']) || !empty($dados['nascimento'])) {
            $dadosEntrada = (string)($dados['data'] ?? $dados['nascimento']);
            $this->servico->editarAniversario($id, $dadosEntrada);
        }
        $pessoa = $this->servico->atualizar($id, $dados);
        return [
            'status' => 'atualizado',
            'pessoa' => $pessoa->toArray(),
        ];
    }

    public function excluir(array $dados): array
    {
        $id = (int)($dados['id'] ?? 0);
        $sucesso = $this->servico->excluir($id);
        return [
            'status' => $sucesso ? 'excluído' : 'não encontrado',
        ];
    }

    public function buscar(array $consulta): array
    {
        $termo = $consulta['nome'] ?? $consulta['busca'] ?? null;
        $mes = isset($consulta['mes']) && $consulta['mes'] !== '' ? (int)$consulta['mes'] : null;
        $tipoId = isset($consulta['tipoId']) && $consulta['tipoId'] !== '' ? (int)$consulta['tipoId'] : null;
        $equipe = $consulta['equipe'] ?? $consulta['departamento'] ?? null;
        $cargo = $consulta['cargo'] ?? null;

        $pessoas = $this->servico->buscarFiltrar($termo, $mes, $tipoId, $equipe, $cargo);
        return array_map(fn($elementoAtual) => $elementoAtual->toArray(), array_values($pessoas));
    }

    public function listar(): array
    {
        $pessoas = $this->servico->listarTodos();
        return array_map(fn($elementoAtual) => $elementoAtual->toArray(), array_values($pessoas));
    }
}
