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

class ApiController
{
    private const SENHA_INICIAL_CONTA = '12345678';

    private PessoaRepositoryInterface $pessoaRepo;
    private AvisoRepositoryInterface $avisoRepo;
    private AcaoRepositoryInterface $acaoRepo;

    private PessoaService $pessoaService;
    private AniversarioService $aniversarioService;
    private PreferenciaService $preferenciaService;
    private AvisoService $avisoService;
    private NotificacaoCalendarioService $notificacaoService;

    private PessoaController $pessoaController;
    private AniversarioController $aniversarioController;
    private PreferenciaController $preferenciaController;
    private AvisoController $avisoController;
    private NotificacaoController $notificacaoController;

    private bool $usandoMemoria = false;

    public function __construct(
        private ?PDO $pdo = null,
        ?PessoaRepositoryInterface $pessoaRepo = null,
        ?AvisoRepositoryInterface $avisoRepo = null,
        ?AcaoRepositoryInterface $acaoRepo = null
    ) {
        $this->inicializarRepositorios($pessoaRepo, $avisoRepo, $acaoRepo);
        $this->inicializarServicos();
    }

    private function inicializarRepositorios(
        ?PessoaRepositoryInterface $pRepo,
        ?AvisoRepositoryInterface $avRepo,
        ?AcaoRepositoryInterface $acRepo
    ): void {
        if ($pRepo && $avRepo && $acRepo) {
            $this->pessoaRepo = $pRepo;
            $this->avisoRepo = $avRepo;
            $this->acaoRepo = $acRepo;
            $this->usandoMemoria = $pRepo instanceof PessoaRepositoryMemoria
                && $avRepo instanceof AvisoRepositoryMemoria
                && $acRepo instanceof AcaoRepositoryMemoria;
            return;
        }

        try {
            $pdo = $this->bancoDeDados();
            $this->pessoaRepo = $pRepo ?? new PessoaRepositoryPDO($pdo);
            $this->avisoRepo = $avRepo ?? new AvisoRepositoryPDO($pdo);
            $this->acaoRepo = $acRepo ?? new AcaoRepositoryPDO($pdo);
            $this->garantirTabelasEEstruturas();
        } catch (\Throwable $excecaoCapturada) {
            // Se o banco MySQL não estiver acessível, inicializa repositórios em memória com dados de exemplo
            $this->usandoMemoria = true;
            $this->pessoaRepo = $pRepo ?? new PessoaRepositoryMemoria($this->obterPessoasIniciaisMemoria());
            $this->avisoRepo = $avRepo ?? new AvisoRepositoryMemoria();
            $this->acaoRepo = $acRepo ?? new AcaoRepositoryMemoria();
        }
    }

    private function inicializarServicos(): void
    {
        $this->pessoaService = new PessoaService($this->pessoaRepo);
        $this->aniversarioService = new AniversarioService($this->pessoaRepo);
        $this->preferenciaService = new PreferenciaService($this->pessoaRepo);
        $this->avisoService = new AvisoService($this->avisoRepo, $this->pessoaRepo, $this->acaoRepo);
        $this->notificacaoService = new NotificacaoCalendarioService($this->pessoaRepo, $this->avisoService);

        $this->pessoaController = new PessoaController($this->pessoaService);
        $this->aniversarioController = new AniversarioController($this->aniversarioService);
        $this->preferenciaController = new PreferenciaController($this->preferenciaService);
        $this->avisoController = new AvisoController($this->avisoService);
        $this->notificacaoController = new NotificacaoController($this->notificacaoService, $this->pessoaService);
    }

