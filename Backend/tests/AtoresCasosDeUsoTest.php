<?php
require_once __DIR__ . '/../autoload.php';

use App\Models\Ator;
use App\ApiException;
use App\Models\Pessoa;
use App\Models\AvisoTipo;
use App\Models\AcaoComemorativa;
use App\Repository\PessoaRepositoryMemoria;
use App\Repository\AvisoRepositoryMemoria;
use App\Repository\AcaoRepositoryMemoria;
use App\Service\PessoaService;
use App\Service\AniversarioService;
use App\Service\PreferenciaService;
use App\Service\AvisoService;
use App\Service\NotificacaoCalendarioService;
use App\Controller\ApiController;

$testesAprovados = 0;
$testesReprovados = 0;

function assertCondition(bool $condicao, string $nomeTeste): void {
    global $testesAprovados, $testesReprovados;
    if ($condicao) {
        echo "  [PASS] {$nomeTeste}\n";
        $testesAprovados++;
    } else {
        echo "  [FAIL] {$nomeTeste}\n";
        $testesReprovados++;
    }
}

echo "\n=======================================================\n";
echo "TESTES DE ATORES E CASOS DE USO (SISTEMA DE ANIVERSÁRIOS)\n";
echo "=======================================================\n\n";

// Inicializa Repositórios e Serviços em Memória
$pessoaRepo = new PessoaRepositoryMemoria();
$avisoRepo = new AvisoRepositoryMemoria();
$acaoRepo = new AcaoRepositoryMemoria();

$pessoaService = new PessoaService($pessoaRepo);
$aniversarioService = new AniversarioService($pessoaRepo);
$preferenciaService = new PreferenciaService($pessoaRepo);
$avisoService = new AvisoService($avisoRepo, $pessoaRepo, $acaoRepo);
$notificacaoService = new NotificacaoCalendarioService($pessoaRepo, $avisoService);

// -----------------------------------------------------------------
// TESTE 1: OS 6 ATORES DO SISTEMA
// -----------------------------------------------------------------
echo "--- TESTANDO OS 6 ATORES DO SISTEMA ---\n";
$atores = Ator::todos();
assertCondition(count($atores) === 6, "Existem exatamente 6 atores definidos");

$nomesAtores = array_column($atores, 'id');
assertCondition(in_array(Ator::RH, $nomesAtores, true), "Ator RH presente");
assertCondition(in_array(Ator::GESTOR, $nomesAtores, true), "Ator Gestor presente");
assertCondition(in_array(Ator::COLABORADOR, $nomesAtores, true), "Ator Colaborador presente");
assertCondition(in_array(Ator::CLIENTE, $nomesAtores, true), "Ator Cliente presente");
assertCondition(in_array(Ator::ADMIN, $nomesAtores, true), "Ator Administrador presente");
assertCondition(in_array(Ator::SERVICO_NOTIFICACAO, $nomesAtores, true), "Ator Serviço de Notificações / Calendário presente");
assertCondition(!in_array(Ator::SERVICO_NOTIFICACAO, Ator::selecionaveis(), true), "Serviço interno não pode ser atribuído a uma conta");
assertCondition(Ator::pode(Ator::GESTOR, 'acoes.gerenciar'), "Gestor pode planejar e acompanhar ações");
assertCondition(!Ator::pode(Ator::COLABORADOR, 'pessoas.gerenciar'), "Colaborador não pode administrar cadastros");
assertCondition(Ator::pode(Ator::ADMIN, 'usuarios.gerenciar'), "Administrador pode gerenciar papéis das contas");

