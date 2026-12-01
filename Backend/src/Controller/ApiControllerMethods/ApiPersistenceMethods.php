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

trait ApiPersistenceMethods
{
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