    public function dispatch(string $rota, string $metodo, array $dadosEntrada = []): array
    {
        $chaveRota = "{$metodo} {$rota}";

        // Normalização de dados GET passados via URL query
        $consulta = $_GET + $dadosEntrada;

        $rotasPublicas = [
            'GET auth.sessao',
            'POST auth.registrar',
            'POST auth.entrar',
            'POST auth.sair',
        ];
        if (!in_array($chaveRota, $rotasPublicas, true)) {
            $this->usuarioId(true);
            $atorAtual = $this->atorAtual();
            $this->validarPermissao($chaveRota, $atorAtual);
            if (!empty($_SESSION['senha_alteracao_pendente']) && $chaveRota !== 'POST auth.alterar-senha') {
                throw new ApiException('Altere sua senha inicial para continuar.', 403);
            }
            $rotasComPessoa = [
                'PUT preferencias.definir', 'POST preferencias.definir', 'GET preferencias.obter',
                'POST alertas.configurar', 'POST avisos.alerta', 'POST avisos.notificar',
                'POST avisos.mensagem', 'POST notificacoes.whatsapp', 'GET notificacoes.whatsapp',
                'POST notificacoes.email', 'GET notificacoes.email', 'GET notificacoes.template',
                'POST acoes.planejar', 'POST avisos.acao',
            ];
            if (in_array($chaveRota, $rotasComPessoa, true)) {
                $dadosPessoa = $metodo === 'GET' ? $consulta : $dadosEntrada;
                $pessoaId = (int) ($dadosPessoa['pessoaId'] ?? $dadosPessoa['id'] ?? 0);
                if ($pessoaId < 1) {
                    throw new ApiException('Selecione uma pessoa válida.', 422);
                }
                if (!$this->pessoaRepo->find($pessoaId)) {
                    throw new ApiException('Pessoa não encontrada.', 404);
                }
            }
            if ($atorAtual === Ator::COLABORADOR && in_array($chaveRota, [
                'GET aniversarios.proximos',
                'GET aniversarios.mes',
                'GET aniversarios.resumo',
                'GET aniversarios.estatisticas',
            ], true)) {
                throw new ApiException('Colaboradores consultam somente os dados vinculados à própria conta.', 403);
            }
            if ($atorAtual === Ator::GESTOR) {
                $departamento = $this->departamentoDaConta();
                if ($departamento === '' && in_array($chaveRota, [
                    'GET aniversarios.proximos', 'GET aniversarios.mes',
                    'GET aniversarios.resumo', 'GET aniversarios.estatisticas',
                    'GET calendario.ics', 'POST alertas.configurar', 'POST avisos.alerta',
                    'POST avisos.notificar', 'POST avisos.mensagem',
                    'POST notificacoes.whatsapp', 'GET notificacoes.whatsapp',
                    'POST notificacoes.email', 'GET notificacoes.email', 'GET notificacoes.template',
                    'POST acoes.planejar', 'POST avisos.acao', 'PUT acoes.status', 'POST acoes.status',
                ], true)) {
                    throw new ApiException('Peça ao administrador para definir sua equipe antes de consultar os aniversários.', 403);
                }
                if ($departamento !== '') {
                    $consulta['equipe'] = $departamento;
                    $consulta['departamento'] = $departamento;
                }
                if (in_array($chaveRota, $rotasComPessoa, true)) {
                    $this->validarPessoaNoDepartamento($metodo === 'GET' ? $consulta : $dadosEntrada, $departamento);
                }
                if (in_array($chaveRota, ['PUT acoes.status', 'POST acoes.status'], true)) {
                    $this->validarAcaoNoDepartamento($dadosEntrada, $departamento);
                }
            }
            if (in_array($atorAtual, [Ator::COLABORADOR, Ator::CLIENTE], true)
                && in_array($chaveRota, ['PUT preferencias.definir', 'POST preferencias.definir', 'GET preferencias.obter'], true)) {
                $this->validarPessoaDaConta($metodo === 'GET' ? $consulta : $dadosEntrada);
            }
            if (!in_array($chaveRota, [
                'POST atores.selecionar',
                'POST usuarios.criar',
                'PUT usuarios.ator',
                'POST usuarios.ator',
            ], true)) {
                $dadosEntrada['ator'] = $atorAtual;
            }
        }

        return match ($chaveRota) {
            // Autenticação e Sessão
            'GET auth.sessao' => $this->sessao(),
            'POST auth.registrar' => $this->registrar($dadosEntrada),
            'POST auth.entrar' => $this->entrar($dadosEntrada),
            'POST auth.alterar-senha' => $this->alterarSenha($dadosEntrada),
            'POST auth.sair' => $this->sair(),

            // Dados Globais
            'GET app.dados' => $this->dadosDaAplicacao(),
            'PUT conta.perfil', 'POST conta.perfil' => $this->atualizarPerfil($dadosEntrada),
            'PUT conta.preferencias', 'POST conta.preferencias' => $this->atualizarPreferencias($dadosEntrada),
            'GET banco.status' => $this->statusBanco(),

            // Atores
            'GET atores.listar' => ['atores' => Ator::todos()],
            'POST atores.selecionar' => $this->selecionarAtor($dadosEntrada),
            'GET usuarios.listar' => $this->listarUsuarios(),
            'POST usuarios.criar' => $this->criarUsuario($dadosEntrada),
            'PUT usuarios.editar' => $this->editarUsuario($dadosEntrada),
            'DELETE usuarios.excluir' => $this->excluirUsuario($dadosEntrada),
            'PUT usuarios.ator', 'POST usuarios.ator' => $this->atualizarAtorUsuario($dadosEntrada),

            // Caso de Uso 1: Cadastrar Pessoa / Contato
            'POST pessoas.cadastrar' => $this->pessoaController->cadastrar($dadosEntrada),
            'POST aniversarios.criar' => $this->criarAniversario($dadosEntrada),

            // Caso de Uso 2: Registrar / Editar Data de Aniversário
            'PUT pessoas.editar', 'POST pessoas.editar' => $this->pessoaController->editar($dadosEntrada),
            'PUT aniversarios.editar', 'POST aniversarios.editar' => $this->editarAniversario($dadosEntrada),
            'DELETE pessoas.excluir', 'POST pessoas.excluir' => $this->pessoaController->excluir($dadosEntrada),
            'DELETE aniversarios.excluir', 'POST aniversarios.excluir' => $this->excluirAniversario($dadosEntrada),

            // Caso de Uso 3: Definir Preferências de Celebração
            'PUT preferencias.definir', 'POST preferencias.definir' => $this->preferenciaController->definir($dadosEntrada),
            'GET preferencias.obter' => $this->preferenciaController->obter($consulta),

            // Caso de Uso 4: Configurar Alertas
            'POST alertas.configurar', 'POST avisos.alerta' => $this->avisoController->alerta($dadosEntrada),

            // Caso de Uso 5: Acompanhar Próximos Aniversários
            'GET aniversarios.proximos' => ['aniversarios' => $this->aniversarioController->proximos($consulta)],
            'GET aniversarios.mes' => ['aniversarios' => $this->aniversarioController->doMes($consulta)],
            'GET aniversarios.resumo' => ['resumo' => $this->aniversarioController->resumo($consulta)],
            'GET aniversarios.estatisticas' => $this->aniversarioController->estatisticas($consulta),

            // Caso de Uso 6: Notificar Responsáveis
            'POST avisos.notificar' => $this->avisoController->notificar($dadosEntrada),

            // Caso de Uso 7: Enviar Mensagem ao Aniversariante
            'POST avisos.mensagem' => $this->avisoController->mensagem($dadosEntrada),
            'POST notificacoes.whatsapp', 'GET notificacoes.whatsapp' => $this->notificacaoController->whatsapp($dadosEntrada ?: $consulta),
            'POST notificacoes.email', 'GET notificacoes.email' => $this->notificacaoController->email($dadosEntrada ?: $consulta),
            'GET notificacoes.template' => $this->notificacaoController->template($consulta),

            // Caso de Uso 8: Planejar Ações Comemorativas
            'POST acoes.planejar', 'POST avisos.acao' => $this->avisoController->acao($dadosEntrada),
            'GET acoes.listar' => ['acoes' => $this->filtrarAcoesDoDepartamento($this->avisoController->listarAcoes($consulta))],
            'PUT acoes.status', 'POST acoes.status' => $this->avisoController->statusAcao($dadosEntrada),

            // Caso de Uso 9: Buscar / Filtrar Pessoas e Datas
            'GET pessoas.buscar' => ['pessoas' => $this->filtrarPessoasDaConta($this->pessoaController->buscar($consulta))],
            'GET pessoas.listar' => ['pessoas' => $this->filtrarPessoasDaConta($this->pessoaController->listar())],

            // Caso de Uso 10: Histórico de Ações Comemorativas
            'GET avisos.historico', 'GET historico.listar' => ['historico' => $this->filtrarHistoricoDoDepartamento($this->avisoController->historico($consulta))],

            // Serviço de Notificações / Calendário
            'GET calendario.ics' => $this->notificacaoController->exportarICS($consulta),
            'POST notificacoes.disparar-rotina' => $this->notificacaoController->rotinaAlertas(),

            // Notas
            'POST notas.criar' => $this->criarNota($dadosEntrada),
            'PUT notas.editar', 'POST notas.editar' => $this->editarNota($dadosEntrada),
            'DELETE notas.excluir', 'POST notas.excluir' => $this->excluirNota($dadosEntrada),

            default => throw new ApiException("Rota '{$metodo} {$rota}' não encontrada.", 404),
        };
    }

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