// -----------------------------------------------------------------
// TESTE 2: CASO DE USO 1 — Cadastrar Pessoa / Contato
// -----------------------------------------------------------------
echo "\n--- CASO DE USO 1: Cadastrar Pessoa / Contato ---\n";
$colaborador = $pessoaService->cadastrar([
    'nome' => 'Carlos Oliveira',
    'email' => 'carlos.oliveira@empresa.com',
    'telefone' => '(11) 98888-7777',
    'nascimento' => '1992-05-15',
    'pessoaTipoId' => 1, // Colaborador
    'cargo' => 'Engenheiro de Software',
    'departamento' => 'Engenharia',
    'gestorResponsavel' => 'Juliana Gerente',
    'consentimento' => true,
    'canalPreferido' => 'WhatsApp',
    'diasAntecedencia' => 3,
    'observacoesCelebracao' => 'Gosta de café da manhã'
], Ator::RH);

assertCondition($colaborador->id > 0, "Colaborador cadastrado com ID gerado");
assertCondition($colaborador->nome === 'Carlos Oliveira', "Nome do colaborador correto");
assertCondition($colaborador->cargo === 'Engenheiro de Software', "Cargo registrado");
assertCondition($colaborador->departamento === 'Engenharia', "Equipe/Departamento registrado");

$cliente = $pessoaService->cadastrar([
    'nome' => 'Beatriz Santos',
    'email' => 'beatriz@clientecorp.com',
    'telefone' => '(21) 97777-6666',
    'nascimento' => '1985-08-20',
    'pessoaTipoId' => 2, // Cliente
    'cargo' => 'Diretora de Compras',
    'departamento' => 'Conta Prime',
    'gestorResponsavel' => 'Juliana Gerente',
    'consentimento' => true,
    'canalPreferido' => 'E-mail'
], Ator::GESTOR);

assertCondition($cliente->id > 0, "Cliente cadastrado com ID gerado");
assertCondition($cliente->pessoaTipoId === 2, "Tipo Cliente identificado");

// -----------------------------------------------------------------
// TESTE 3: CASO DE USO 2 — Registrar / Editar Data de Aniversário
// -----------------------------------------------------------------
echo "\n--- CASO DE USO 2: Registrar / Editar Data de Aniversário ---\n";
$pessoaService->editarAniversario($colaborador->id, '1992-05-22', Ator::RH);
$atualizado = $pessoaRepo->find($colaborador->id);

assertCondition($atualizado->nascimento->format('Y-m-d') === '1992-05-22', "Data de nascimento atualizada");
assertCondition($atualizado->diasRestantes() >= 0 && $atualizado->diasRestantes() <= 366, "Cálculo cíclico anual de dias restantes válido");
assertCondition($atualizado->calcularIdade() >= 30, "Cálculo automático de idade válido");

// -----------------------------------------------------------------
// TESTE 4: CASO DE USO 3 — Definir Preferências de Celebração
// -----------------------------------------------------------------
echo "\n--- CASO DE USO 3: Definir Preferências de Celebração ---\n";
// O colaborador altera seu consentimento e canal preferido
$pref = $preferenciaService->definir(
    pessoaId: $colaborador->id,
    consentimento: false, // opt-out de celebrações públicas
    canal: 'E-mail',
    diasAntecedencia: 7,
    observacoes: 'Prefere felicitações discretas apenas por e-mail',
    ator: Ator::COLABORADOR
);

assertCondition($pref->consentimento === false, "Consentimento LGPD atualizado pelo Colaborador");
assertCondition($pref->canalPreferido === 'E-mail', "Canal preferido atualizado para E-mail");
assertCondition($pref->diasAntecedencia === 7, "Antecedência definida para 7 dias");

// -----------------------------------------------------------------
// TESTE 5: CASO DE USO 4 — Configurar Alertas
// -----------------------------------------------------------------
echo "\n--- CASO DE USO 4: Configurar Alertas ---\n";
$alerta = $avisoService->configurarAlerta(
    pessoaId: $colaborador->id,
    diasAntecedencia: 5,
    responsaveis: ['RH', 'Juliana Gerente'],
    horario: '08:30',
    canais: ['WhatsApp', 'E-mail'],
    ator: Ator::GESTOR
);

