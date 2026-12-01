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

trait ApiAuthorizationMethods
{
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

}
