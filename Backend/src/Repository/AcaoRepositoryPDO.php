<?php
namespace App\Repository;

use App\Models\AcaoComemorativa;
use App\Database\Connection;
use PDO;

class AcaoRepositoryPDO implements AcaoRepositoryInterface
{
    private PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Connection::obter();
    }

    private function hidratar(array $linha): AcaoComemorativa
    {
        return new AcaoComemorativa(
            id: (int) ($linha['acao_id'] ?? $linha['id'] ?? 0),
            pessoaId: (int) ($linha['pessoa_id'] ?? 0),
            tipoAcao: (string) ($linha['tipo_acao'] ?? 'Outra Ação'),
            descricao: (string) ($linha['descricao'] ?? ''),
            responsavel: (string) ($linha['responsavel'] ?? 'RH'),
            dataPlanejada: new \DateTimeImmutable((string) ($linha['data_planejada'] ?? 'today')),
            orcamento: (float) ($linha['orcamento'] ?? 0.0),
            status: (string) ($linha['status'] ?? 'Planejada'),
            criadoEm: isset($linha['criado_em']) ? new \DateTimeImmutable((string) $linha['criado_em']) : null,
            pessoaNome: $linha['pessoa_nome'] ?? null
        );
    }

    public function all(): array
    {
        $sql = 'SELECT ac.*, p.nome AS pessoa_nome
                FROM tbAcoesComemorativas ac
                LEFT JOIN tbPessoas p ON p.pessoa_id = ac.pessoa_id
                ORDER BY ac.data_planejada ASC';
        $instrucao = $this->pdo->query($sql);
        return array_map([$this, 'hidratar'], $instrucao->fetchAll());
    }

    public function find(int $id): ?AcaoComemorativa
    {
        $sql = 'SELECT ac.*, p.nome AS pessoa_nome
                FROM tbAcoesComemorativas ac
                LEFT JOIN tbPessoas p ON p.pessoa_id = ac.pessoa_id
                WHERE ac.acao_id = ?';
        $instrucao = $this->pdo->prepare($sql);
        $instrucao->execute([$id]);
        $linha = $instrucao->fetch();
        return $linha ? $this->hidratar($linha) : null;
    }

    public function save(AcaoComemorativa $acao): void
    {
        if ($acao->id > 0) {
            $sql = 'UPDATE tbAcoesComemorativas SET
                        pessoa_id = :pessoaId,
                        tipo_acao = :tipoAcao,
                        descricao = :descricao,
                        responsavel = :responsavel,
                        data_planejada = :dataPlanejada,
                        orcamento = :orcamento,
                        status = :status
                    WHERE acao_id = :id';
            $instrucao = $this->pdo->prepare($sql);
            $instrucao->execute([
                'pessoaId' => $acao->pessoaId,
                'tipoAcao' => $acao->tipoAcao,
                'descricao' => $acao->descricao,
                'responsavel' => $acao->responsavel,
                'dataPlanejada' => $acao->dataPlanejada->format('Y-m-d'),
                'orcamento' => $acao->orcamento,
                'status' => $acao->status,
                'id' => $acao->id,
            ]);
        } else {
            $sql = 'INSERT INTO tbAcoesComemorativas
                        (pessoa_id, tipo_acao, descricao, responsavel, data_planejada, orcamento, status)
                    VALUES
                        (:pessoaId, :tipoAcao, :descricao, :responsavel, :dataPlanejada, :orcamento, :status)';
            $instrucao = $this->pdo->prepare($sql);
            $instrucao->execute([
                'pessoaId' => $acao->pessoaId,
                'tipoAcao' => $acao->tipoAcao,
                'descricao' => $acao->descricao,
                'responsavel' => $acao->responsavel,
                'dataPlanejada' => $acao->dataPlanejada->format('Y-m-d'),
                'orcamento' => $acao->orcamento,
                'status' => $acao->status,
            ]);
            $acao->id = (int) $this->pdo->lastInsertId();
        }
    }

    public function delete(int $id): bool
    {
        $instrucao = $this->pdo->prepare('DELETE FROM tbAcoesComemorativas WHERE acao_id = ?');
        $instrucao->execute([$id]);
        return $instrucao->rowCount() > 0;
    }

    public function porPessoa(int $pessoaId): array
    {
        $sql = 'SELECT ac.*, p.nome AS pessoa_nome
                FROM tbAcoesComemorativas ac
                LEFT JOIN tbPessoas p ON p.pessoa_id = ac.pessoa_id
                WHERE ac.pessoa_id = ?
                ORDER BY ac.data_planejada ASC';
        $instrucao = $this->pdo->prepare($sql);
        $instrucao->execute([$pessoaId]);
        return array_map([$this, 'hidratar'], $instrucao->fetchAll());
    }

    public function porStatus(string $status): array
    {
        $sql = 'SELECT ac.*, p.nome AS pessoa_nome
                FROM tbAcoesComemorativas ac
                LEFT JOIN tbPessoas p ON p.pessoa_id = ac.pessoa_id
                WHERE LOWER(ac.status) = LOWER(?)
                ORDER BY ac.data_planejada ASC';
        $instrucao = $this->pdo->prepare($sql);
        $instrucao->execute([$status]);
        return array_map([$this, 'hidratar'], $instrucao->fetchAll());
    }
}
