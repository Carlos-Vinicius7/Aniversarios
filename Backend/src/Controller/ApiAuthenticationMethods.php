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

trait ApiAuthenticationMethods
{
    private function sessao(): array
    {
        if (!isset($_SESSION['usuario_id'])) {
            // Em modo memória/demonstração sem sessão, provê uma sessão padrão
            if ($this->usandoMemoria) {
                return [
                    'usuario' => [
                        'id' => 1,
                        'nome' => 'Usuário Demonstração',
                        'login' => 'demo@empresa.com',
                        'atorAtivo' => $_SESSION['ator_ativo'] ?? Ator::RH,
                    ]
                ];
            }
            throw new ApiException('Sessão não autenticada.', 401);
        }

        $ator = $this->atorAtual();
        return [
            'usuario' => [
                'id' => (int) $_SESSION['usuario_id'],
                'nome' => $_SESSION['usuario_nome'],
                'login' => $_SESSION['usuario_login'],
                'atorAtivo' => $ator,
                'perfil' => $ator,
                'senhaAlteracaoPendente' => !empty($_SESSION['senha_alteracao_pendente']),
            ],
        ];
    }

    private function registrar(array $dadosEntrada): array
    {
        $nome = trim((string) ($dadosEntrada['nome'] ?? ''));
        $login = strtolower(trim((string) ($dadosEntrada['email'] ?? '')));
        $senha = (string) ($dadosEntrada['senha'] ?? '');
        if ($nome === '' || strlen($nome) > 200) {
            throw new ApiException('Informe um nome com até 200 caracteres.', 422);
        }
        if (strlen($login) > 50 || filter_var($login, FILTER_VALIDATE_EMAIL) === false) {
            throw new ApiException('Informe um e-mail válido com até 50 caracteres.', 422);
        }
        if (strlen($senha) < 8) {
            throw new ApiException('A senha deve ter pelo menos 8 caracteres.', 422);
        }
        if ($this->usandoMemoria) {
            throw new ApiException('O cadastro inicial exige uma conexão com o banco de dados.', 503);
        }

        $pdo = $this->bancoDeDados();
        $lockCadastro = (int) $pdo->query(
            "SELECT GET_LOCK('controle_aniversarios_cadastro_inicial', 5)"
        )->fetchColumn();
        if ($lockCadastro !== 1) {
            throw new ApiException('Não foi possível iniciar o cadastro agora. Tente novamente.', 503);
        }
        try {
            $pdo->beginTransaction();
            $quantidade = (int) $pdo->query('SELECT COUNT(*) FROM tbUsuarios')->fetchColumn();
            if ($quantidade > 0) {
                throw new ApiException('O cadastro inicial já foi concluído. Solicite uma conta ao administrador.', 403);
            }
            $instrucao = $pdo->prepare(
                'INSERT INTO tbUsuarios (nome, login, senha, perfil) VALUES (:nome, :login, :senha, :perfil)'
            );
            $instrucao->execute([
                'nome' => $nome,
                'login' => $login,
                'senha' => password_hash($senha, PASSWORD_DEFAULT),
                'perfil' => Ator::ADMIN,
            ]);
            $novoId = (int) $pdo->lastInsertId();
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
        } finally {
            $pdo->query("SELECT RELEASE_LOCK('controle_aniversarios_cadastro_inicial')");
        }

        $this->iniciarSessao($novoId, $nome, $login, Ator::ADMIN);
        return ['usuario' => $this->usuarioDaSessao()];
    }

    private function entrar(array $dadosEntrada): array
    {
        $login = strtolower(trim((string) ($dadosEntrada['email'] ?? '')));
        $senha = (string) ($dadosEntrada['senha'] ?? '');
        if ($login === '' || $senha === '') {
            throw new ApiException('Informe seu e-mail e sua senha.', 422);
        }

        if ($this->usandoMemoria) {
            $this->iniciarSessao(1, 'Administrador do Sistema', $login, Ator::ADMIN);
            return ['usuario' => $this->usuarioDaSessao()];
        }

        $instrucao = $this->bancoDeDados()->prepare(
            'SELECT usuario_id, nome, login, senha, perfil, departamento, senha_alteracao_pendente
             FROM tbUsuarios WHERE login = :login LIMIT 1'
        );
        $instrucao->execute(['login' => $login]);
        $usuario = $instrucao->fetch();
        if (!$usuario || !password_verify($senha, $usuario['senha'])) {
            throw new ApiException('E-mail ou senha incorretos.', 401);
        }

        $this->iniciarSessao(
            (int) $usuario['usuario_id'],
            $usuario['nome'],
            $usuario['login'],
            in_array($usuario['perfil'], Ator::selecionaveis(), true) ? $usuario['perfil'] : Ator::CLIENTE,
            (string) ($usuario['departamento'] ?? ''),
            (bool) ($usuario['senha_alteracao_pendente'] ?? false)
        );
        return [
            'usuario' => $this->usuarioDaSessao(),
            'senhaAlteracaoPendente' => !empty($_SESSION['senha_alteracao_pendente']),
        ];
    }

