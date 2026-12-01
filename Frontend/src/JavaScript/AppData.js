/**
 * Central data module. Persistent application data is always loaded from the PHP API.
 * Suporta os 6 Atores e os 10 Casos de Uso do Sistema de Controle de Aniversários.
 */
const DadosAplicacao = (() => {
    const URL_API = new URL('../../../../Backend/src/index.php', document.baseURI);
    const {
        MESES,
        parseDataNascimento,
        calcularIdade,
        calcularDiasRestantes,
        formatarDataBR,
        formatarDataExtenso,
        tempoAtras
    } = AppDataDates;

    let aniversarios = [];
    let notas = [];
    let atividades = [];
    let acoes = [];
    let historico = [];
    let atores = [];
    let atorAtivo = 'RH';
    let usuario = null;
    let preferencias = {
        notificacao_email: true,
        notificacao_push: false,
        lembrete_3_dias: true,
        lembrete_no_dia: true
    };

    async function requisitar(rota, metodo = 'GET', dadosFormulario = null) {
        const enderecoUrl = new URL(URL_API);
        enderecoUrl.searchParams.set('rota', rota);
        const opcoes = {
            method: metodo,
            credentials: 'same-origin',
            headers: { Accept: 'application/json' }
        };
        if (dadosFormulario !== null && metodo !== 'GET') {
            opcoes.headers['Content-Type'] = 'application/json';
            opcoes.body = JSON.stringify(dadosFormulario);
        } else if (dadosFormulario !== null && metodo === 'GET') {
            Object.entries(dadosFormulario).forEach(([chave, valor]) => {
                if (valor !== null && valor !== undefined && valor !== '') {
                    enderecoUrl.searchParams.set(chave, valor);
                }
            });
        }

        let resposta;
        try {
            resposta = await fetch(enderecoUrl, opcoes);
        } catch {
            throw new Error('Não foi possível conectar ao servidor. Verifique a conexão e tente novamente.');
        }

        let resultado;
        try {
            resultado = await resposta.json();
        } catch {
            throw new Error('O servidor retornou uma resposta inválida.');
        }
        if (!resposta.ok) {
            const erro = new Error(resultado.erro || 'Não foi possível concluir a operação.');
            erro.statusCode = resposta.status;
            throw erro;
        }
        return resultado;
    }

    function entrar(email, senha) {
        return requisitar('auth.entrar', 'POST', { email, senha });
    }

    function sair() {
        return requisitar('auth.sair', 'POST');
    }

    function normalizarAniversario(item) {
        return {
            id: String(item.id),
            nome: item.nome,
            email: item.email || '',
            telefone: item.telefone || '',
            dataNascimento: item.dataNascimento || item.nascimento,
            grupo: item.grupo || (item.pessoaTipoId === 2 ? 'Cliente' : item.pessoaTipoId === 3 ? 'Contato Externo' : 'Colaborador'),
            pessoaTipoId: Number(item.pessoaTipoId) || 1,
            cargo: item.cargo || '',
            departamento: item.departamento || item.equipe || '',
            equipe: item.departamento || item.equipe || '',
            gestorResponsavel: item.gestorResponsavel || '',
            consentimento: item.consentimento !== false,
            canalPreferido: item.canalPreferido || 'WhatsApp',
            diasAntecedencia: item.diasAntecedencia !== undefined ? Number(item.diasAntecedencia) : 3,
            observacoesCelebracao: item.observacoesCelebracao || ''
        };
    }

    function normalizarNota(item) {
        return {
            id: String(item.id),
            titulo: item.titulo,
            conteudo: item.conteudo,
            data: item.data
        };
    }

    const dashboard = AppDataDashboard.criar({
        getAniversarios: () => aniversarios,
        getNotas: () => notas,
        getAcoes: () => acoes,
        parseDataNascimento,
        calcularIdade,
        calcularDiasRestantes
    });
    const notasApi = AppDataNotes.criar({
        requisitar,
        normalizarNota,
        getNotas: () => notas,
        atualizarNotas: novasNotas => {
            notas = novasNotas;
        }
    });
    const historicoApi = AppDataHistory.criar({
        requisitar,
        getHistorico: () => historico,
        atualizarHistorico: novoHistorico => {
            historico = novoHistorico;
        }
    });
    const { carregarHistorico, baixarICS, dispararRotinaAlertas } = historicoApi;
    const notificacoesApi = AppDataNotifications.criar({
        requisitar,
        getAtorAtivo: () => atorAtivo,
        getAniversarios: () => aniversarios,
        atualizarAniversarios: novosAniversarios => {
            aniversarios = novosAniversarios;
        },
        carregarHistorico
    });

    async function consultarSessao() {
        return requisitar('auth.sessao');
    }

    async function carregarDados() {
        const dadosFormulario = await requisitar('app.dados');
        aniversarios = (dadosFormulario.aniversarios || []).map(normalizarAniversario);
        notas = (dadosFormulario.notas || []).map(normalizarNota);
        atividades = dadosFormulario.atividades || [];
        usuario = dadosFormulario.usuario;
        usuario.ator = dadosFormulario.atorAtivo || usuario.ator || usuario.perfil || 'Cliente';
        preferencias = dadosFormulario.preferencias;
        acoes = dadosFormulario.acoes || [];
        historico = dadosFormulario.historico || [];
        atores = dadosFormulario.atores || [];
        atorAtivo = dadosFormulario.atorAtivo || 'RH';
        return dadosFormulario.usuario;
    }

    function getUsuario() {
        return usuario;
    }

    async function atualizarPerfil(dadosFormulario) {
        const resultado = await requisitar('conta.perfil', 'PUT', dadosFormulario);
        usuario = resultado.usuario;
        return usuario;
    }

    function getPreferencias() {
        return preferencias;
    }

    async function atualizarPreferencias(dadosFormulario) {
        const resultado = await requisitar('conta.preferencias', 'PUT', dadosFormulario);
        preferencias = resultado.preferencias;
        return preferencias;
    }

    // ============================================
    // GESTÃO DE ATORES
    // ============================================
    function getAtores() {
        return atores;
    }

    function getAtorAtivo() {
        return atorAtivo;
    }

    async function selecionarAtor(novoAtor) {
        if (novoAtor !== atorAtivo) {
            throw new Error('O papel da conta é definido pelo administrador e não pode ser alternado.');
        }
        return atorAtivo;
    }

    async function listarUsuarios() {
        const resultado = await requisitar('usuarios.listar');
        return resultado.usuarios || [];
    }

    async function consultarStatusBanco() {
        return requisitar('banco.status');
    }

    function criarUsuario(nome, email, ator, departamento = '') {
        return requisitar('usuarios.criar', 'POST', { nome: nome, email, ator, departamento });
    }

    function editarUsuario(usuarioId, dadosUsuario) {
        return requisitar('usuarios.editar', 'PUT', { usuarioId, ...dadosUsuario });
    }

    function excluirUsuario(usuarioId) {
        return requisitar('usuarios.excluir', 'DELETE', { usuarioId });
    }

    function alterarSenha(senhaAtual, novaSenha, confirmacao) {
        return requisitar('auth.alterar-senha', 'POST', { senhaAtual, novaSenha, confirmacao });
    }

    async function atualizarAtorUsuario(usuarioId, ator, departamento = '') {
        const resultado = await requisitar('usuarios.ator', 'PUT', { usuarioId, ator, departamento });
        if (String(usuarioId) === String(usuario?.id)) {
            atorAtivo = resultado.ator;
            usuario.ator = resultado.ator;
            usuario.perfil = resultado.ator;
        }
        return resultado;
    }

    // ============================================
    // CASOS DE USO DE PESSOAS / ANIVERSÁRIOS
    // ============================================
    function getAniversarios() {
        return aniversarios;
    }

    async function adicionarAniversario(dadosFormulario) {
        const resultado = await requisitar('pessoas.cadastrar', 'POST', {
            ...dadosFormulario,
            ator: atorAtivo
        });
        const aniversario = normalizarAniversario(resultado.pessoa || resultado.aniversario);
        aniversarios.push(aniversario);
        await carregarHistorico();
        return aniversario;
    }

    async function atualizarAniversario(id, dadosFormulario) {
        const resultado = await requisitar('pessoas.editar', 'POST', {
            ...dadosFormulario,
            id,
            ator: atorAtivo
        });
        const atualizado = normalizarAniversario(resultado.pessoa || resultado.aniversario);
        aniversarios = aniversarios.map(item => item.id === String(id) ? atualizado : item);
        await carregarHistorico();
        return atualizado;
    }

    async function removerAniversario(id) {
        await requisitar('pessoas.excluir', 'POST', { id, ator: atorAtivo });
        aniversarios = aniversarios.filter(item => item.id !== String(id));
    }

    // Caso de Uso 9: Buscar / Filtrar Pessoas e Datas
    function filtrarPessoasLocal({ termo = '', mes: mes = null, tipoId = null, equipe = '', cargo = '' }) {
        return aniversarios.filter(item => {
            if (termo) {
                const busca = termo.toLowerCase();
                const bateNome = item.nome.toLowerCase().includes(busca);
                const bateEmail = item.email.toLowerCase().includes(busca);
                if (!bateNome && !bateEmail) return false;
            }
            if (mes !== null && mes !== '' && Number(mes) > 0) {
                const mesNasc = parseDataNascimento(item.dataNascimento).getMonth() + 1;
                if (mesNasc !== Number(mes)) return false;
            }
            if (tipoId !== null && tipoId !== '') {
                const bateId = Number(tipoId) > 0 && item.pessoaTipoId === Number(tipoId);
                const bateGrupo = item.grupo && item.grupo.toLowerCase() === tipoId.toLowerCase();
                if (!bateId && !bateGrupo) return false;
            }
            if (equipe) {
                if (item.departamento.toLowerCase() !== equipe.toLowerCase()) return false;
            }
            if (cargo) {
                if (!item.cargo.toLowerCase().includes(cargo.toLowerCase())) return false;
            }
            return true;
        });
    }

    // Caso de Uso 8: Planejar Ações Comemorativas
    function getAcoes() {
        return acoes;
    }

    async function planejarAcao({ pessoaId: identificadorPessoa, tipoAcao, descricao, responsavel: responsavelAtual, dataPlanejada, orcamento }) {
        const resultado = await requisitar('acoes.planejar', 'POST', {
            pessoaId: identificadorPessoa,
            tipoAcao,
            descricao,
            responsavel: responsavelAtual,
            dataPlanejada,
            orcamento,
            ator: atorAtivo
        });
        if (resultado.acao) {
            acoes.unshift(resultado.acao);
        }
        await carregarHistorico();
        return resultado.acao;
    }

    async function atualizarStatusAcao(acaoId, status) {
        const resultado = await requisitar('acoes.status', 'POST', {
            acaoId,
            status,
            ator: atorAtivo
        });
        acoes = acoes.map(itemA => String(itemA.id) === String(acaoId) ? resultado.acao : itemA);
        await carregarHistorico();
        return resultado.acao;
    }

    // Caso de Uso 10: Histórico de Ações Comemorativas
    function getHistorico() {
        return historico;
    }

    function getAtividades() {
        return atividades;
    }

    return {
        // Auth e Sessão
        entrar,
        sair,
        consultarSessao,
        carregarDados,
        getUsuario,
        atualizarPerfil,
        getPreferencias,
        atualizarPreferencias,
        // Atores
        getAtores,
        getAtorAtivo,
        selecionarAtor,
        listarUsuarios,
        consultarStatusBanco,
        criarUsuario,
        editarUsuario,
        excluirUsuario,
        alterarSenha,
        atualizarAtorUsuario,
        // Aniversários e Contatos (Casos de Uso 1, 2, 9)
        getAniversarios,
        adicionarAniversario,
        atualizarAniversario,
        removerAniversario,
        filtrarPessoasLocal,
        // Preferências de Celebração (Caso de Uso 3)
        // Alertas e Notificações (Casos de Uso 4, 6)
        // Mensagens ao Aniversariante (Caso de Uso 7)
        ...notificacoesApi,
        // Planejar Ações Comemorativas (Caso de Uso 8)
        getAcoes,
        planejarAcao,
        atualizarStatusAcao,
        // Histórico de Ações Comemorativas (Caso de Uso 10)
        getHistorico,
        carregarHistorico,
        // Serviço de Notificações / Calendário
        baixarICS,
        dispararRotinaAlertas,
        // Dashboards e Próximos (Caso de Uso 5)
        ...dashboard,
        // Notas
        ...notasApi,
        // Atividades
        getAtividades,
        // Helpers
        calcularIdade,
        calcularDiasRestantes,
        formatarDataBR,
        formatarDataExtenso,
        tempoAtras,
        MESES
    };
})();
