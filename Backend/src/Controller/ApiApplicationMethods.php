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

trait ApiApplicationMethods
{
    private function dadosDaAplicacao(): array
    {
        $usuarioId = $this->usuarioId(false);
        $atorAtual = $this->atorAtual();
        $emailConta = strtolower((string) ($_SESSION['usuario_login'] ?? ''));

        $usuario = [
            'id' => $usuarioId ?? 1,
            'nome' => $_SESSION['usuario_nome'] ?? 'Gestor do Sistema',
            'email' => $_SESSION['usuario_login'] ?? 'admin@empresa.com',
            'telefone' => '',
            'nascimento' => '',
            'departamento' => $_SESSION['usuario_departamento'] ?? '',
            'perfil' => $atorAtual,
            'ator' => $atorAtual,
            'atorAtivo' => $atorAtual,
        ];

        $preferencias = [
            'notificacao_email' => true,
            'notificacao_push' => false,
            'lembrete_3_dias' => true,
            'lembrete_no_dia' => true,
        ];

        $notas = [];
        $atividades = [];

        if (!$this->usandoMemoria && $usuarioId) {
            try {
                $pdo = $this->bancoDeDados();
                $instrucaoUsuario = $pdo->prepare(
                    'SELECT nome, login, telefone, nascimento, departamento FROM tbUsuarios WHERE usuario_id = :usuario_id'
                );
                $instrucaoUsuario->execute(['usuario_id' => $usuarioId]);
                $dadosUsuario = $instrucaoUsuario->fetch();
                if ($dadosUsuario) {
                    $usuario['nome'] = $dadosUsuario['nome'];
                    $usuario['email'] = $dadosUsuario['login'];
                    $usuario['telefone'] = $dadosUsuario['telefone'] ?? '';
                    $usuario['nascimento'] = $dadosUsuario['nascimento'] ?? '';
                    $usuario['departamento'] = $dadosUsuario['departamento'] ?? '';
                    $_SESSION['usuario_departamento'] = $usuario['departamento'];
                }

                $instrucaoPreferencias = $pdo->prepare(
                    'SELECT notificacao_email, notificacao_push, lembrete_3_dias, lembrete_no_dia
                     FROM tbPreferencias WHERE usuario_id = :usuario_id'
                );
                $instrucaoPreferencias->execute(['usuario_id' => $usuarioId]);
                $dadosPreferencias = $instrucaoPreferencias->fetch();
                if ($dadosPreferencias) {
                    $preferencias = array_map(static fn($v): bool => (bool) $v, $dadosPreferencias);
                }

                $instrucaoNotas = $pdo->prepare(
                    'SELECT nota_id AS id, titulo, conteudo, data_nota AS data, criado_em AS criadoEm
                     FROM tbNotas WHERE usuario_id = :usuario_id
                     ORDER BY criado_em DESC, nota_id DESC'
                );
                $instrucaoNotas->execute(['usuario_id' => $usuarioId]);
                $notas = $instrucaoNotas->fetchAll();

                $instrucaoAtividades = $pdo->prepare(
                    'SELECT descricao, criado_em AS data FROM tbAtividades
                     WHERE usuario_id = :usuario_id
                     ORDER BY atividade_id DESC LIMIT 20'
                );
                $instrucaoAtividades->execute(['usuario_id' => $usuarioId]);
                $atividades = $instrucaoAtividades->fetchAll();
            } catch (\Throwable) {
                // Mantém defaults
            }
        }

        // Pessoas cadastradas
        $todasPessoas = $this->pessoaRepo->all();
        if (in_array($atorAtual, [Ator::COLABORADOR, Ator::CLIENTE], true)) {
            $todasPessoas = array_values(array_filter(
                $todasPessoas,
                static fn(Pessoa $pessoa): bool => strtolower((string) $pessoa->email) === $emailConta
            ));
        } elseif ($atorAtual === Ator::GESTOR) {
            $departamento = $this->departamentoDaConta();
            $todasPessoas = $departamento === '' ? [] : array_values(array_filter(
                $todasPessoas,
                static fn(Pessoa $pessoa): bool => strcasecmp((string) $pessoa->departamento, $departamento) === 0
            ));
        }
        $aniversarios = array_map(fn(Pessoa $elementoAtual) => $elementoAtual->toArray(), $todasPessoas);

        // Ações comemorativas planejadas
        $todasAcoes = $this->acaoRepo->all();
        if (!Ator::pode($atorAtual, 'acoes.gerenciar')) {
            $todasAcoes = [];
        } elseif ($atorAtual === Ator::GESTOR) {
            $departamento = $this->departamentoDaConta();
            $todasAcoes = array_values(array_filter($todasAcoes, function (AcaoComemorativa $acao) use ($departamento): bool {
                $pessoa = $this->pessoaRepo->find($acao->pessoaId);
                return $departamento !== '' && $pessoa !== null
                    && strcasecmp((string) $pessoa->departamento, $departamento) === 0;
            }));
        }
        $acoes = array_map(fn(AcaoComemorativa $itemA) => $itemA->toArray(), $todasAcoes);

        // Histórico recente de avisos e ações comemorativas
        $todosAvisos = $this->avisoRepo->all();
        if (in_array($atorAtual, [Ator::COLABORADOR, Ator::CLIENTE], true)) {
            $idsVisiveis = array_map(static fn(Pessoa $pessoa): int => $pessoa->id, $todasPessoas);
            $todosAvisos = array_values(array_filter(
                $todosAvisos,
                static fn($aviso): bool => in_array($aviso->pessoaId, $idsVisiveis, true)
            ));
        } elseif ($atorAtual === Ator::GESTOR) {
            $departamento = $this->departamentoDaConta();
            $todosAvisos = array_values(array_filter($todosAvisos, function ($aviso) use ($departamento): bool {
                $pessoa = $this->pessoaRepo->find($aviso->pessoaId);
                return $departamento !== '' && $pessoa !== null
                    && strcasecmp((string) $pessoa->departamento, $departamento) === 0;
            }));
        }
        if (!Ator::pode($atorAtual, 'historico.ver')) {
            $todosAvisos = [];
        }
        $historico = array_map(fn($aviso) => $aviso->toArray(), array_slice($todosAvisos, 0, 30));
        if (in_array($atorAtual, [Ator::COLABORADOR, Ator::CLIENTE], true)) {
            $estatisticas = $this->estatisticasDaConta($todasPessoas);
        } elseif ($atorAtual === Ator::GESTOR) {
            $departamento = $this->departamentoDaConta();
            $estatisticas = $departamento === ''
                ? $this->estatisticasDaConta([])
                : $this->aniversarioService->estatisticas($departamento);
        } else {
            $estatisticas = $this->aniversarioService->estatisticas();
        }

        return [
            'usuario' => $usuario,
            'preferencias' => $preferencias,
            'aniversarios' => $aniversarios,
            'notas' => $notas,
            'atividades' => $atividades,
            'acoes' => $acoes,
            'historico' => $historico,
            'atores' => Ator::todos(),
            'atorAtivo' => $atorAtual,
            'estatisticas' => $estatisticas,
        ];
    }