assertCondition($alerta->id > 0, "Alerta criado no repositório de avisos");
assertCondition($alerta->avisoTipoId === AvisoTipo::ALERTA, "Tipo Alerta (1) registrado");
assertCondition(str_contains($alerta->observacao, 'Juliana Gerente'), "Responsáveis configurados no alerta");

// -----------------------------------------------------------------
// TESTE 6: CASO DE USO 5 — Acompanhar Próximos Aniversários
// -----------------------------------------------------------------
echo "\n--- CASO DE USO 5: Acompanhar Próximos Aniversários ---\n";
// Cadastra um aniversariante para a próxima semana
$hoje = new DateTimeImmutable('today');
$dataProxima = $hoje->modify('+4 days');

$pessoaProxima = $pessoaService->cadastrar([
    'nome' => 'Ana Paula Teste',
    'nascimento' => sprintf('%04d-%02d-%02d', 1996, (int)$dataProxima->format('m'), (int)$dataProxima->format('d')),
    'pessoaTipoId' => 1,
    'departamento' => 'Engenharia',
    'cargo' => 'Analista de QA'
]);

$proximos7dias = $aniversarioService->proximosAniversarios(7, 'Engenharia');
assertCondition(count($proximos7dias) >= 1, "Painel de próximos aniversários filtrou período de 7 dias");
assertCondition($proximos7dias[0]->nome === 'Ana Paula Teste', "Aniversariante mais próximo identificado no topo");

// -----------------------------------------------------------------
// TESTE 7: CASO DE USO 6 — Notificar Responsáveis
// -----------------------------------------------------------------
echo "\n--- CASO DE USO 6: Notificar Responsáveis ---\n";
$avisosNotificacao = $avisoService->notificarResponsaveis(
    pessoaId: $pessoaProxima->id,
    responsaveis: ['RH', 'Gestor da Engenharia'],
    ator: Ator::SERVICO_NOTIFICACAO
);

assertCondition(count($avisosNotificacao) === 2, "2 notificações disparadas para os responsáveis");
assertCondition($avisosNotificacao[0]->avisoTipoId === AvisoTipo::NOTIFICACAO, "Tipo Notificação registrado");
assertCondition($avisosNotificacao[0]->ator === Ator::SERVICO_NOTIFICACAO, "Ator Serviço de Notificações registrado como remetente");

// -----------------------------------------------------------------
// TESTE 8: CASO DE USO 7 — Enviar Mensagem ao Aniversariante
// -----------------------------------------------------------------
echo "\n--- CASO DE USO 7: Enviar Mensagem ao Aniversariante ---\n";
$avisoMsg = $avisoService->enviarMensagem(
    pessoaId: $pessoaProxima->id,
    mensagem: 'Parabéns Ana Paula! Sucesso e felicidades em seu novo ciclo!',
    canal: 'WhatsApp',
    automatica: false,
    ator: Ator::RH
);

assertCondition($avisoMsg->avisoTipoId === AvisoTipo::MENSAGEM, "Tipo Mensagem registrado");
assertCondition(str_contains($avisoMsg->aviso, 'Parabéns Ana Paula'), "Conteúdo da mensagem gravado");

// Link do WhatsApp gerado pelo Serviço de Notificações
$linkWhats = $notificacaoService->gerarLinkWhatsApp('(11) 98888-7777', 'Feliz Aniversário!');
assertCondition(str_contains($linkWhats, 'https://wa.me/5511988887777'), "Link do WhatsApp formatado corretamente");

// -----------------------------------------------------------------
// TESTE 9: CASO DE USO 8 — Planejar Ações Comemorativas
// -----------------------------------------------------------------
echo "\n--- CASO DE USO 8: Planejar Ações Comemorativas ---\n";
$acao = $avisoService->planejarAcao(
    pessoaId: $pessoaProxima->id,
    tipoAcao: AcaoComemorativa::TIPO_EVENTO,
    descricao: 'Bolo temático de morango e cartão assinado na copa',
    responsavel: 'RH / Recursos Humanos',
    dataPlanejada: $dataProxima->format('Y-m-d'),
    orcamento: 120.50,
    ator: Ator::RH
);