    private function atorAtual(): string
    {
        $usuarioId = $this->usuarioId(false);
        if (!$usuarioId) {
            return Ator::RH;
        }
        if ($this->usandoMemoria) {
            $ator = (string) ($_SESSION['usuario_perfil'] ?? $_SESSION['ator_ativo'] ?? Ator::RH);
            return in_array($ator, Ator::selecionaveis(), true) ? $ator : Ator::CLIENTE;
        }

        $instrucao = $this->bancoDeDados()->prepare(
            'SELECT perfil FROM tbUsuarios WHERE usuario_id = :usuario_id LIMIT 1'
        );
        $instrucao->execute(['usuario_id' => $usuarioId]);
        $ator = $instrucao->fetchColumn();
        if ($ator === false) {
            throw new ApiException('Conta não encontrada. Entre novamente.', 401);
        }
        $ator = (string) $ator;
        if (!in_array($ator, Ator::selecionaveis(), true)) {
            throw new ApiException('A conta possui um papel inválido. Solicite suporte ao administrador.', 403);
        }
        $_SESSION['usuario_perfil'] = $ator;
        $_SESSION['ator_ativo'] = $ator;
        return $ator;
    }

    private function validarPermissao(string $rota, string $ator): void
    {
        $permissoesPorRota = [
            'GET app.dados' => 'app.acessar',
            'PUT conta.perfil' => 'conta.propria',
            'POST conta.perfil' => 'conta.propria',
            'PUT conta.preferencias' => 'conta.propria',
            'POST conta.preferencias' => 'conta.propria',
            'POST auth.alterar-senha' => 'app.acessar',
            'GET banco.status' => 'usuarios.gerenciar',
            'GET atores.listar' => 'app.acessar',
            'POST atores.selecionar' => 'app.acessar',
            'GET usuarios.listar' => 'usuarios.gerenciar',
            'POST usuarios.criar' => 'usuarios.gerenciar',
            'PUT usuarios.editar' => 'usuarios.gerenciar',
            'DELETE usuarios.excluir' => 'usuarios.gerenciar',
            'PUT usuarios.ator' => 'usuarios.gerenciar',
            'POST usuarios.ator' => 'usuarios.gerenciar',
            'POST pessoas.cadastrar' => 'pessoas.gerenciar',
            'POST aniversarios.criar' => 'pessoas.gerenciar',
            'PUT pessoas.editar' => 'pessoas.gerenciar',
            'POST pessoas.editar' => 'pessoas.gerenciar',
            'PUT aniversarios.editar' => 'pessoas.gerenciar',
            'POST aniversarios.editar' => 'pessoas.gerenciar',
            'DELETE pessoas.excluir' => 'pessoas.gerenciar',
            'POST pessoas.excluir' => 'pessoas.gerenciar',
            'DELETE aniversarios.excluir' => 'pessoas.gerenciar',
            'POST aniversarios.excluir' => 'pessoas.gerenciar',
            'PUT preferencias.definir' => 'preferencias.proprias',
            'POST preferencias.definir' => 'preferencias.proprias',
            'GET preferencias.obter' => 'preferencias.proprias',
            'POST alertas.configurar' => 'alertas.gerenciar',
            'POST avisos.alerta' => 'alertas.gerenciar',
            'GET aniversarios.proximos' => 'aniversarios.ver',
            'GET aniversarios.mes' => 'aniversarios.ver',
            'GET aniversarios.resumo' => 'aniversarios.ver',
            'GET aniversarios.estatisticas' => 'aniversarios.ver',
            'POST avisos.notificar' => 'notificacoes.gerenciar',
            'POST avisos.mensagem' => 'mensagens.enviar',
            'POST notificacoes.whatsapp' => 'mensagens.enviar',
            'GET notificacoes.whatsapp' => 'mensagens.enviar',
            'POST notificacoes.email' => 'mensagens.enviar',
            'GET notificacoes.email' => 'mensagens.enviar',
            'GET notificacoes.template' => 'mensagens.enviar',
            'POST acoes.planejar' => 'acoes.gerenciar',
            'POST avisos.acao' => 'acoes.gerenciar',
            'GET acoes.listar' => 'acoes.gerenciar',
            'PUT acoes.status' => 'acoes.gerenciar',
            'POST acoes.status' => 'acoes.gerenciar',
            'GET pessoas.buscar' => 'aniversarios.ver',
            'GET pessoas.listar' => 'aniversarios.ver',
            'GET avisos.historico' => 'historico.ver',
            'GET historico.listar' => 'historico.ver',
            'GET calendario.ics' => 'calendario.exportar',
            'POST notificacoes.disparar-rotina' => 'notificacoes.rotina',
            'POST notas.criar' => 'notas.gerenciar',
            'PUT notas.editar' => 'notas.gerenciar',
            'POST notas.editar' => 'notas.gerenciar',
            'DELETE notas.excluir' => 'notas.gerenciar',
            'POST notas.excluir' => 'notas.gerenciar',
        ];
        $permissao = $permissoesPorRota[$rota] ?? 'app.acessar';
        if ($permissao === 'usuarios.gerenciar') {
            if ($ator !== Ator::ADMIN) {
                throw new ApiException('Somente o administrador pode gerenciar contas de usuários.', 403);
            }
            return;
        }
        if (!Ator::pode($ator, $permissao)) {
            throw new ApiException('Seu papel não permite realizar esta operação.', 403);
        }
    }

