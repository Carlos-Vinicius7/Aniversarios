<?php
namespace App\Service;

use App\Models\Aviso;
use App\Models\AvisoTipo;
use App\Models\AcaoComemorativa;
use App\Models\Ator;
use App\Repository\AvisoRepositoryInterface;
use App\Repository\PessoaRepositoryInterface;
use App\Repository\AcaoRepositoryInterface;
use DateTimeImmutable;

class AvisoService
{
    public function __construct(
        private AvisoRepositoryInterface $avisoRepo,
        private ?PessoaRepositoryInterface $pessoaRepo = null,
        private ?AcaoRepositoryInterface $acaoRepo = null
    ) {}

    private function criar(
        int $pessoaId,
        int $tipoId,
        string $texto,
        string $obs = '',
        string $ator = 'Sistema',
        string $canal = 'Sistema'
    ): Aviso {
        $pessoaNome = null;
        if ($this->pessoaRepo) {
            $elementoAtual = $this->pessoaRepo->find($pessoaId);
            $pessoaNome = $elementoAtual?->nome;
        }

        $aviso = new Aviso(
            id: $this->avisoRepo->proximoId(),
            aviso: $texto,
            pessoaId: $pessoaId,
            avisoTipoId: $tipoId,
            observacao: $obs,
            atualizadoEm: new DateTimeImmutable(),
            ator: $ator,
            canal: $canal,
            pessoaNome: $pessoaNome
        );
        $this->avisoRepo->save($aviso);
        return $aviso;
    }

    /**
     * Caso de Uso 4: Configurar Alertas
     * Antecedência, horários e responsáveis
     * Atores: RH, Gestor, Administrador
     */
    public function configurarAlerta(
        int $pessoaId,
        int $diasAntecedencia = 3,
        array|string $responsaveis = ['RH', 'Gestor'],
        string $horario = '09:00',
        array $canais = ['E-mail', 'WhatsApp'],
        string $ator = Ator::GESTOR
    ): Aviso {
        $textoResponsaveis = is_array($responsaveis) ? implode(', ', $responsaveis) : $responsaveis;
        $textoCanais = is_array($canais) ? implode(', ', $canais) : $canais;

        $texto = "Alerta configurado com {$diasAntecedencia} dia(s) de antecedência às {$horario}";
        $obs = "Responsáveis: {$textoResponsaveis} | Canais: {$textoCanais}";

        return $this->criar(
            pessoaId: $pessoaId,
            tipoId: AvisoTipo::ALERTA,
            texto: $texto,
            obs: $obs,
            ator: $ator,
            canal: $textoCanais
        );
    }

    /**
     * Caso de Uso 6: Notificar Responsáveis
     * Alertas para RH, gestores e equipes
     * Atores: Serviço de Notificações, RH, Gestor
     */
    public function notificarResponsaveis(
        int $pessoaId,
        array $responsaveis = ['RH', 'Gestor'],
        string $mensagemCustom = '',
        string $ator = Ator::SERVICO_NOTIFICACAO
    ): array {
        $avisos = [];
        $pessoa = $this->pessoaRepo?->find($pessoaId);
        $nomePessoa = $pessoa ? $pessoa->nome : "Pessoa #{$pessoaId}";
        $dias = $pessoa ? $pessoa->diasRestantes() : 0;

        $tempoTexto = $dias === 0 ? "é hoje!" : "será em {$dias} dia(s)";

        foreach ($responsaveis as $resp) {
            $texto = $mensagemCustom !== ''
                ? $mensagemCustom
                : "Notificação para {$resp}: Aniversário de {$nomePessoa} {$tempoTexto}";

            $avisos[] = $this->criar(
                pessoaId: $pessoaId,
                tipoId: AvisoTipo::NOTIFICACAO,
                texto: $texto,
                obs: "Destinatário: {$resp}",
                ator: $ator,
                canal: 'Notificação Interna'
            );
        }
        return $avisos;
    }