assertCondition($acao->id > 0, "Ação comemorativa criada com ID");
assertCondition($acao->status === AcaoComemorativa::STATUS_PLANEJADA, "Status inicial: Planejada");
assertCondition($acao->orcamento === 120.50, "Orçamento planejado de R$ 120,50");

// Conclui a ação
$acaoConcluida = $avisoService->atualizarStatusAcao($acao->id, AcaoComemorativa::STATUS_CONCLUIDA, Ator::RH);
assertCondition($acaoConcluida->status === AcaoComemorativa::STATUS_CONCLUIDA, "Status atualizado para Concluída");

// -----------------------------------------------------------------
// TESTE 10: CASO DE USO 9 — Buscar / Filtrar Pessoas e Datas
// -----------------------------------------------------------------
echo "\n--- CASO DE USO 9: Buscar / Filtrar Pessoas e Datas ---\n";
$buscaNome = $pessoaService->buscarFiltrar('Carlos');
assertCondition(count($buscaNome) === 1, "Busca textual por nome encontrou 1 registro");

$buscaEquipe = $pessoaService->buscarFiltrar(null, null, null, 'Engenharia');
assertCondition(count($buscaEquipe) >= 2, "Filtro por equipe 'Engenharia' encontrou colaboradores da equipe");

$buscaMes = $pessoaService->buscarFiltrar(null, (int)$dataProxima->format('m'));
assertCondition(count($buscaMes) >= 1, "Filtro por mês encontrou aniversariantes do mês correto");

// -----------------------------------------------------------------
// TESTE 11: CASO DE USO 10 — Histórico de Ações Comemorativas
// -----------------------------------------------------------------
echo "\n--- CASO DE USO 10: Histórico de Ações Comemorativas ---\n";
$historicoGeral = $avisoService->historico();
assertCondition(count($historicoGeral) >= 4, "Histórico geral consolidado com alertas, mensagens e ações");

$historicoPessoa = $avisoService->historico(pessoaId: $pessoaProxima->id);
assertCondition(count($historicoPessoa) >= 2, "Histórico filtrado por pessoa física/contato");

// -----------------------------------------------------------------
// TESTE 12: SINCRONIZAÇÃO DE CALENDÁRIO (.ICS)
// -----------------------------------------------------------------
echo "\n--- SERVIÇO DE CALENDÁRIO (.ICS) ---\n";
$ics = $notificacaoService->gerarExportacaoICS();
assertCondition(str_contains($ics, 'BEGIN:VCALENDAR'), "Arquivo iCalendar possui cabeçalho VCALENDAR");
assertCondition(str_contains($ics, 'RRULE:FREQ=YEARLY'), "Eventos de aniversário possuem regra anual de recorrência");

// -----------------------------------------------------------------
// TESTE 13: DISPATCHER DA API (ApiController)
// -----------------------------------------------------------------
echo "\n--- TESTANDO API CONTROLLER DISPATCH ---\n";
$apiController = new ApiController(null, $pessoaRepo, $avisoRepo, $acaoRepo);
$_SESSION = [
    'usuario_id' => 1,
    'usuario_nome' => 'Administrador de Teste',
    'usuario_login' => 'admin@empresa.com',
    'usuario_perfil' => Ator::ADMIN,
    'ator_ativo' => Ator::ADMIN,
];