    private function validarPessoaDaConta(array $dados): void
    {
        $pessoaId = (int) ($dados['pessoaId'] ?? $dados['id'] ?? 0);
        $pessoa = $pessoaId > 0 ? $this->pessoaRepo->find($pessoaId) : null;
        $emailConta = strtolower((string) ($_SESSION['usuario_login'] ?? ''));
        if (!$pessoa || strtolower((string) $pessoa->email) !== $emailConta) {
            throw new ApiException('Você só pode alterar preferências vinculadas à sua conta.', 403);
        }
    }

    private function departamentoDaConta(): string
    {
        if (isset($_SESSION['usuario_departamento'])) {
            return trim((string) $_SESSION['usuario_departamento']);
        }
        $usuarioId = $this->usuarioId(false);
        if (!$usuarioId || $this->usandoMemoria) {
            return '';
        }
        $instrucao = $this->bancoDeDados()->prepare(
            'SELECT departamento FROM tbUsuarios WHERE usuario_id = :usuario_id LIMIT 1'
        );
        $instrucao->execute(['usuario_id' => $usuarioId]);
        $departamento = trim((string) ($instrucao->fetchColumn() ?: ''));
        $_SESSION['usuario_departamento'] = $departamento;
        return $departamento;
    }

    private function validarPessoaNoDepartamento(array $dados, string $departamento): void
    {
        $pessoaId = (int) ($dados['pessoaId'] ?? $dados['id'] ?? 0);
        $pessoa = $pessoaId > 0 ? $this->pessoaRepo->find($pessoaId) : null;
        if ($departamento === '' || !$pessoa || strcasecmp((string) $pessoa->departamento, $departamento) !== 0) {
            throw new ApiException('O gestor só pode operar sobre pessoas da equipe atribuída à sua conta.', 403);
        }
    }

