<?php
namespace App\Repository;

use App\Models\Aviso;
use App\Database\Connection;
use PDO;

class AvisoRepositoryPDO implements AvisoRepositoryInterface
{
    private PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Connection::obter();
    }

    private function hidratar(array $linha): Aviso
    {
        $id = (int) ($linha['aviso_id'] ?? $linha['id'] ?? 0);
        return new Aviso(
            id: $id,
            aviso: (string) ($linha['aviso'] ?? ''),
            pessoaId: (int) ($linha['pessoa_id'] ?? 0),
            avisoTipoId: (int) ($linha['aviso_tipo_id'] ?? 1),
            observacao: (string) ($linha['observacao'] ?? ''),
            atualizadoEm: new \DateTimeImmutable((string) ($linha['atualizado_em'] ?? 'now')),
            ator: (string) ($linha['ator'] ?? 'Sistema'),
            canal: (string) ($linha['canal'] ?? 'Sistema'),
            pessoaNome: $linha['pessoa_nome'] ?? null
        );
    }

    public function all(): array
    {
        $sql = 'SELECT a.*, p.nome AS pessoa_nome
                FROM tbAvisos a
                LEFT JOIN tbPessoas p ON p.pessoa_id = a.pessoa_id
                ORDER BY a.atualizado_em DESC';
        $instrucao = $this->pdo->query($sql);
        return array_map([$this, 'hidratar'], $instrucao->fetchAll());
    }

    public function save(Aviso $aviso): void
    {
        $possuiAtor = $this->temColunaAtor();
        if ($possuiAtor) {
            $sql = 'INSERT INTO tbAvisos (aviso, pessoa_id, aviso_tipo_id, observacao, ator, canal, atualizado_em)
                    VALUES (:aviso, :pessoaId, :avisoTipoId, :observacao, :ator, :canal, :atualizadoEm)';
            $instrucao = $this->pdo->prepare($sql);
            $instrucao->execute([
                'aviso' => $aviso->aviso,
                'pessoaId' => $aviso->pessoaId,
                'avisoTipoId' => $aviso->avisoTipoId,
                'observacao' => $aviso->observacao,
                'ator' => $aviso->ator,
                'canal' => $aviso->canal,
                'atualizadoEm' => $aviso->atualizadoEm->format('Y-m-d H:i:s'),
            ]);
        } else {
            $sql = 'INSERT INTO tbAvisos (aviso, pessoa_id, aviso_tipo_id, observacao, atualizado_em)
                    VALUES (:aviso, :pessoaId, :avisoTipoId, :observacao, :atualizadoEm)';
            $instrucao = $this->pdo->prepare($sql);
            $instrucao->execute([
                'aviso' => $aviso->aviso,
                'pessoaId' => $aviso->pessoaId,
                'avisoTipoId' => $aviso->avisoTipoId,
                'observacao' => $aviso->observacao,
                'atualizadoEm' => $aviso->atualizadoEm->format('Y-m-d H:i:s'),
            ]);
        }
        $aviso->id = (int) $this->pdo->lastInsertId();
    }

    public function proximoId(): int
    {
        return 0;
    }

    public function porPessoa(int $pessoaId): array
    {
        $instrucao = $this->pdo->prepare(
            'SELECT a.*, p.nome AS pessoa_nome
             FROM tbAvisos a
             LEFT JOIN tbPessoas p ON p.pessoa_id = a.pessoa_id
             WHERE a.pessoa_id = ?
             ORDER BY a.atualizado_em DESC'
        );
        $instrucao->execute([$pessoaId]);
        return array_map([$this, 'hidratar'], $instrucao->fetchAll());
    }

    public function porTipo(int $avisoTipoId): array
    {
        $instrucao = $this->pdo->prepare(
            'SELECT a.*, p.nome AS pessoa_nome
             FROM tbAvisos a
             LEFT JOIN tbPessoas p ON p.pessoa_id = a.pessoa_id
             WHERE a.aviso_tipo_id = ?
             ORDER BY a.atualizado_em DESC'
        );
        $instrucao->execute([$avisoTipoId]);
        return array_map([$this, 'hidratar'], $instrucao->fetchAll());
    }

    public function porAtor(string $ator): array
    {
        if (!$this->temColunaAtor()) {
            return [];
        }
        $instrucao = $this->pdo->prepare(
            'SELECT a.*, p.nome AS pessoa_nome
             FROM tbAvisos a
             LEFT JOIN tbPessoas p ON p.pessoa_id = a.pessoa_id
             WHERE LOWER(a.ator) = LOWER(?)
             ORDER BY a.atualizado_em DESC'
        );
        $instrucao->execute([$ator]);
        return array_map([$this, 'hidratar'], $instrucao->fetchAll());
    }

    private ?bool $possuiColunaAtor = null;
    private function temColunaAtor(): bool
    {
        if ($this->possuiColunaAtor !== null) {
            return $this->possuiColunaAtor;
        }
        try {
            $instrucao = $this->pdo->query("SHOW COLUMNS FROM tbAvisos LIKE 'ator'");
            $this->possuiColunaAtor = (bool) $instrucao->fetch();
        } catch (\Throwable) {
            $this->possuiColunaAtor = false;
        }
        return $this->possuiColunaAtor;
    }
}
