<?php
namespace App\Repository;

use App\Models\Pessoa;
use App\Database\Connection;
use PDO;

class PessoaRepositoryPDO implements PessoaRepositoryInterface
{
    private PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Connection::obter();
    }

    private function hidratar(array $linha): Pessoa
    {
        $id = (int) ($linha['pessoa_id'] ?? $linha['id'] ?? 0);
        return new Pessoa(
            id: $id,
            nome: (string) ($linha['nome'] ?? ''),
            email: (string) ($linha['email'] ?? $linha['login'] ?? ''),
            telefone: (string) ($linha['telefone'] ?? ''),
            nascimento: new \DateTimeImmutable((string) ($linha['nascimento'] ?? 'now')),
            pessoaTipoId: (int) ($linha['pessoa_tipo_id'] ?? 1),
            cargo: (string) ($linha['cargo'] ?? ''),
            departamento: (string) ($linha['departamento'] ?? $linha['equipe'] ?? ''),
            gestorResponsavel: (string) ($linha['gestor_responsavel'] ?? ''),
            consentimento: isset($linha['consentimento']) ? (bool) $linha['consentimento'] : true,
            canalPreferido: (string) ($linha['canal_preferido'] ?? 'WhatsApp'),
            diasAntecedencia: isset($linha['dias_antecedencia']) ? (int) $linha['dias_antecedencia'] : 3,
            observacoesCelebracao: (string) ($linha['observacoes_celebracao'] ?? ''),
            grupoDescricao: $linha['grupo_descricao'] ?? $linha['grupo'] ?? null
        );
    }

    public function all(): array
    {
        $sql = 'SELECT p.*, t.descricao AS grupo_descricao
                FROM tbPessoas p
                LEFT JOIN tbPessoaTipo t ON t.pessoa_tipo_id = p.pessoa_tipo_id
                ORDER BY p.nome';
        $instrucao = $this->pdo->query($sql);
        return array_map([$this, 'hidratar'], $instrucao->fetchAll());
    }

    public function find(int $id): ?Pessoa
    {
        $sql = 'SELECT p.*, t.descricao AS grupo_descricao
                FROM tbPessoas p
                LEFT JOIN tbPessoaTipo t ON t.pessoa_tipo_id = p.pessoa_tipo_id
                WHERE p.pessoa_id = ?';
        $instrucao = $this->pdo->prepare($sql);
        $instrucao->execute([$id]);
        $linha = $instrucao->fetch();
        return $linha ? $this->hidratar($linha) : null;
    }

    public function save(Pessoa $pessoa): void
    {
        // Verifica se a tabela já possui as novas colunas
        $possuiColunasExtras = $this->temColunaCargo();

        if ($pessoa->id > 0) {
            if ($possuiColunasExtras) {
                $sql = 'UPDATE tbPessoas SET
                            nome = :nome,
                            email = :email,
                            telefone = :telefone,
                            nascimento = :nascimento,
                            pessoa_tipo_id = :tipoId,
                            cargo = :cargo,
                            departamento = :departamento,
                            gestor_responsavel = :gestor,
                            consentimento = :consentimento,
                            canal_preferido = :canal,
                            dias_antecedencia = :dias,
                            observacoes_celebracao = :obs,
                            atualizado_em = CURRENT_DATE()
                        WHERE pessoa_id = :id';
                $instrucao = $this->pdo->prepare($sql);
                $instrucao->execute([
                    'nome' => $pessoa->nome,
                    'email' => $pessoa->email,
                    'telefone' => $pessoa->telefone,
                    'nascimento' => $pessoa->nascimento->format('Y-m-d'),
                    'tipoId' => $pessoa->pessoaTipoId,
                    'cargo' => $pessoa->cargo,
                    'departamento' => $pessoa->departamento,
                    'gestor' => $pessoa->gestorResponsavel,
                    'consentimento' => (int) $pessoa->consentimento,
                    'canal' => $pessoa->canalPreferido,
                    'dias' => $pessoa->diasAntecedencia,
                    'obs' => $pessoa->observacoesCelebracao,
                    'id' => $pessoa->id,
                ]);
            } else {
                $sql = 'UPDATE tbPessoas SET
                            nome = :nome,
                            nascimento = :nascimento,
                            pessoa_tipo_id = :tipoId,
                            telefone = :telefone,
                            atualizado_em = CURRENT_DATE()
                        WHERE pessoa_id = :id';
                $instrucao = $this->pdo->prepare($sql);
                $instrucao->execute([
                    'nome' => $pessoa->nome,
                    'nascimento' => $pessoa->nascimento->format('Y-m-d'),
                    'tipoId' => $pessoa->pessoaTipoId,
                    'telefone' => $pessoa->telefone,
                    'id' => $pessoa->id,
                ]);
            }
        } else {
            if ($possuiColunasExtras) {
                $sql = 'INSERT INTO tbPessoas
                            (nome, email, telefone, nascimento, pessoa_tipo_id, cargo, departamento, gestor_responsavel, consentimento, canal_preferido, dias_antecedencia, observacoes_celebracao, atualizado_em)
                        VALUES
                            (:nome, :email, :telefone, :nascimento, :tipoId, :cargo, :departamento, :gestor, :consentimento, :canal, :dias, :obs, CURRENT_DATE())';
                $instrucao = $this->pdo->prepare($sql);
                $instrucao->execute([
                    'nome' => $pessoa->nome,
                    'email' => $pessoa->email,
                    'telefone' => $pessoa->telefone,
                    'nascimento' => $pessoa->nascimento->format('Y-m-d'),
                    'tipoId' => $pessoa->pessoaTipoId,
                    'cargo' => $pessoa->cargo,
                    'departamento' => $pessoa->departamento,
                    'gestor' => $pessoa->gestorResponsavel,
                    'consentimento' => (int) $pessoa->consentimento,
                    'canal' => $pessoa->canalPreferido,
                    'dias' => $pessoa->diasAntecedencia,
                    'obs' => $pessoa->observacoesCelebracao,
                ]);
            } else {
                $sql = 'INSERT INTO tbPessoas
                            (nome, nascimento, telefone, pessoa_tipo_id, atualizado_em)
                        VALUES
                            (:nome, :nascimento, :telefone, :tipoId, CURRENT_DATE())';
                $instrucao = $this->pdo->prepare($sql);
                $instrucao->execute([
                    'nome' => $pessoa->nome,
                    'nascimento' => $pessoa->nascimento->format('Y-m-d'),
                    'telefone' => $pessoa->telefone,
                    'tipoId' => $pessoa->pessoaTipoId,
                ]);
            }
            $pessoa->id = (int) $this->pdo->lastInsertId();
        }
    }

    public function delete(int $id): bool
    {
        $instrucao = $this->pdo->prepare('DELETE FROM tbPessoas WHERE pessoa_id = ?');
        $instrucao->execute([$id]);
        return $instrucao->rowCount() > 0;
    }

    public function filtrar(
        ?string $nome = null,
        ?int $mes = null,
        ?int $pessoaTipoId = null,
        ?string $equipe = null,
        ?string $cargo = null
    ): array {
        $sql = 'SELECT p.*, t.descricao AS grupo_descricao
                FROM tbPessoas p
                LEFT JOIN tbPessoaTipo t ON t.pessoa_tipo_id = p.pessoa_tipo_id
                WHERE 1=1';
        $parametros = [];

        if ($nome !== null && $nome !== '') {
            $sql .= ' AND (p.nome LIKE :nome OR p.email LIKE :nome_email)';
            $parametros['nome'] = "%{$nome}%";
            $parametros['nome_email'] = "%{$nome}%";
        }
        if ($mes !== null && $mes > 0) {
            $sql .= ' AND MONTH(p.nascimento) = :mes';
            $parametros['mes'] = $mes;
        }
        if ($pessoaTipoId !== null && $pessoaTipoId > 0) {
            $sql .= ' AND p.pessoa_tipo_id = :tipoId';
            $parametros['tipoId'] = $pessoaTipoId;
        }

        $possuiExtras = $this->temColunaCargo();
        if ($possuiExtras) {
            if ($equipe !== null && $equipe !== '') {
                $sql .= ' AND p.departamento = :equipe';
                $parametros['equipe'] = $equipe;
            }
            if ($cargo !== null && $cargo !== '') {
                $sql .= ' AND p.cargo LIKE :cargo';
                $parametros['cargo'] = "%{$cargo}%";
            }
        }

        $sql .= ' ORDER BY p.nome';
        $instrucao = $this->pdo->prepare($sql);
        $instrucao->execute($parametros);
        return array_map([$this, 'hidratar'], $instrucao->fetchAll());
    }

    private ?bool $possuiColunasExtras = null;
    private function temColunaCargo(): bool
    {
        if ($this->possuiColunasExtras !== null) {
            return $this->possuiColunasExtras;
        }
        try {
            $instrucao = $this->pdo->query("SHOW COLUMNS FROM tbPessoas LIKE 'cargo'");
            $this->possuiColunasExtras = (bool) $instrucao->fetch();
        } catch (\Throwable) {
            $this->possuiColunasExtras = false;
        }
        return $this->possuiColunasExtras;
    }
}