// Teste de listagem de atores
$respAtores = $apiController->dispatch('atores.listar', 'GET');
assertCondition(isset($respAtores['atores']) && count($respAtores['atores']) === 6, "Rota 'GET atores.listar' retornou 6 atores");
$respUsuariosMemoria = $apiController->dispatch('usuarios.listar', 'GET');
assertCondition(
    isset($respUsuariosMemoria['usuarios']) && $respUsuariosMemoria['usuarios'] === [],
    'Modo em memória não apresenta a conta de demonstração como lista de contas cadastradas'
);

// Teste de cadastro via API
$respCriar = $apiController->dispatch('pessoas.cadastrar', 'POST', [
    'nome' => 'Mariana API Teste',
    'nascimento' => '1998-02-14',
    'pessoaTipoId' => 1,
    'departamento' => 'Marketing',
    'cargo' => 'Social Media'
]);
assertCondition($respCriar['status'] === 'criado' && isset($respCriar['pessoa']['id']), "Rota 'POST pessoas.cadastrar' cadastrou pessoa");

// Teste de busca via API
$respBuscar = $apiController->dispatch('pessoas.buscar', 'GET', ['busca' => 'Mariana']);
assertCondition(isset($respBuscar['pessoas']) && count($respBuscar['pessoas']) >= 1, "Rota 'GET pessoas.buscar' filtrou pessoa cadastrada");

// Teste de planejamento de ação via API
$respAcao = $apiController->dispatch('acoes.planejar', 'POST', [
    'pessoaId' => $respCriar['pessoa']['id'],
    'tipoAcao' => 'Cartão Comemorativo',
    'descricao' => 'Cartão virtual da equipe de Marketing',
    'responsavel' => 'RH'
]);
assertCondition($respAcao['status'] === 'criado' && isset($respAcao['acao']['id']), "Rota 'POST acoes.planejar' planejou ação comemorativa");
$respStatusAcao = $apiController->dispatch('acoes.status', 'POST', [
    'acaoId' => $respAcao['acao']['id'],
    'status' => 'Em Andamento',
]);
assertCondition($respStatusAcao['acao']['status'] === 'Em Andamento', 'Rota de status atualiza uma ação válida');
$statusInvalidoNegado = false;
try {
    $apiController->dispatch('acoes.status', 'POST', [
        'acaoId' => $respAcao['acao']['id'],
        'status' => 'Arbitrário',
    ]);
} catch (ApiException $erroCapturado) {
    $statusInvalidoNegado = $erroCapturado->codigoStatus === 422;
}
assertCondition($statusInvalidoNegado, 'API rejeita status arbitrário em ações');

// Teste de histórico via API
$respHist = $apiController->dispatch('avisos.historico', 'GET');
assertCondition(isset($respHist['historico']) && is_array($respHist['historico']), "Rota 'GET avisos.historico' retornou histórico de ações");

// Teste de rotina de alertas via API
$respRotina = $apiController->dispatch('notificacoes.disparar-rotina', 'POST');
assertCondition($respRotina['status'] === 'sucesso', "Rota 'POST notificacoes.disparar-rotina' executou com sucesso");
$papelAtualizado = $apiController->dispatch('usuarios.ator', 'PUT', [
    'usuarioId' => 1,
    'ator' => Ator::RH,
    'departamento' => 'Engenharia',
]);
assertCondition($papelAtualizado['ator'] === Ator::RH, 'Administrador consegue atribuir papel a uma conta');
$_SESSION['usuario_perfil'] = Ator::ADMIN;
$_SESSION['ator_ativo'] = Ator::ADMIN;