    private function validarAcaoNoDepartamento(array $dados, string $departamento): void
    {
        $acao = $this->acaoRepo->find((int) ($dados['acaoId'] ?? 0));
        $pessoa = $acao ? $this->pessoaRepo->find($acao->pessoaId) : null;
        if ($departamento === '' || !$pessoa || strcasecmp((string) $pessoa->departamento, $departamento) !== 0) {
            throw new ApiException('O gestor só pode atualizar ações da equipe atribuída à sua conta.', 403);
        }
    }

    private function filtrarAcoesDoDepartamento(array $acoes): array
    {
        if ($this->atorAtual() !== Ator::GESTOR) {
            return $acoes;
        }
        $departamento = $this->departamentoDaConta();
        return array_values(array_filter($acoes, function (array $acao) use ($departamento): bool {
            $pessoa = $this->pessoaRepo->find((int) ($acao['pessoaId'] ?? 0));
            return $departamento !== '' && $pessoa !== null
                && strcasecmp((string) $pessoa->departamento, $departamento) === 0;
        }));
    }

    private function filtrarHistoricoDoDepartamento(array $historico): array
    {
        if ($this->atorAtual() !== Ator::GESTOR) {
            return $historico;
        }
        $departamento = $this->departamentoDaConta();
        return array_values(array_filter($historico, function (array $registro) use ($departamento): bool {
            $pessoa = $this->pessoaRepo->find((int) ($registro['pessoaId'] ?? 0));
            return $departamento !== '' && $pessoa !== null
                && strcasecmp((string) $pessoa->departamento, $departamento) === 0;
        }));
    }