    /**
     * Caso de Uso 7: Enviar Mensagem ao Aniversariante
     * Mensagens automáticas ou manuais
     * Atores: RH, Gestor, Colega
     */
    public function enviarMensagem(
        int $pessoaId,
        string $mensagem,
        string $canal = 'WhatsApp',
        bool $automatica = false,
        string $ator = Ator::RH
    ): Aviso {
        $origem = $automatica ? 'Envio automático' : 'Envio manual';
        $obs = "{$origem} via {$canal}";

        return $this->criar(
            pessoaId: $pessoaId,
            tipoId: AvisoTipo::MENSAGEM,
            texto: $mensagem,
            obs: $obs,
            ator: $ator,
            canal: $canal
        );
    }

    /**
     * Caso de Uso 8: Planejar Ações Comemorativas
     * Brindes, cartões e eventos internos
     * Atores: RH, Gestor
     */
    public function planejarAcao(
        int $pessoaId,
        string $tipoAcao = AcaoComemorativa::TIPO_BRINDE,
        string $descricao = '',
        string $responsavel = 'RH',
        string $dataPlanejada = 'today',
        float $orcamento = 0.0,
        string $ator = Ator::RH
    ): AcaoComemorativa {
        $pessoa = $this->pessoaRepo?->find($pessoaId);
        $nomePessoa = $pessoa ? $pessoa->nome : "Pessoa #{$pessoaId}";

        $acao = new AcaoComemorativa(
            id: 0,
            pessoaId: $pessoaId,
            tipoAcao: $tipoAcao,
            descricao: $descricao,
            responsavel: $responsavel,
            dataPlanejada: new DateTimeImmutable($dataPlanejada),
            orcamento: $orcamento,
            status: AcaoComemorativa::STATUS_PLANEJADA,
            pessoaNome: $nomePessoa
        );

        if ($this->acaoRepo) {
            $this->acaoRepo->save($acao);
        }

        // Registra o planejamento da ação no histórico comemorativo
        $this->criar(
            pessoaId: $pessoaId,
            tipoId: AvisoTipo::ACAO,
            texto: "Ação planejada: {$tipoAcao} - {$descricao}",
            obs: "Responsável: {$responsavel} | Orçamento: R$ " . number_format($orcamento, 2, ',', '.'),
            ator: $ator,
            canal: 'Planejamento'
        );

        return $acao;
    }

    /**
     * Atualizar status da Ação Comemorativa (ex: Concluída, Em Andamento)
     */
    public function atualizarStatusAcao(int $acaoId, string $status, string $ator = Ator::RH): ?AcaoComemorativa
    {
        if (!$this->acaoRepo) {
            return null;
        }

        $acao = $this->acaoRepo->find($acaoId);
        if (!$acao) {
            throw new \InvalidArgumentException('Ação comemorativa não encontrada.');
        }

        $acao->status = $status;
        $this->acaoRepo->save($acao);

        // Se concluída, registra marco no histórico
        if ($status === AcaoComemorativa::STATUS_CONCLUIDA) {
            $this->criar(
                pessoaId: $acao->pessoaId,
                tipoId: AvisoTipo::ACAO,
                texto: "Ação concluída: {$acao->tipoAcao} - {$acao->descricao}",
                obs: "Finalizada por {$ator}",
                ator: $ator,
                canal: 'Conclusão'
            );
        }

        return $acao;
    }

    public function listarAcoes(?int $pessoaId = null, ?string $status = null): array
    {
        if (!$this->acaoRepo) {
            return [];
        }

        if ($pessoaId) {
            return $this->acaoRepo->porPessoa($pessoaId);
        }
        if ($status) {
            return $this->acaoRepo->porStatus($status);
        }
        return $this->acaoRepo->all();
    }

    /**
     * Caso de Uso 10: Histórico de Ações Comemorativas
     * Registro de ações realizadas
     */
    public function historico(?int $pessoaId = null, ?int $avisoTipoId = null, ?string $ator = null): array
    {
        if ($pessoaId) {
            return $this->avisoRepo->porPessoa($pessoaId);
        }
        if ($avisoTipoId) {
            return $this->avisoRepo->porTipo($avisoTipoId);
        }
        if ($ator) {
            return $this->avisoRepo->porAtor($ator);
        }
        return $this->avisoRepo->all();
    }
}
