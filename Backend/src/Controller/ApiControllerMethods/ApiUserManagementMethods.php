<?php
namespace App\Controller;

use App\ApiException;
use App\Database\Connection;
use App\Models\Ator;
use App\Models\Pessoa;
use App\Models\AvisoTipo;
use App\Models\AcaoComemorativa;
use App\Repository\PessoaRepositoryInterface;
use App\Repository\PessoaRepositoryPDO;
use App\Repository\PessoaRepositoryMemoria;
use App\Repository\AvisoRepositoryInterface;
use App\Repository\AvisoRepositoryPDO;
use App\Repository\AvisoRepositoryMemoria;
use App\Repository\AcaoRepositoryInterface;
use App\Repository\AcaoRepositoryPDO;
use App\Repository\AcaoRepositoryMemoria;
use App\Service\PessoaService;
use App\Service\AniversarioService;
use App\Service\PreferenciaService;
use App\Service\AvisoService;
use App\Service\NotificacaoCalendarioService;
use PDO;
use PDOException;
use DateTimeImmutable;

trait ApiUserManagementMethods
{
    private function selecionarAtor(array $dadosEntrada): array
    {
        $ator = (string)($dadosEntrada['ator'] ?? Ator::RH);
        if ($ator !== $this->atorAtual()) {
            throw new ApiException('O papel da conta não pode ser alterado por esta opção.', 403);
        }
        return [
            'status' => 'sucesso',
            'atorAtivo' => $this->atorAtual(),
        ];
    }

    private function listarUsuarios(): array
    {
        if ($this->usandoMemoria) {
            return ['usuarios' => []];
        }

        $instrucao = $this->bancoDeDados()->query(
            'SELECT usuario_id AS id, nome, login AS email, perfil AS ator, departamento
             FROM tbUsuarios ORDER BY nome'
        );
        return ['usuarios' => $instrucao->fetchAll()];
    }

    private function criarUsuario(array $dadosEntrada): array
    {
        $nome = trim((string) ($dadosEntrada['nome'] ?? ''));
        $login = strtolower(trim((string) ($dadosEntrada['email'] ?? '')));
        $ator = (string) ($dadosEntrada['ator'] ?? '');
        $departamento = trim((string) ($dadosEntrada['departamento'] ?? ''));

        if ($nome === '' || strlen($nome) > 200) {
            throw new ApiException('Informe um nome com até 200 caracteres.', 422);
        }
        if (strlen($login) > 50 || filter_var($login, FILTER_VALIDATE_EMAIL) === false) {
            throw new ApiException('Informe um e-mail válido com até 50 caracteres.', 422);
        }
        if (!in_array($ator, Ator::selecionaveis(), true) || strlen($departamento) > 100) {
            throw new ApiException('Selecione uma responsabilidade válida e informe uma equipe de até 100 caracteres.', 422);
        }
        if ($this->usandoMemoria) {
            throw new ApiException('Não é possível criar contas enquanto o sistema estiver sem conexão com o banco de dados.', 503);
        }

        try {
            $instrucao = $this->bancoDeDados()->prepare(
                'INSERT INTO tbUsuarios (nome, login, senha, perfil, departamento, senha_alteracao_pendente)
                 VALUES (:nome, :login, :senha, :perfil, :departamento, 1)'
            );
            $instrucao->execute([
                'nome' => $nome,
                'login' => $login,
                'senha' => password_hash(self::SENHA_INICIAL_CONTA, PASSWORD_DEFAULT),
                'perfil' => $ator,
                'departamento' => $departamento !== '' ? $departamento : null,
            ]);
        } catch (PDOException $erroCapturado) {
            if ($erroCapturado->getCode() === '23000') {
                throw new ApiException('Já existe uma conta com este e-mail.', 409);
            }
            throw $erroCapturado;
        }

        return [
            'status' => 'criado',
            'usuario' => [
                'id' => (int) $this->bancoDeDados()->lastInsertId(),
                'nome' => $nome,
                'email' => $login,
                'ator' => $ator,
                'departamento' => $departamento,
            ],
        ];
    }