    private function estatisticasDaConta(array $pessoas): array
    {
        $hoje = 0;
        $estaSemana = 0;
        $equipes = [];
        foreach ($pessoas as $pessoa) {
            $dias = $pessoa->diasRestantes();
            $hoje += $dias === 0 ? 1 : 0;
            $estaSemana += $dias <= 7 ? 1 : 0;
            if ($pessoa->departamento !== '') {
                $equipes[$pessoa->departamento] = true;
            }
        }
        return [
            'total' => count($pessoas),
            'hoje' => $hoje,
            'estaSemana' => $estaSemana,
            'totalEquipes' => count($equipes),
            'equipes' => array_keys($equipes),
        ];
    }

    private function atualizarPerfil(array $dadosEntrada): array
    {
        $usuarioId = $this->usuarioId(true);
        $nome = trim((string) ($dadosEntrada['nome'] ?? ''));
        $email = strtolower(trim((string) ($dadosEntrada['email'] ?? '')));
        $telefone = trim((string) ($dadosEntrada['telefone'] ?? ''));
        $nascimento = (string) ($dadosEntrada['nascimento'] ?? '');

        if ($nome === '' || strlen($nome) > 200) {
            throw new ApiException('Informe um nome com até 200 caracteres.', 422);
        }
        if (strlen($email) > 50 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new ApiException('Informe um e-mail válido com até 50 caracteres.', 422);
        }

        if (!$this->usandoMemoria) {
            try {
                $instrucao = $this->bancoDeDados()->prepare(
                    'UPDATE tbUsuarios
                     SET nome = :nome, login = :login, telefone = :telefone, nascimento = :nascimento
                     WHERE usuario_id = :usuario_id'
                );
                $instrucao->execute([
                    'nome' => $nome,
                    'login' => $email,
                    'telefone' => $telefone !== '' ? $telefone : null,
                    'nascimento' => $nascimento !== '' ? $nascimento : null,
                    'usuario_id' => $usuarioId,
                ]);
            } catch (PDOException $erroCapturado) {
                if ($erroCapturado->getCode() === '23000') {
                    throw new ApiException('Já existe uma conta com este e-mail.', 409);
                }
                throw $erroCapturado;
            }
        }

        $_SESSION['usuario_nome'] = $nome;
        $_SESSION['usuario_login'] = $email;
        return [
            'usuario' => [
                'nome' => $nome,
                'email' => $email,
                'telefone' => $telefone,
                'nascimento' => $nascimento,
            ],
        ];
    }

