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

require_once __DIR__ . '/ApiControllerMethods/ApiUserManagementMethods.php';
require_once __DIR__ . '/ApiControllerMethods/ApiAuthenticationMethods.php';
require_once __DIR__ . '/ApiControllerMethods/ApiApplicationMethods.php';
require_once __DIR__ . '/ApiControllerMethods/ApiAuthorizationMethods.php';
require_once __DIR__ . '/ApiControllerMethods/ApiPersistenceMethods.php';

class ApiController
{
    use ApiUserManagementMethods, ApiAuthenticationMethods, ApiApplicationMethods, ApiAuthorizationMethods, ApiPersistenceMethods;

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
}