$edicaoPropriaNegada = false;
try {
    $apiController->dispatch('usuarios.editar', 'PUT', [
        'usuarioId' => 1,
        'nome' => 'Administrador de Teste',
        'email' => 'admin@empresa.com',
        'ator' => Ator::ADMIN,
        'departamento' => '',
    ]);
} catch (ApiException $erroCapturado) {
    $edicaoPropriaNegada = $erroCapturado->codigoStatus === 422;
}
assertCondition($edicaoPropriaNegada, 'Administrador não edita a própria conta pelo gerenciamento');
$exclusaoPropriaNegada = false;
try {
    $apiController->dispatch('usuarios.excluir', 'DELETE', ['usuarioId' => 1]);
} catch (ApiException $erroCapturado) {
    $exclusaoPropriaNegada = $erroCapturado->codigoStatus === 422;
}
assertCondition($exclusaoPropriaNegada, 'Administrador não exclui a própria conta');
$edicaoSemBancoNegada = false;
try {
    $apiController->dispatch('usuarios.editar', 'PUT', [
        'usuarioId' => 2,
        'nome' => 'Conta de Teste',
        'email' => 'conta.teste@empresa.com',
        'ator' => Ator::CLIENTE,
        'departamento' => '',
    ]);
} catch (ApiException $erroCapturado) {
    $edicaoSemBancoNegada = $erroCapturado->codigoStatus === 503;
}
assertCondition($edicaoSemBancoNegada, 'Edição de outra conta exige banco conectado');
$exclusaoSemBancoNegada = false;
try {
    $apiController->dispatch('usuarios.excluir', 'DELETE', ['usuarioId' => 2]);
} catch (ApiException $erroCapturado) {
    $exclusaoSemBancoNegada = $erroCapturado->codigoStatus === 503;
}
assertCondition($exclusaoSemBancoNegada, 'Exclusão de outra conta exige banco conectado');

$_SESSION['usuario_perfil'] = Ator::RH;
$_SESSION['ator_ativo'] = Ator::RH;
$listagemContasNegada = false;
try {
    $apiController->dispatch('usuarios.listar', 'GET');
} catch (ApiException $erroCapturado) {
    $listagemContasNegada = $erroCapturado->codigoStatus === 403;
}
assertCondition($listagemContasNegada, 'API bloqueia a listagem de contas para atores sem permissão');
$criacaoContaNegada = false;
try {
    $apiController->dispatch('usuarios.criar', 'POST', [
        'nome' => 'Conta não autorizada',
        'email' => 'nao.autorizada@empresa.com',
        'ator' => Ator::CLIENTE,
    ]);
} catch (ApiException $erroCapturado) {
    $criacaoContaNegada = $erroCapturado->codigoStatus === 403;
}
assertCondition($criacaoContaNegada, 'API bloqueia criação de contas para atores sem permissão');
$alteracaoPapelNegada = false;
try {
    $apiController->dispatch('usuarios.ator', 'PUT', [
        'usuarioId' => 1,
        'ator' => Ator::CLIENTE,
    ]);
} catch (ApiException $erroCapturado) {
    $alteracaoPapelNegada = $erroCapturado->codigoStatus === 403;
}
assertCondition($alteracaoPapelNegada, 'API bloqueia alteração de papéis para atores sem permissão');
$edicaoContaNegada = false;
try {
    $apiController->dispatch('usuarios.editar', 'PUT', [
        'usuarioId' => 2,
        'nome' => 'Conta de Teste',
        'email' => 'conta.teste@empresa.com',
        'ator' => Ator::CLIENTE,
        'departamento' => '',
    ]);
} catch (ApiException $erroCapturado) {
    $edicaoContaNegada = $erroCapturado->codigoStatus === 403;
}
assertCondition($edicaoContaNegada, 'API bloqueia edição de contas para atores sem permissão');
$exclusaoContaNegada = false;
try {
    $apiController->dispatch('usuarios.excluir', 'DELETE', ['usuarioId' => 2]);
} catch (ApiException $erroCapturado) {
    $exclusaoContaNegada = $erroCapturado->codigoStatus === 403;
}
assertCondition($exclusaoContaNegada, 'API bloqueia exclusão de contas para atores sem permissão');

