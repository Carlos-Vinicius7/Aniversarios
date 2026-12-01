<?php
use App\ApiException;
use App\Controller\ApiController;
use App\Models\Ator;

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
