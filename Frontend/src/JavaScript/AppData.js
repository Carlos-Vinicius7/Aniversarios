/**
 * Central data module. Persistent application data is always loaded from the PHP API.
 * Suporta os 6 Atores e os 10 Casos de Uso do Sistema de Controle de Aniversários.
 */
const DadosAplicacao = (() => {
    const URL_API = new URL('../../../../Backend/src/index.php', document.baseURI);
    const MESES = [
        'Janeiro', 'Fevereiro', 'Março', 'Abril', 'Maio', 'Junho',
        'Julho', 'Agosto', 'Setembro', 'Outubro', 'Novembro', 'Dezembro'
    ];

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

    // Caso de Uso 3: Definir Preferências de Celebração
    async function definirPreferenciasCelebracao(identificadorPessoa, { consentimento, canalPreferido, diasAntecedencia, observacoes }) {
        const resultado = await requisitar('preferencias.definir', 'POST', {
            pessoaId: identificadorPessoa,
            consentimento,
            canal: canalPreferido,
            dias: diasAntecedencia,
            observacoes,
            ator: atorAtivo
        });
        const indice = aniversarios.findIndex(elementoParagrafo => elementoParagrafo.id === String(identificadorPessoa));
        if (indice !== -1) {
            aniversarios[indice].consentimento = consentimento;
            aniversarios[indice].canalPreferido = canalPreferido;
            aniversarios[indice].diasAntecedencia = diasAntecedencia;
            aniversarios[indice].observacoesCelebracao = observacoes;
        }
        return resultado.preferencia;
    }

    // Caso de Uso 4: Configurar Alertas
    async function configurarAlerta({ pessoaId: identificadorPessoa, diasAntecedencia, responsaveis, horario, canais }) {
        const resultado = await requisitar('alertas.configurar', 'POST', {
            pessoaId: identificadorPessoa,
            dias: diasAntecedencia,
            responsaveis,
            horario,
            canais,
            ator: atorAtivo
        });
        await carregarHistorico();
        return resultado.aviso;
    }

    // Caso de Uso 6: Notificar Responsáveis
    async function notificarResponsaveis({ pessoaId: identificadorPessoa, responsaveis, mensagem }) {
        const resultado = await requisitar('avisos.notificar', 'POST', {
            pessoaId: identificadorPessoa,
            responsaveis,
            mensagem,
            ator: atorAtivo
        });
        await carregarHistorico();
        return resultado.avisos;
    }

    // Caso de Uso 7: Enviar Mensagem ao Aniversariante
    async function enviarMensagem({ pessoaId: identificadorPessoa, mensagem, canal, automatica }) {
        const resultado = await requisitar('avisos.mensagem', 'POST', {
            pessoaId: identificadorPessoa,
            mensagem,
            canal,
            automatica,
            ator: atorAtivo
        });
        await carregarHistorico();
        return resultado.aviso;
    }

    async function obterTemplateMensagem(identificadorPessoa) {
        return requisitar('notificacoes.template', 'GET', { pessoaId: identificadorPessoa });
    }

    async function obterLinkWhatsApp(identificadorPessoa, mensagem = '') {
        return requisitar('notificacoes.whatsapp', 'POST', { pessoaId: identificadorPessoa, mensagem });
    }

    async function obterLinkEmail(identificadorPessoa, assunto = '', mensagem = '') {
        return requisitar('notificacoes.email', 'POST', { pessoaId: identificadorPessoa, assunto, mensagem });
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

    async function carregarHistorico(filtros = {}) {
        const resultado = await requisitar('avisos.historico', 'GET', filtros);
        historico = resultado.historico || [];
        return historico;
    }

    // Serviço de Notificações / Calendário
    async function baixarICS() {
        const resultado = await requisitar('calendario.ics', 'GET');
        const blob = new Blob([resultado.conteudo], { type: 'text/calendar;charset=utf-8' });
        const linkNavegacao = document.createElement('a');
        linkNavegacao.href = URL.createObjectURL(blob);
        linkNavegacao.download = resultado.nomeArquivo || 'aniversarios.ics';
        document.body.appendChild(linkNavegacao);
        linkNavegacao.click();
        document.body.removeChild(linkNavegacao);
    }

    async function dispararRotinaAlertas() {
        const resultado = await requisitar('notificacoes.disparar-rotina', 'POST');
        await carregarHistorico();
        return resultado;
    }

    // ============================================
    // CÁLCULOS E HELPERS
    // ============================================
    function parseDataNascimento(dataISO) {
        const [ano, mes, dia] = dataISO.split('-').map(Number);
        return new Date(ano, mes - 1, dia);
    }

    function calcularIdade(dataNascimento) {
        const hoje = new Date();
        const nasc = parseDataNascimento(dataNascimento);
        let idade = hoje.getFullYear() - nasc.getFullYear();
        if (hoje.getMonth() < nasc.getMonth()
            || (hoje.getMonth() === nasc.getMonth() && hoje.getDate() < nasc.getDate())) {
            idade--;
        }
        return Math.max(0, idade);
    }

    function calcularDiasRestantes(dataNascimento) {
        const hoje = new Date();
        hoje.setHours(0, 0, 0, 0);
        const nasc = parseDataNascimento(dataNascimento);
        let proximo = new Date(hoje.getFullYear(), nasc.getMonth(), nasc.getDate());
        if (proximo < hoje) {
            proximo = new Date(hoje.getFullYear() + 1, nasc.getMonth(), nasc.getDate());
        }
        return Math.ceil((proximo - hoje) / (1000 * 60 * 60 * 24));
    }

    function formatarDataBR(dataISO) {
        if (!dataISO) return '';
        const [ano, mes, dia] = dataISO.split('-');
        return `${dia}/${mes}/${ano}`;
    }

    function formatarDataExtenso(dataISO) {
        if (!dataISO) return '';
        const [ano, mes, dia] = dataISO.split('-');
        return `${String(Number(dia)).padStart(2, '0')} de ${MESES[Number(mes) - 1]}`;
    }

    function tempoAtras(dataISO) {
        if (!dataISO) return '';
        const instante = dataISO.includes(' ') ? dataISO.replace(' ', 'T') : dataISO;
        const diffMin = Math.floor((Date.now() - new Date(instante).getTime()) / 60000);
        if (diffMin < 1) return 'Agora mesmo';
        if (diffMin < 60) return `Há ${diffMin} min`;
        const diffH = Math.floor(diffMin / 60);
        if (diffH < 24) return `Há ${diffH}h`;
        const diffD = Math.floor(diffH / 24);
        if (diffD === 1) return 'Ontem';
        return `Há ${diffD} dias`;
    }

    // Caso de Uso 5: Acompanhar Próximos Aniversários
    function getProximosAniversarios(limite = null, equipe = null, periodoDias = 30) {
        let lista = aniversarios.map(item => ({
            ...item,
            diasRestantes: calcularDiasRestantes(item.dataNascimento),
            idade: calcularIdade(item.dataNascimento)
        }));

        if (equipe) {
            lista = lista.filter(item => item.departamento.toLowerCase() === equipe.toLowerCase());
        }

        if (periodoDias) {
            lista = lista.filter(item => item.diasRestantes <= periodoDias);
        }

        lista.sort((itemA, itemB) => itemA.diasRestantes - itemB.diasRestantes);
        return limite ? lista.slice(0, limite) : lista;
    }

    function getAniversariosDoMes(mes, ano = null, equipe = null) {
        let lista = aniversarios.filter(item => parseDataNascimento(item.dataNascimento).getMonth() === mes);
        if (equipe) {
            lista = lista.filter(item => item.departamento.toLowerCase() === equipe.toLowerCase());
        }
        return lista.map(item => ({
            ...item,
            idade: calcularIdade(item.dataNascimento),
            dia: parseDataNascimento(item.dataNascimento).getDate()
        })).sort((itemA, itemB) => itemA.dia - itemB.dia);
    }

    function getAniversariosPorMesResumo(equipe = null) {
        const resumo = new Array(12).fill(0);
        aniversarios.forEach(item => {
            if (equipe && item.departamento.toLowerCase() !== equipe.toLowerCase()) return;
            resumo[parseDataNascimento(item.dataNascimento).getMonth()]++;
        });
        return resumo;
    }

    function getEstatisticas(equipe = null) {
        const hoje = new Date();
        hoje.setHours(0, 0, 0, 0);
        const fimDeSemana = new Date(hoje);
        fimDeSemana.setDate(fimDeSemana.getDate() + 7);

        let lista = aniversarios;
        if (equipe) {
            lista = lista.filter(item => item.departamento.toLowerCase() === equipe.toLowerCase());
        }

        let quantidadeHoje = 0;
        let quantidadeSemana = 0;

        lista.forEach(item => {
            const dias = calcularDiasRestantes(item.dataNascimento);
            if (dias === 0) quantidadeHoje++;
            if (dias <= 7) quantidadeSemana++;
        });

        const departamentos = Array.from(new Set(aniversarios.map(item => item.departamento).filter(Boolean)));

        return {
            total: lista.length,
            hoje: quantidadeHoje,
            estaSemana: quantidadeSemana,
            notas: notas.length,
            acoes: acoes.length,
            acoesConcluidas: acoes.filter(itemA => itemA.status === 'Concluída').length,
            grupos: new Set(aniversarios.map(item => item.grupo)).size,
            departamentos
        };
    }

    // ============================================
    // NOTAS
    // ============================================
    function getNotas() {
        return notas;
    }

    async function adicionarNota(dadosFormulario) {
        const resultado = await requisitar('notas.criar', 'POST', dadosFormulario);
        const nota = normalizarNota(resultado.nota);
        notas.unshift(nota);
        return nota;
    }

    async function atualizarNota(id, dadosFormulario) {
        const resultado = await requisitar('notas.editar', 'PUT', { ...dadosFormulario, id });
        const atualizada = normalizarNota(resultado.nota);
        notas = notas.map(item => item.id === String(id) ? atualizada : item);
        return atualizada;
    }

    function getNotasDoDia(dataISO) {
        return notas.filter(nota => nota.data === dataISO);
    }

    async function removerNota(id) {
        await requisitar('notas.excluir', 'DELETE', { id });
        notas = notas.filter(item => item.id !== String(id));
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
        definirPreferenciasCelebracao,
        // Alertas e Notificações (Casos de Uso 4, 6)
        configurarAlerta,
        notificarResponsaveis,
        // Mensagens ao Aniversariante (Caso de Uso 7)
        enviarMensagem,
        obterTemplateMensagem,
        obterLinkWhatsApp,
        obterLinkEmail,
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
        getProximosAniversarios,
        getAniversariosDoMes,
        getAniversariosPorMesResumo,
        getEstatisticas,
        // Notas
        getNotas,
        adicionarNota,
        atualizarNota,
        removerNota,
        getNotasDoDia,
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
