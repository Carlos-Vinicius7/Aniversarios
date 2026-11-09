<?php
namespace App\Service;

use App\Models\Pessoa;
use App\Models\Ator;
use App\Repository\PessoaRepositoryInterface;
use DateTimeImmutable;

class PessoaService
{
    public function __construct(private PessoaRepositoryInterface $repositorioPessoa) {}

    /**
     * Caso de Uso 1: Cadastrar Pessoa / Contato
     * Atores autorizados: RH, Gestor, Admin
     */
    public function cadastrar(array $dados, string $ator = Ator::RH): Pessoa
    {
        $nome = trim((string)($dados['nome'] ?? ''));
        if ($nome === '') {
            throw new \InvalidArgumentException('O nome da pessoa é obrigatório.');
        }

        $textoNascimento = (string)($dados['nascimento'] ?? $dados['dataNascimento'] ?? '');
        if ($textoNascimento === '') {
            throw new \InvalidArgumentException('A data de nascimento é obrigatória.');
        }
        $nascimento = new DateTimeImmutable($textoNascimento);

        $pessoaTipoId = (int)($dados['pessoaTipoId'] ?? $dados['tipoId'] ?? 1);
        $email = trim((string)($dados['email'] ?? ''));
        $telefone = trim((string)($dados['telefone'] ?? ''));
        $cargo = trim((string)($dados['cargo'] ?? ''));
        $departamento = trim((string)($dados['departamento'] ?? $dados['equipe'] ?? ''));
        $gestor = trim((string)($dados['gestorResponsavel'] ?? $dados['gestor'] ?? ''));
        $consentimento = isset($dados['consentimento']) ? (bool)$dados['consentimento'] : true;
        $canal = (string)($dados['canalPreferido'] ?? 'WhatsApp');
        $diasAntecedencia = (int)($dados['diasAntecedencia'] ?? 3);
        $observacoes = (string)($dados['observacoesCelebracao'] ?? '');
        $grupoDescricao = (string)($dados['grupo'] ?? '');

        $pessoa = new Pessoa(
            id: 0,
            nome: $nome,
            email: $email,
            telefone: $telefone,
            nascimento: $nascimento,
            pessoaTipoId: $pessoaTipoId,
            cargo: $cargo,
            departamento: $departamento,
            gestorResponsavel: $gestor,
            consentimento: $consentimento,
            canalPreferido: $canal,
            diasAntecedencia: $diasAntecedencia,
            observacoesCelebracao: $observacoes,
            grupoDescricao: $grupoDescricao !== '' ? $grupoDescricao : null
        );

        $this->repositorioPessoa->save($pessoa);
        return $pessoa;
    }

    /**
     * Caso de Uso 2: Registrar / Editar Data de Aniversário
     * Controle anual recorrente
     */
    public function editarAniversario(int $id, string $dataNova, string $ator = Ator::RH): Pessoa
    {
        $pessoa = $this->repositorioPessoa->find($id);
        if (!$pessoa) {
            throw new \InvalidArgumentException('Pessoa não encontrada.');
        }

        $pessoa->nascimento = new DateTimeImmutable($dataNova);
        $this->repositorioPessoa->save($pessoa);
        return $pessoa;
    }

    /**
     * Atualização completa dos dados da pessoa
     */
    public function atualizar(int $id, array $dados, string $ator = Ator::RH): Pessoa
    {
        $pessoa = $this->repositorioPessoa->find($id);
        if (!$pessoa) {
            throw new \InvalidArgumentException('Pessoa não encontrada.');
        }

        if (!empty($dados['nome'])) {
            $pessoa->nome = trim((string)$dados['nome']);
        }
        if (!empty($dados['nascimento']) || !empty($dados['dataNascimento'])) {
            $nasc = (string)($dados['nascimento'] ?? $dados['dataNascimento']);
            $pessoa->nascimento = new DateTimeImmutable($nasc);
        }
        if (isset($dados['email'])) {
            $pessoa->email = trim((string)$dados['email']);
        }
        if (isset($dados['telefone'])) {
            $pessoa->telefone = trim((string)$dados['telefone']);
        }
        if (isset($dados['pessoaTipoId'])) {
            $pessoa->pessoaTipoId = (int)$dados['pessoaTipoId'];
        }
        if (isset($dados['cargo'])) {
            $pessoa->cargo = trim((string)$dados['cargo']);
        }
        if (isset($dados['departamento']) || isset($dados['equipe'])) {
            $pessoa->departamento = trim((string)($dados['departamento'] ?? $dados['equipe']));
        }
        if (isset($dados['gestorResponsavel'])) {
            $pessoa->gestorResponsavel = trim((string)$dados['gestorResponsavel']);
        }
        if (isset($dados['consentimento'])) {
            $pessoa->consentimento = (bool)$dados['consentimento'];
        }
        if (isset($dados['canalPreferido'])) {
            $pessoa->canalPreferido = (string)$dados['canalPreferido'];
        }
        if (isset($dados['diasAntecedencia'])) {
            $pessoa->diasAntecedencia = (int)$dados['diasAntecedencia'];
        }
        if (isset($dados['observacoesCelebracao'])) {
            $pessoa->observacoesCelebracao = (string)$dados['observacoesCelebracao'];
        }
        if (isset($dados['grupo'])) {
            $pessoa->grupoDescricao = (string)$dados['grupo'];
        }

        $this->repositorioPessoa->save($pessoa);
        return $pessoa;
    }

    public function excluir(int $id, string $ator = Ator::RH): bool
    {
        return $this->repositorioPessoa->delete($id);
    }

    public function obter(int $id): ?Pessoa
    {
        return $this->repositorioPessoa->find($id);
    }

    public function listarTodos(): array
    {
        return $this->repositorioPessoa->all();
    }

    /**
     * Caso de Uso 9: Buscar / Filtrar Pessoas e Datas
     * Filtros por equipe, cargo ou mês
     */
    public function buscarFiltrar(
        ?string $termo = null,
        ?int $mes = null,
        ?int $pessoaTipoId = null,
        ?string $equipe = null,
        ?string $cargo = null
    ): array {
        return $this->repositorioPessoa->filtrar($termo, $mes, $pessoaTipoId, $equipe, $cargo);
    }
}