    private function alterarSenha(array $dadosEntrada): array
    {
        $usuarioId = $this->usuarioId();
        $senhaAtual = (string) ($dadosEntrada['senhaAtual'] ?? '');
        $novaSenha = (string) ($dadosEntrada['novaSenha'] ?? '');
        $confirmacao = (string) ($dadosEntrada['confirmacao'] ?? '');

        if ($senhaAtual === '' || strlen($novaSenha) < 8) {
            throw new ApiException('Informe a senha atual e uma nova senha com pelo menos 8 caracteres.', 422);
        }
        if ($novaSenha !== $confirmacao) {
            throw new ApiException('A confirmação da nova senha não confere.', 422);
        }
        if ($novaSenha === $senhaAtual) {
            throw new ApiException('A nova senha deve ser diferente da senha atual.', 422);
        }

        $instrucao = $this->bancoDeDados()->prepare(
            'SELECT senha FROM tbUsuarios WHERE usuario_id = :usuario_id LIMIT 1'
        );
        $instrucao->execute(['usuario_id' => $usuarioId]);
        $senhaArmazenada = $instrucao->fetchColumn();
        if ($senhaArmazenada === false || !password_verify($senhaAtual, (string) $senhaArmazenada)) {
            throw new ApiException('A senha atual está incorreta.', 401);
        }

        $atualizacao = $this->bancoDeDados()->prepare(
            'UPDATE tbUsuarios
             SET senha = :senha, senha_alteracao_pendente = 0
             WHERE usuario_id = :usuario_id'
        );
        $atualizacao->execute([
            'senha' => password_hash($novaSenha, PASSWORD_DEFAULT),
            'usuario_id' => $usuarioId,
        ]);
        $_SESSION['senha_alteracao_pendente'] = false;

        return ['status' => 'senha_atualizada'];
    }

    private function sair(): array
    {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $cookie = session_get_cookie_params();
            setcookie(session_name(), '', [
                'expires' => time() - 42000,
                'path' => $cookie['path'],
                'domain' => $cookie['domain'],
                'secure' => $cookie['secure'],
                'httponly' => $cookie['httponly'],
                'samesite' => $cookie['samesite'] ?? 'Lax',
            ]);
        }
        session_destroy();
        return ['status' => 'sessao encerrada'];
    }

    private function usuarioId(bool $obrigatorio = true): ?int
    {
        if (isset($_SESSION['usuario_id'])) {
            return (int) $_SESSION['usuario_id'];
        }
        if ($this->usandoMemoria) {
            return 1;
        }
        if ($obrigatorio) {
            throw new ApiException('Faça login para continuar.', 401);
        }
        return null;
    }

    private function usuarioDaSessao(): array
    {
        return [
            'id' => (int) ($_SESSION['usuario_id'] ?? 1),
            'nome' => $_SESSION['usuario_nome'] ?? 'Usuário',
            'login' => $_SESSION['usuario_login'] ?? 'admin@empresa.com',
            'atorAtivo' => $_SESSION['usuario_perfil'] ?? $_SESSION['ator_ativo'] ?? Ator::RH,
            'perfil' => $_SESSION['usuario_perfil'] ?? $_SESSION['ator_ativo'] ?? Ator::RH,
        ];
    }

    private function iniciarSessao(
        int $id,
        string $nome,
        string $login,
        string $perfil = Ator::CLIENTE,
        string $departamento = '',
        bool $senhaAlteracaoPendente = false
    ): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        $_SESSION['usuario_id'] = $id;
        $_SESSION['usuario_nome'] = $nome;
        $_SESSION['usuario_login'] = $login;
        $_SESSION['usuario_perfil'] = $perfil;
        $_SESSION['ator_ativo'] = $perfil;
        $_SESSION['usuario_departamento'] = $departamento;
        $_SESSION['senha_alteracao_pendente'] = $senhaAlteracaoPendente;
    }

}
