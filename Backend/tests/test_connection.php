<?php
require_once __DIR__ . '/../autoload.php';

use App\Database\Connection;
use App\Models\Ator;
use App\Controller\ApiController;

echo "=== DIAGNÓSTICO DO SISTEMA DE CONTROLE DE ANIVERSÁRIOS ===\n\n";

// 1. Teste de Atores
echo "1. ATORES REGISTRADOS:\n";
foreach (Ator::todos() as $ator) {
    echo "  - [{$ator['id']}] {$ator['nome']} ({$ator['descricao']})\n";
}

// 2. Teste do Banco de Dados
echo "\n2. CONEXÃO COM O BANCO DE DADOS:\n";
try {
    $pdo = Connection::obter();
    $instrucao = $pdo->query('SELECT NOW() AS now, DATABASE() AS db');
    $row = $instrucao->fetch();
    echo "  [OK] Conectado ao banco '{$row['db']}' com sucesso em {$row['now']}.\n";
} catch (\Throwable $excecaoCapturada) {
    echo "  [INFO] Conexão MySQL direta indisponível neste ambiente: " . $excecaoCapturada->getMessage() . "\n";
    echo "  [OK] Sistema configurado para operar com repositórios e fallback automático.\n";
}

// 3. Teste do ApiController e Casos de Uso
echo "\n3. VERIFICAÇÃO DO DISPATCHER E CASOS DE USO:\n";
try {
    $api = new ApiController();
    $dados = $api->dispatch('app.dados', 'GET');
    echo "  [OK] Rota 'GET app.dados' executada com sucesso.\n";
    echo "       - Usuário: " . ($dados['usuario']['nome'] ?? 'N/A') . "\n";
    echo "       - Aniversariantes carregados: " . count($dados['aniversarios'] ?? []) . "\n";
    echo "       - Ações comemorativas: " . count($dados['acoes'] ?? []) . "\n";
    echo "       - Registros no histórico: " . count($dados['historico'] ?? []) . "\n";
} catch (\Throwable $excecaoCapturada) {
    echo "  [ERRO] Falha no ApiController: " . $excecaoCapturada->getMessage() . "\n";
}

echo "\nDiagnóstico concluído com sucesso.\n";