    private function filtrarPessoasDaConta(array $pessoas): array
    {
        $ator = $this->atorAtual();
        if ($ator === Ator::GESTOR) {
            $departamento = $this->departamentoDaConta();
            return array_values(array_filter(
                $pessoas,
                static fn(array $pessoa): bool => $departamento !== ''
                    && strcasecmp((string) ($pessoa['departamento'] ?? ''), $departamento) === 0
            ));
        }
        if (!in_array($ator, [Ator::COLABORADOR, Ator::CLIENTE], true)) {
            return $pessoas;
        }
        $emailConta = strtolower((string) ($_SESSION['usuario_login'] ?? ''));
        return array_values(array_filter(
            $pessoas,
            static fn(array $pessoa): bool => strtolower((string) ($pessoa['email'] ?? '')) === $emailConta
        ));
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

    private function bancoDeDados(): PDO
    {
        return $this->pdo ??= Connection::obter();
    }

    private function garantirTabelasEEstruturas(): void
    {
        // Cria tabelas e adiciona novas colunas se ainda não existirem
        try {
            $pdo = $this->bancoDeDados();

            try {
                $pdo->exec("ALTER TABLE tbUsuarios ADD COLUMN perfil VARCHAR(30) NOT NULL DEFAULT 'Cliente'");
            } catch (\Throwable) {
                // A coluna já existe em instalações atualizadas.
            }
            try {
                $pdo->exec('ALTER TABLE tbUsuarios ADD COLUMN departamento VARCHAR(100) DEFAULT NULL');
            } catch (\Throwable) {
                // A coluna já existe em instalações atualizadas.
            }
            try {
                $pdo->exec('ALTER TABLE tbUsuarios ADD COLUMN senha_alteracao_pendente TINYINT(1) NOT NULL DEFAULT 0');
            } catch (\Throwable) {
                // A coluna já existe em instalações atualizadas.
            }
            try {
                $pdo->exec('ALTER TABLE tbUsuarios ADD COLUMN senha_alteracao_pendente TINYINT(1) NOT NULL DEFAULT 0');
            } catch (\Throwable) {
                // A coluna já existe em instalações atualizadas.
            }
            $papeisValidos = "'" . implode("','", Ator::selecionaveis()) . "'";
            $pdo->exec("UPDATE tbUsuarios SET perfil = '" . Ator::CLIENTE . "' WHERE perfil NOT IN ({$papeisValidos}) OR perfil IS NULL");
            $administradores = (int) $pdo->query(
                "SELECT COUNT(*) FROM tbUsuarios WHERE perfil = '" . Ator::ADMIN . "'"
            )->fetchColumn();
            if ($administradores === 0) {
                $primeiroUsuario = $pdo->query(
                    'SELECT usuario_id FROM tbUsuarios ORDER BY usuario_id LIMIT 1'
                )->fetchColumn();
                if ($primeiroUsuario !== false) {
                    $rebaixarPadrao = $pdo->prepare(
                        'UPDATE tbUsuarios SET perfil = :perfil
                         WHERE usuario_id <> :usuario_id AND perfil = :perfil_padrao'
                    );
                    $rebaixarPadrao->execute([
                        'perfil' => Ator::CLIENTE,
                        'usuario_id' => $primeiroUsuario,
                        'perfil_padrao' => Ator::RH,
                    ]);
                    $promover = $pdo->prepare(
                        'UPDATE tbUsuarios SET perfil = :perfil WHERE usuario_id = :usuario_id'
                    );
                    $promover->execute(['perfil' => Ator::ADMIN, 'usuario_id' => $primeiroUsuario]);
                }
            }

            // Garantir tabela de tipos de pessoa
            $pdo->exec("CREATE TABLE IF NOT EXISTS tbPessoaTipo (
                pessoa_tipo_id INT AUTO_INCREMENT PRIMARY KEY,
                descricao VARCHAR(50) NOT NULL UNIQUE
            ) ENGINE=InnoDB");

            // Semear tipos se estiver vazia
            $qtd = (int) $pdo->query("SELECT COUNT(*) FROM tbPessoaTipo")->fetchColumn();
            if ($qtd === 0) {
                $tipos = ['Colaborador', 'Cliente', 'Contato Externo', 'Família', 'Amigos', 'Trabalho', 'Outros'];
                $insercao = $pdo->prepare("INSERT INTO tbPessoaTipo (descricao) VALUES (?)");
                foreach ($tipos as $tipoAtual) {
                    try { $insercao->execute([$tipoAtual]); } catch (\Throwable) {}
                }
            }

            // Garantir tabela tbPessoas
            $pdo->exec("CREATE TABLE IF NOT EXISTS tbPessoas (
                pessoa_id INT AUTO_INCREMENT PRIMARY KEY,
                nome VARCHAR(200) NOT NULL,
                email VARCHAR(100) DEFAULT NULL,
                telefone VARCHAR(20) DEFAULT NULL,
                cpf VARCHAR(14) DEFAULT NULL,
                nascimento DATE NOT NULL,
                pessoa_tipo_id INT NOT NULL,
                cargo VARCHAR(100) DEFAULT NULL,
                departamento VARCHAR(100) DEFAULT NULL,
                gestor_responsavel VARCHAR(100) DEFAULT NULL,
                consentimento TINYINT(1) DEFAULT 1,
                canal_preferido VARCHAR(30) DEFAULT 'WhatsApp',
                dias_antecedencia INT DEFAULT 3,
                observacoes_celebracao TEXT DEFAULT NULL,
                criado_por INT DEFAULT NULL,
                atualizado_por INT DEFAULT NULL,
                criado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                atualizado_em DATE DEFAULT NULL
            ) ENGINE=InnoDB");

            // Garantir novas colunas em tbPessoas caso já existisse
            $colunas = [
                'email' => "VARCHAR(100) DEFAULT NULL",
                'cargo' => "VARCHAR(100) DEFAULT NULL",
                'departamento' => "VARCHAR(100) DEFAULT NULL",
                'gestor_responsavel' => "VARCHAR(100) DEFAULT NULL",
                'consentimento' => "TINYINT(1) DEFAULT 1",
                'canal_preferido' => "VARCHAR(30) DEFAULT 'WhatsApp'",
                'dias_antecedencia' => "INT DEFAULT 3",
                'observacoes_celebracao' => "TEXT DEFAULT NULL",
            ];
            foreach ($colunas as $col => $tipo) {
                try {
                    $pdo->exec("ALTER TABLE tbPessoas ADD COLUMN {$col} {$tipo}");
                } catch (\Throwable) {}
            }

            // Garantir tabela tbAvisos
            $pdo->exec("CREATE TABLE IF NOT EXISTS tbAvisos (
                aviso_id INT AUTO_INCREMENT PRIMARY KEY,
                aviso TEXT NOT NULL,
                pessoa_id INT NOT NULL,
                aviso_tipo_id INT NOT NULL,
                observacao VARCHAR(255) DEFAULT '',
                ator VARCHAR(50) DEFAULT 'Sistema',
                canal VARCHAR(30) DEFAULT 'Sistema',
                atualizado_em DATETIME NOT NULL
            ) ENGINE=InnoDB");

            // Garantir tabela tbAcoesComemorativas
            $pdo->exec("CREATE TABLE IF NOT EXISTS tbAcoesComemorativas (
                acao_id INT AUTO_INCREMENT PRIMARY KEY,
                pessoa_id INT NOT NULL,
                tipo_acao VARCHAR(50) NOT NULL,
                descricao TEXT NOT NULL,
                responsavel VARCHAR(100) NOT NULL,
                data_planejada DATE NOT NULL,
                orcamento DECIMAL(10,2) DEFAULT 0.00,
                status VARCHAR(30) DEFAULT 'Planejada',
                criado_por INT DEFAULT NULL,
                criado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB");
        } catch (\Throwable) {}
    }

    private function obterPessoasIniciaisMemoria(): array
    {
        $hoje = new DateTimeImmutable('today');
        $ano = (int)$hoje->format('Y');

        // Cria exemplos para cada tipo de ator e demonstrar todos os casos de uso
        return [
            new Pessoa(
                id: 1,
                nome: 'Mariana Silva (Colaboradora)',
                email: 'mariana.silva@empresa.com',
                telefone: '(11) 98765-4321',
                nascimento: new DateTimeImmutable(sprintf('%04d-%02d-%02d', $ano - 28, (int)$hoje->format('m'), max(1, (int)$hoje->format('d') + 2))),
                pessoaTipoId: 1, // Colaborador
                cargo: 'Desenvolvedora Sênior',
                departamento: 'TI / Engenharia',
                gestorResponsavel: 'Carlos Gestor',
                consentimento: true,
                canalPreferido: 'WhatsApp',
                diasAntecedencia: 3,
                observacoesCelebracao: 'Prefere bolo de chocolate, celebração presencial com a equipe',
                grupoDescricao: 'Colaborador'
            ),
            new Pessoa(
                id: 2,
                nome: 'Roberto Almeida (Cliente VIP)',
                email: 'roberto@clientevip.com.br',
                telefone: '(21) 99887-1122',
                nascimento: new DateTimeImmutable(sprintf('%04d-%02d-%02d', $ano - 42, (int)$hoje->format('m'), max(1, (int)$hoje->format('d') + 5))),
                pessoaTipoId: 2, // Cliente
                cargo: 'Diretor Comercial',
                departamento: 'Carteira Grandes Contas',
                gestorResponsavel: 'Ana Dono da Conta',
                consentimento: true,
                canalPreferido: 'E-mail',
                diasAntecedencia: 5,
                observacoesCelebracao: 'Enviar kit brinde institucional e mensagem executiva',
                grupoDescricao: 'Cliente'
            ),
            new Pessoa(
                id: 3,
                nome: 'Fernanda Lima (Gestora)',
                email: 'fernanda.lima@empresa.com',
                telefone: '(11) 97123-4567',
                nascimento: new DateTimeImmutable(sprintf('%04d-%02d-%02d', $ano - 35, (int)$hoje->format('m'), max(1, (int)$hoje->format('d')))),
                pessoaTipoId: 1, // Colaborador
                cargo: 'Coordenadora de Recursos Humanos',
                departamento: 'RH / Pessoas',
                gestorResponsavel: 'Diretoria',
                consentimento: true,
                canalPreferido: 'WhatsApp',
                diasAntecedencia: 3,
                observacoesCelebracao: 'Café da manhã especial com equipe de RH',
                grupoDescricao: 'Colaborador'
            ),
            new Pessoa(
                id: 4,
                nome: 'Lucas Mendes (Contato Externo)',
                email: 'lucas.mendes@parceiro.com',
                telefone: '(31) 98456-7890',
                nascimento: new DateTimeImmutable(sprintf('%04d-%02d-%02d', $ano - 31, ((int)$hoje->format('m') % 12) + 1, 15)),
                pessoaTipoId: 3, // Contato Externo
                cargo: 'Consultor de Parcerias',
                departamento: 'Parcerias Estratégicas',
                gestorResponsavel: 'Carlos Gestor',
                consentimento: true,
                canalPreferido: 'WhatsApp',
                diasAntecedencia: 7,
                observacoesCelebracao: 'Mensagem cordial de agradecimento e parceria',
                grupoDescricao: 'Contato Externo'
            ),
        ];
    }
}
