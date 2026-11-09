<?php
namespace App\Models;

class Ator
{
    public const RH = 'RH';
    public const GESTOR = 'Gestor';
    public const COLABORADOR = 'Colaborador';
    public const CLIENTE = 'Cliente';
    public const ADMIN = 'Administrador';
    public const SERVICO_NOTIFICACAO = 'Serviço de Notificações / Calendário';

    private const PERMISSOES = [
        self::ADMIN => ['*'],
        self::RH => [
            'pessoas.gerenciar', 'aniversarios.ver', 'alertas.gerenciar',
            'mensagens.enviar', 'acoes.gerenciar', 'historico.ver',
            'notificacoes.gerenciar', 'calendario.exportar', 'notas.gerenciar',
            'notificacoes.rotina', 'app.acessar', 'conta.propria',
        ],
        self::GESTOR => [
            'aniversarios.ver', 'alertas.gerenciar', 'mensagens.enviar',
            'acoes.gerenciar', 'historico.ver', 'notificacoes.gerenciar',
            'calendario.exportar', 'notas.gerenciar', 'app.acessar', 'conta.propria',
        ],
        self::COLABORADOR => ['aniversarios.ver', 'preferencias.proprias', 'notas.gerenciar', 'app.acessar', 'conta.propria'],
        self::CLIENTE => ['preferencias.proprias', 'app.acessar', 'conta.propria'],
    ];

    public static function selecionaveis(): array
    {
        return [self::ADMIN, self::RH, self::GESTOR, self::COLABORADOR, self::CLIENTE];
    }

    public static function pode(string $atorId, string $permissao): bool
    {
        $permissoes = self::PERMISSOES[$atorId] ?? [];
        return in_array('*', $permissoes, true) || in_array($permissao, $permissoes, true);
    }

    public static function todos(): array
    {
        return [
            [
                'id' => self::RH,
                'nome' => 'RH / Recursos Humanos',
                'descricao' => 'Mantém cadastros e organiza ações internas (brindes, cartões e eventos).',
                'icone' => 'bi-people-fill',
                'nivel' => 2,
                'limites' => 'Gerencia cadastros, alertas, mensagens e ações da organização.',
                'permissoes' => ['cadastrar_pessoa', 'editar_aniversario', 'planejar_acao', 'notificar_responsaveis', 'ver_todos']
            ],
            [
                'id' => self::GESTOR,
                'nome' => 'Gestor(a) / Responsável pela Equipe',
                'descricao' => 'Acompanha aniversários da equipe ou carteira e recebe alertas com antecedência.',
                'icone' => 'bi-briefcase-fill',
                'nivel' => 3,
                'limites' => 'Acompanha somente a equipe atribuída e gerencia alertas e ações; não administra cadastros nem usuários.',
                'permissoes' => ['acompanhar_equipe', 'receber_alertas', 'enviar_mensagem', 'planejar_acao_equipe']
            ],
            [
                'id' => self::COLABORADOR,
                'nome' => 'Colaborador(a) / Funcionário(a)',
                'descricao' => 'Ajusta preferências de celebração, privacidade e consentimento de contato.',
                'icone' => 'bi-person-badge-fill',
                'nivel' => 4,
                'limites' => 'Consulta aniversários permitidos e altera apenas as próprias preferências.',
                'permissoes' => ['definir_preferencias', 'ajustar_consentimento', 'ver_colegas']
            ],
            [
                'id' => self::CLIENTE,
                'nome' => 'Cliente / Contato Externo',
                'descricao' => 'Recebe ações e comunicações comemorativas personalizadas.',
                'icone' => 'bi-star-fill',
                'nivel' => 5,
                'limites' => 'Não administra dados internos da organização.',
                'permissoes' => ['receber_comunicacao', 'receber_brinde']
            ],
            [
                'id' => self::ADMIN,
                'nome' => 'Administrador(a) do Sistema',
                'descricao' => 'Gerencia políticas, permissões, parâmetros e integrações globais.',
                'icone' => 'bi-shield-lock-fill',
                'nivel' => 1,
                'limites' => 'Acesso total, inclusive gerenciamento dos papéis das contas.',
                'permissoes' => ['gerenciar_politicas', 'gerenciar_integracoes', 'auditoria_historico', 'acesso_total']
            ],
            [
                'id' => self::SERVICO_NOTIFICACAO,
                'nome' => 'Serviço de Notificações / Calendário',
                'descricao' => 'Integrações com e-mail, WhatsApp (links/disparos) e sincronização de agendas (.ics).',
                'icone' => 'bi-bell-fill',
                'nivel' => null,
                'limites' => 'Papel interno do sistema; não pode ser atribuído a uma conta.',
                'permissoes' => ['disparar_rotina_alertas', 'gerar_link_whatsapp', 'exportar_ics', 'notificar_automatico']
            ],
        ];
    }

    public static function existe(string $atorId): bool
    {
        return in_array($atorId, [
            self::RH,
            self::GESTOR,
            self::COLABORADOR,
            self::CLIENTE,
            self::ADMIN,
            self::SERVICO_NOTIFICACAO,
        ], true);
    }
}