    private function atualizarAtorUsuario(array $dadosEntrada): array
    {
        $usuarioId = (int) ($dadosEntrada['usuarioId'] ?? 0);
        $ator = (string) ($dadosEntrada['ator'] ?? '');
        $departamento = trim((string) ($dadosEntrada['departamento'] ?? ''));
        if ($usuarioId < 1 || !in_array($ator, Ator::selecionaveis(), true) || strlen($departamento) > 100) {
            throw new ApiException('Selecione uma conta e um papel válido.', 422);
        }
        if ($this->usandoMemoria) {
            if ($usuarioId !== $this->usuarioId()) {
                throw new ApiException('Conta não encontrada.', 404);
            }
            $_SESSION['usuario_perfil'] = $ator;
            $_SESSION['ator_ativo'] = $ator;
            $_SESSION['usuario_departamento'] = $departamento;
            return ['status' => 'atualizado', 'usuarioId' => $usuarioId, 'ator' => $ator];
        }

        $pdo = $this->bancoDeDados();
        try {
            $pdo->beginTransaction();
            $consultaConta = $pdo->prepare(
                'SELECT perfil FROM tbUsuarios WHERE usuario_id = :usuario_id FOR UPDATE'
            );
            $consultaConta->execute(['usuario_id' => $usuarioId]);
            $perfilAtual = $consultaConta->fetchColumn();
            if ($perfilAtual === false) {
                throw new ApiException('Conta não encontrada.', 404);
            }
            if ($perfilAtual === Ator::ADMIN && $ator !== Ator::ADMIN) {
                $administradores = $pdo->prepare(
                    'SELECT usuario_id FROM tbUsuarios WHERE perfil = :perfil FOR UPDATE'
                );
                $administradores->execute(['perfil' => Ator::ADMIN]);
                if (count($administradores->fetchAll()) <= 1) {
                    throw new ApiException('Não é possível remover o papel do último administrador.', 409);
                }
            }

            $instrucao = $pdo->prepare(
                'UPDATE tbUsuarios SET perfil = :perfil, departamento = :departamento WHERE usuario_id = :usuario_id'
            );
            $instrucao->execute([
                'perfil' => $ator,
                'departamento' => $departamento !== '' ? $departamento : null,
                'usuario_id' => $usuarioId,
            ]);
            $pdo->commit();
        } catch (\Throwable $erroCapturado) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $erroCapturado;
        }