    private function atualizarPreferencias(array $dadosEntrada): array
    {
        $usuarioId = $this->usuarioId(true);
        $campos = ['notificacao_email', 'notificacao_push', 'lembrete_3_dias', 'lembrete_no_dia'];

        if (!$this->usandoMemoria) {
            $instrucao = $this->bancoDeDados()->prepare(
                'INSERT INTO tbPreferencias
                    (usuario_id, notificacao_email, notificacao_push, lembrete_3_dias, lembrete_no_dia)
                 VALUES
                    (:usuario_id, :notificacao_email, :notificacao_push, :lembrete_3_dias, :lembrete_no_dia)
                 ON DUPLICATE KEY UPDATE
                    notificacao_email = :up_notificacao_email,
                    notificacao_push = :up_notificacao_push,
                    lembrete_3_dias = :up_lembrete_3_dias,
                    lembrete_no_dia = :up_lembrete_no_dia'
            );
            $instrucao->execute([
                'usuario_id' => $usuarioId,
                'notificacao_email' => (int) ($dadosEntrada['notificacao_email'] ?? false),
                'notificacao_push' => (int) ($dadosEntrada['notificacao_push'] ?? false),
                'lembrete_3_dias' => (int) ($dadosEntrada['lembrete_3_dias'] ?? false),
                'lembrete_no_dia' => (int) ($dadosEntrada['lembrete_no_dia'] ?? false),
                'up_notificacao_email' => (int) ($dadosEntrada['notificacao_email'] ?? false),
                'up_notificacao_push' => (int) ($dadosEntrada['notificacao_push'] ?? false),
                'up_lembrete_3_dias' => (int) ($dadosEntrada['lembrete_3_dias'] ?? false),
                'up_lembrete_no_dia' => (int) ($dadosEntrada['lembrete_no_dia'] ?? false),
            ]);
        }

        $resultado = [];
        foreach ($campos as $campo) {
            $resultado[$campo] = (bool) ($dadosEntrada[$campo] ?? false);
        }
        return ['preferencias' => $resultado];
    }

    private function criarAniversario(array $dadosEntrada): array
    {
        $pessoa = $this->pessoaService->cadastrar($dadosEntrada);
        $usuarioId = $this->usuarioId(false);
        if ($usuarioId) {
            $this->registrarAtividade($usuarioId, "Novo aniversário adicionado: {$pessoa->nome}");
        }
        return ['aniversario' => $pessoa->toArray()];
    }

    private function editarAniversario(array $dadosEntrada): array
    {
        $id = (int) ($dadosEntrada['id'] ?? 0);
        if ($id <= 0) {
            throw new ApiException('Identificador inválido.', 422);
        }
        $pessoa = $this->pessoaService->atualizar($id, $dadosEntrada);
        $usuarioId = $this->usuarioId(false);
        if ($usuarioId) {
            $this->registrarAtividade($usuarioId, "Aniversário atualizado: {$pessoa->nome}");
        }
        return ['aniversario' => $pessoa->toArray()];
    }