$_SESSION['usuario_perfil'] = Ator::COLABORADOR;
$cadastroNegado = false;
try {
    $apiController->dispatch('pessoas.cadastrar', 'POST', ['nome' => 'Não autorizado']);
} catch (ApiException $erroCapturado) {
    $cadastroNegado = $erroCapturado->codigoStatus === 403;
}
assertCondition($cadastroNegado, 'API bloqueia cadastro de pessoa para o papel Colaborador');

$foraEquipe = $pessoaService->cadastrar([
    'nome' => 'Pessoa de Outra Equipe',
    'email' => 'outra.equipe@empresa.com',
    'nascimento' => '1990-10-10',
    'pessoaTipoId' => 1,
    'departamento' => 'Financeiro',
]);
$acaoForaEquipe = $avisoService->planejarAcao(
    pessoaId: $foraEquipe->id,
    descricao: 'Ação fora do escopo',
    ator: Ator::RH
);
$_SESSION['usuario_perfil'] = Ator::GESTOR;
$_SESSION['usuario_departamento'] = 'Engenharia';
$pessoasDoGestor = $apiController->dispatch('pessoas.listar', 'GET');
$equipesDoGestor = array_unique(array_column($pessoasDoGestor['pessoas'], 'departamento'));
assertCondition(count($equipesDoGestor) === 1 && reset($equipesDoGestor) === 'Engenharia', 'Gestor só consulta pessoas da equipe atribuída');
$acaoNegada = false;
try {
    $apiController->dispatch('acoes.status', 'POST', [
        'acaoId' => $acaoForaEquipe->id,
        'status' => 'Concluída',
    ]);
} catch (ApiException $erroCapturado) {
    $acaoNegada = $erroCapturado->codigoStatus === 403;
}
assertCondition($acaoNegada, 'Gestor não atualiza ação de outra equipe');

$_SESSION['usuario_perfil'] = Ator::COLABORADOR;
$_SESSION['usuario_login'] = $colaborador->email;
$preferenciaPropria = $apiController->dispatch('preferencias.definir', 'POST', [
    'pessoaId' => $colaborador->id,
    'consentimento' => false,
]);
assertCondition($preferenciaPropria['status'] === 'salvo', 'Colaborador altera suas próprias preferências');
$pessoasDoColaborador = $apiController->dispatch('pessoas.listar', 'GET');
assertCondition(
    count($pessoasDoColaborador['pessoas']) === 1 && $pessoasDoColaborador['pessoas'][0]['id'] === $colaborador->id,
    'Colaborador consulta somente o registro vinculado ao próprio e-mail'
);
$preferenciaAlheiaNegada = false;
try {
    $apiController->dispatch('preferencias.definir', 'POST', [
        'pessoaId' => $cliente->id,
        'consentimento' => false,
    ]);
} catch (ApiException $erroCapturado) {
    $preferenciaAlheiaNegada = $erroCapturado->codigoStatus === 403;
}
assertCondition($preferenciaAlheiaNegada, 'Colaborador não altera preferências de outra conta');
$trocaPapelNegada = false;
try {
    $apiController->dispatch('atores.selecionar', 'POST', ['ator' => Ator::ADMIN]);
} catch (ApiException $erroCapturado) {
    $trocaPapelNegada = $erroCapturado->codigoStatus === 403;
}
assertCondition($trocaPapelNegada, 'Conta não pode se promover alternando o ator ativo');

$_SESSION['usuario_perfil'] = Ator::CLIENTE;
$listagemClienteNegada = false;
try {
    $apiController->dispatch('pessoas.listar', 'GET');
} catch (ApiException $erroCapturado) {
    $listagemClienteNegada = $erroCapturado->codigoStatus === 403;
}
assertCondition($listagemClienteNegada, 'Cliente não acessa cadastros internos');

echo "\n=======================================================\n";
echo "RESULTADO DOS TESTES:\n";
echo "  Total Passou: {$testesAprovados}\n";
echo "  Total Falhou: {$testesReprovados}\n";
echo "=======================================================\n\n";

if ($testesReprovados > 0) {
    exit(1);
}