        if ($usuarioId === $this->usuarioId()) {
            $_SESSION['usuario_perfil'] = $ator;
            $_SESSION['ator_ativo'] = $ator;
            $_SESSION['usuario_departamento'] = $departamento;
        }
        return ['status' => 'atualizado', 'usuarioId' => $usuarioId, 'ator' => $ator];
    }

    private function editarUsuario(array $dadosEntrada): array
    {
        $usuarioId = (int) ($dadosEntrada['usuarioId'] ?? 0);
        $nome = trim((string) ($dadosEntrada['nome'] ?? ''));
        $login = strtolower(trim((string) ($dadosEntrada['email'] ?? '')));
        $ator = (string) ($dadosEntrada['ator'] ?? '');
        $departamento = trim((string) ($dadosEntrada['departamento'] ?? ''));

        if ($usuarioId < 1 || $usuarioId === $this->usuarioId()) {
            throw new ApiException('Selecione outra conta para editar.', 422);
        }
        if ($nome === '' || strlen($nome) > 200) {
            throw new ApiException('Informe um nome com até 200 caracteres.', 422);
        }
        if (strlen($login) > 50 || filter_var($login, FILTER_VALIDATE_EMAIL) === false) {
            throw new ApiException('Informe um e-mail válido com até 50 caracteres.', 422);
        }
        if (!in_array($ator, Ator::selecionaveis(), true) || strlen($departamento) > 100) {
            throw new ApiException('Selecione uma responsabilidade válida e informe uma equipe de até 100 caracteres.', 422);
        }
        if ($this->usandoMemoria) {
            throw new ApiException('Não é possível editar contas enquanto o sistema estiver sem conexão com o banco de dados.', 503);
        }

        $pdo = $this->bancoDeDados();
        try {
            $pdo->beginTransaction();
            $consultaConta = $pdo->prepare(
                'SELECT perfil FROM tbUsuarios WHERE usuario_id = :usuario_id FOR UPDATE'
            );
            $consultaConta->execute(['usuario_id' => $usuarioId]);
            $perfilAtual = $consultaConta->fetchColumn();
            if ($perfilAtual === false) {
                throw new ApiException('Conta não encontrada.', 404);
            }
            if ($perfilAtual === Ator::ADMIN && $ator !== Ator::ADMIN) {
                $administradores = $pdo->prepare(
                    'SELECT usuario_id FROM tbUsuarios WHERE perfil = :perfil FOR UPDATE'
                );
                $administradores->execute(['perfil' => Ator::ADMIN]);
                if (count($administradores->fetchAll()) <= 1) {
                    throw new ApiException('Não é possível remover o papel do último administrador.', 409);
                }
            }

            $atualizacao = $pdo->prepare(
                'UPDATE tbUsuarios
                 SET nome = :nome, login = :login, perfil = :perfil, departamento = :departamento
                 WHERE usuario_id = :usuario_id'
            );
            $atualizacao->execute([
                'nome' => $nome,
                'login' => $login,
                'perfil' => $ator,
                'departamento' => $departamento !== '' ? $departamento : null,
                'usuario_id' => $usuarioId,
            ]);
            $pdo->commit();
        } catch (PDOException $erroCapturado) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($erroCapturado->getCode() === '23000') {
                throw new ApiException('Já existe uma conta com este e-mail.', 409);
            }
            throw $erroCapturado;
        } catch (\Throwable $erroCapturado) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $erroCapturado;
        }

        return ['status' => 'atualizado', 'usuarioId' => $usuarioId];
    }

    private function excluirUsuario(array $dadosEntrada): array
    {
        $usuarioId = (int) ($dadosEntrada['usuarioId'] ?? 0);
        if ($usuarioId < 1 || $usuarioId === $this->usuarioId()) {
            throw new ApiException('Selecione outra conta para excluir.', 422);
        }
        if ($this->usandoMemoria) {
            throw new ApiException('Não é possível excluir contas enquanto o sistema estiver sem conexão com o banco de dados.', 503);
        }

        $pdo = $this->bancoDeDados();
        try {
            $pdo->beginTransaction();
            $consultaConta = $pdo->prepare(
                'SELECT perfil FROM tbUsuarios WHERE usuario_id = :usuario_id FOR UPDATE'
            );
            $consultaConta->execute(['usuario_id' => $usuarioId]);
            $perfil = $consultaConta->fetchColumn();
            if ($perfil === false) {
                throw new ApiException('Conta não encontrada.', 404);
            }
            if ($perfil === Ator::ADMIN) {
                $administradores = $pdo->prepare(
                    'SELECT usuario_id FROM tbUsuarios WHERE perfil = :perfil FOR UPDATE'
                );
                $administradores->execute(['perfil' => Ator::ADMIN]);
                if (count($administradores->fetchAll()) <= 1) {
                    throw new ApiException('Não é possível excluir o último administrador.', 409);
                }
            }

            foreach (['tbPreferencias', 'tbNotas', 'tbAtividades'] as $tabela) {
                $exclusaoAssociada = $pdo->prepare(
                    "DELETE FROM {$tabela} WHERE usuario_id = :usuario_id"
                );
                $exclusaoAssociada->execute(['usuario_id' => $usuarioId]);
            }
            $exclusaoConta = $pdo->prepare(
                'DELETE FROM tbUsuarios WHERE usuario_id = :usuario_id'
            );
            $exclusaoConta->execute(['usuario_id' => $usuarioId]);
            $pdo->commit();
        } catch (\Throwable $erroCapturado) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $erroCapturado;
        }

        return ['status' => 'excluido', 'usuarioId' => $usuarioId];
    }

}