    private function excluirAniversario(array $dadosEntrada): array
    {
        $id = (int) ($dadosEntrada['id'] ?? 0);
        if ($id <= 0) {
            throw new ApiException('Identificador inválido.', 422);
        }
        $this->pessoaService->excluir($id);
        $usuarioId = $this->usuarioId(false);
        if ($usuarioId) {
            $this->registrarAtividade($usuarioId, 'Aniversário removido');
        }
        return ['status' => 'excluído'];
    }

    private function criarNota(array $dadosEntrada): array
    {
        $usuarioId = $this->usuarioId(false) ?: 1;
        $titulo = trim((string) ($dadosEntrada['titulo'] ?? ''));
        $conteudo = trim((string) ($dadosEntrada['conteudo'] ?? ''));
        $dataNota = (string) ($dadosEntrada['data'] ?? date('Y-m-d'));

        if ($titulo === '' || $conteudo === '') {
            throw new ApiException('Título e conteúdo são obrigatórios.', 422);
        }

        $id = time();
        if (!$this->usandoMemoria) {
            $instrucao = $this->bancoDeDados()->prepare(
                'INSERT INTO tbNotas (usuario_id, titulo, conteudo, data_nota) VALUES (:usuario_id, :titulo, :conteudo, :data_nota)'
            );
            $instrucao->execute([
                'usuario_id' => $usuarioId,
                'titulo' => $titulo,
                'conteudo' => $conteudo,
                'data_nota' => $dataNota,
            ]);
            $id = (int) $this->bancoDeDados()->lastInsertId();
            $this->registrarAtividade($usuarioId, "Nova nota criada: {$titulo}");
        }

        return [
            'nota' => [
                'id' => $id,
                'titulo' => $titulo,
                'conteudo' => $conteudo,
                'data' => $dataNota,
            ]
        ];
    }

    private function editarNota(array $dadosEntrada): array
    {
        $id = (int) ($dadosEntrada['id'] ?? 0);
        $titulo = trim((string) ($dadosEntrada['titulo'] ?? ''));
        $conteudo = trim((string) ($dadosEntrada['conteudo'] ?? ''));
        $dataNota = (string) ($dadosEntrada['data'] ?? date('Y-m-d'));

        if (!$this->usandoMemoria) {
            $instrucao = $this->bancoDeDados()->prepare(
                'UPDATE tbNotas SET titulo = :titulo, conteudo = :conteudo, data_nota = :data_nota WHERE nota_id = :id'
            );
            $instrucao->execute([
                'titulo' => $titulo,
                'conteudo' => $conteudo,
                'data_nota' => $dataNota,
                'id' => $id,
            ]);
        }

        return [
            'nota' => [
                'id' => $id,
                'titulo' => $titulo,
                'conteudo' => $conteudo,
                'data' => $dataNota,
            ]
        ];
    }

    private function excluirNota(array $dadosEntrada): array
    {
        $id = (int) ($dadosEntrada['id'] ?? 0);
        if (!$this->usandoMemoria) {
            $instrucao = $this->bancoDeDados()->prepare('DELETE FROM tbNotas WHERE nota_id = :id');
            $instrucao->execute(['id' => $id]);
        }
        return ['status' => 'excluída'];
    }

    private function statusBanco(): array
    {
        if ($this->usandoMemoria) {
            return ['status' => 'em_memoria', 'banco' => 'Repositório em Memória'];
        }
        $bancoDeDados = (string) $this->bancoDeDados()->query('SELECT DATABASE()')->fetchColumn();
        return ['status' => 'conectado', 'banco' => $bancoDeDados];
    }

    private function registrarAtividade(int $usuarioId, string $descricao): void
    {
        if ($this->usandoMemoria) {
            return;
        }
        try {
            $instrucao = $this->bancoDeDados()->prepare(
                'INSERT INTO tbAtividades (usuario_id, descricao) VALUES (:usuario_id, :descricao)'
            );
            $instrucao->execute(['usuario_id' => $usuarioId, 'descricao' => $descricao]);
        } catch (\Throwable) {}
    }

}
