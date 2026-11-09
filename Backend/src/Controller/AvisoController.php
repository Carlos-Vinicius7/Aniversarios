<?php
namespace App\Controller;

use App\ApiException;
use App\Models\AcaoComemorativa;
use App\Service\AvisoService;

class AvisoController
{
    public function __construct(private AvisoService $servico) {}

    /**
     * Caso de Uso 4: Configurar Alertas
     */
    public function alerta(array $dados): array
    {
        $pessoaId = (int)($dados['pessoaId'] ?? $dados['id'] ?? 0);
        $dias = (int)($dados['dias'] ?? $dados['diasAntecedencia'] ?? 3);
        $responsaveis = $dados['responsaveis'] ?? ['RH', 'Gestor'];
        $horario = (string)($dados['horario'] ?? '09:00');
        $canais = $dados['canais'] ?? ['E-mail', 'WhatsApp'];
        $ator = (string)($dados['ator'] ?? 'Gestor');

        $aviso = $this->servico->configurarAlerta($pessoaId, $dias, $responsaveis, $horario, $canais, $ator);
        return [
            'status' => 'criado',
            'aviso' => $aviso->toArray(),
        ];
    }

    /**
     * Caso de Uso 6: Notificar Responsáveis
     */
    public function notificar(array $dados): array
    {
        $pessoaId = (int)($dados['pessoaId'] ?? $dados['id'] ?? 0);
        $responsaveis = (array)($dados['responsaveis'] ?? ['RH', 'Gestor']);
        $mensagem = (string)($dados['mensagem'] ?? '');
        $ator = (string)($dados['ator'] ?? 'Serviço de Notificações / Calendário');

        $avisos = $this->servico->notificarResponsaveis($pessoaId, $responsaveis, $mensagem, $ator);
        return [
            'status' => 'criado',
            'avisos' => array_map(fn($itemA) => $itemA->toArray(), $avisos),
        ];
    }

    /**
     * Caso de Uso 7: Enviar Mensagem ao Aniversariante
     */
    public function mensagem(array $dados): array
    {
        $pessoaId = (int)($dados['pessoaId'] ?? $dados['id'] ?? 0);
        $texto = (string)($dados['mensagem'] ?? 'Feliz Aniversário!');
        $canal = (string)($dados['canal'] ?? 'WhatsApp');
        $automatica = (bool)($dados['automatica'] ?? false);
        $ator = (string)($dados['ator'] ?? 'RH');

        $aviso = $this->servico->enviarMensagem($pessoaId, $texto, $canal, $automatica, $ator);
        return [
            'status' => 'criado',
            'aviso' => $aviso->toArray(),
        ];
    }

    /**
     * Caso de Uso 8: Planejar Ações Comemorativas
     */
    public function acao(array $dados): array
    {
        $pessoaId = (int)($dados['pessoaId'] ?? $dados['id'] ?? 0);
        $tipoAcao = (string)($dados['tipoAcao'] ?? 'Brinde / Presente');
        $descricao = trim((string)($dados['descricao'] ?? ''));
        $responsavel = (string)($dados['responsavel'] ?? 'RH');
        $dataPlanejada = (string)($dados['dataPlanejada'] ?? (new \DateTimeImmutable('today'))->format('Y-m-d'));
        $orcamento = (float)($dados['orcamento'] ?? 0.0);
        $ator = (string)($dados['ator'] ?? 'RH');
        $tiposValidos = [
            AcaoComemorativa::TIPO_BRINDE,
            AcaoComemorativa::TIPO_CARTAO,
            AcaoComemorativa::TIPO_EVENTO,
            AcaoComemorativa::TIPO_ALMOCO,
            AcaoComemorativa::TIPO_OUTRO,
        ];
        $dataValida = \DateTimeImmutable::createFromFormat('!Y-m-d', $dataPlanejada);
        if ($pessoaId < 1 || $descricao === '' || strlen($descricao) > 2000
            || trim($responsavel) === '' || strlen($responsavel) > 100
            || !in_array($tipoAcao, $tiposValidos, true)
            || !$dataValida || $dataValida->format('Y-m-d') !== $dataPlanejada
            || !is_finite($orcamento) || $orcamento < 0) {
            throw new ApiException('Revise os dados da ação comemorativa.', 422);
        }

        $acao = $this->servico->planejarAcao(
            pessoaId: $pessoaId,
            tipoAcao: $tipoAcao,
            descricao: $descricao,
            responsavel: $responsavel,
            dataPlanejada: $dataPlanejada,
            orcamento: $orcamento,
            ator: $ator
        );

        return [
            'status' => 'criado',
            'acao' => $acao->toArray(),
        ];
    }

    public function statusAcao(array $dados): array
    {
        $acaoId = (int)($dados['acaoId'] ?? $dados['id'] ?? 0);
        $status = (string)($dados['status'] ?? 'Concluída');
        $ator = (string)($dados['ator'] ?? 'RH');
        if ($acaoId < 1 || !in_array($status, [
            AcaoComemorativa::STATUS_PLANEJADA,
            AcaoComemorativa::STATUS_EM_ANDAMENTO,
            AcaoComemorativa::STATUS_CONCLUIDA,
            AcaoComemorativa::STATUS_CANCELADA,
        ], true)) {
            throw new ApiException('Informe uma ação e um status válidos.', 422);
        }

        $acao = $this->servico->atualizarStatusAcao($acaoId, $status, $ator);
        return [
            'status' => 'atualizado',
            'acao' => $acao?->toArray(),
        ];
    }

    public function listarAcoes(array $consulta = []): array
    {
        $pessoaId = isset($consulta['pessoaId']) ? (int)$consulta['pessoaId'] : null;
        $status = $consulta['status'] ?? null;
        $acoes = $this->servico->listarAcoes($pessoaId, $status);
        return array_map(fn($itemA) => $itemA->toArray(), $acoes);
    }

    /**
     * Caso de Uso 10: Histórico de Ações Comemorativas
     */
    public function historico(array $consulta = []): array
    {
        $pessoaId = isset($consulta['pessoaId']) && $consulta['pessoaId'] !== '' ? (int)$consulta['pessoaId'] : null;
        $tipoId = isset($consulta['tipoId']) && $consulta['tipoId'] !== '' ? (int)$consulta['tipoId'] : null;
        $ator = $consulta['ator'] ?? null;

        $avisos = $this->servico->historico($pessoaId, $tipoId, $ator);
        return array_map(fn($itemA) => $itemA->toArray(), array_values($avisos));
    }
}
