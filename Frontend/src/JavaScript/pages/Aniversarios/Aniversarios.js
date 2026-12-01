document.addEventListener('DOMContentLoaded', () => {
    let temporizadorAtualizacaoLinks;
    let versaoAtualizacaoLinks = 0;
    let filtroAtual = {
        termo: '',
        equipe: '',
        tipoId: '',
        mes: ''
    };

    function publicarFeedback(mensagem, ehErro = false) {
        const feedback = document.getElementById('aniversarios-feedback');
        if (!feedback) return;
        feedback.textContent = mensagem;
        feedback.classList.toggle('text-danger', ehErro);
        feedback.classList.toggle('text-success', !ehErro && Boolean(mensagem));
        feedback.setAttribute('role', ehErro ? 'alert' : 'status');
        feedback.setAttribute('aria-live', ehErro ? 'assertive' : 'polite');
    }

    function definirLinkDisponivel(link, endereco) {
        link.href = endereco;
        link.removeAttribute('aria-disabled');
        link.removeAttribute('tabindex');
        link.classList.remove('disabled');
    }

    function definirLinkIndisponivel(link) {
        link.removeAttribute('href');
        link.setAttribute('aria-disabled', 'true');
        link.tabIndex = -1;
        link.classList.add('disabled');
    }

    function atualizarLinksMensagem(identificadorPessoa, mensagem) {
        const botaoWhatsApp = document.getElementById('btn-abrir-whatsapp');
        const botaoEmail = document.getElementById('btn-abrir-email');
        const statusLinks = document.getElementById('msg-links-status');
        const versaoAtual = ++versaoAtualizacaoLinks;

        clearTimeout(temporizadorAtualizacaoLinks);
        definirLinkIndisponivel(botaoWhatsApp);
        definirLinkIndisponivel(botaoEmail);
        statusLinks.textContent = 'Preparando links...';

        temporizadorAtualizacaoLinks = setTimeout(async () => {
            const resultados = await Promise.allSettled([
                DadosAplicacao.obterLinkWhatsApp(identificadorPessoa, mensagem),
                DadosAplicacao.obterLinkEmail(identificadorPessoa, 'Feliz Aniversário! 🎉', mensagem)
            ]);
            if (versaoAtual !== versaoAtualizacaoLinks) return;

            const falhas = [];
            [
                { elemento: botaoWhatsApp, resultado: resultados[0], canal: 'WhatsApp' },
                { elemento: botaoEmail, resultado: resultados[1], canal: 'E-mail' }
            ].forEach(({ elemento, resultado, canal }) => {
                if (resultado.status === 'fulfilled') {
                    definirLinkDisponivel(elemento, resultado.value.link);
                    return;
                }

                const motivo = resultado.reason instanceof Error
                    ? resultado.reason.message
                    : 'Tente novamente.';
                falhas.push(`${canal}: ${motivo}`);
            });

            statusLinks.textContent = falhas.length
                ? `Não foi possível preparar ${falhas.join('; ')}`
                : 'Links prontos para abrir.';
        }, 300);
    }

    function renderizarAniversarios() {
        AniversariosView.renderizar(filtroAtual);
    }

    document.addEventListener('app:fragment-loaded', eventoDisparado => {
        if (eventoDisparado.detail.path.endsWith('Aniversarios.html')) {
            const ator = DadosAplicacao.getAtorAtivo();
            const botaoCadastro = document.getElementById('btn-toggle-form-aniversario');
            const botaoExportar = document.getElementById('btn-exportar-ics');
            if (botaoCadastro) botaoCadastro.hidden = !['Administrador', 'RH'].includes(ator);
            if (botaoExportar) botaoExportar.hidden = ator === 'Colaborador';
            renderizarAniversarios();
            limparFormularioAniversario();
        }
    });

    document.addEventListener('app:ator-mudou', () => {
        const tabela = document.getElementById('tabela-aniversarios');
        if (tabela) renderizarAniversarios();
    });

    function iniciaisDe(nome) {
        const partes = nome.trim().split(/\s+/).filter(Boolean);
        if (!partes.length) return '?';
        const primeira = partes[0][0];
        const ultima = partes.length > 1 ? partes[partes.length - 1][0] : '';
        return (primeira + ultima).toUpperCase();
    }

    function atualizarAvatarPreview() {
        const avatarPessoa = document.getElementById('aniv-modal-avatar');
        const nome = document.getElementById('aniv-nome')?.value || '';
        if (avatarPessoa) avatarPessoa.textContent = iniciaisDe(nome);
    }

    function marcarGrupoSelecionado(grupo, tipoId = null) {
        const opcoesRadio = document.querySelectorAll('.aniv-grupo-input');
        let itemSelecionado = false;
        opcoesRadio.forEach(opcaoRadio => {
            if (tipoId && opcaoRadio.dataset.tipoId === String(tipoId)) {
                opcaoRadio.checked = true;
                itemSelecionado = true;
            } else if (opcaoRadio.value === grupo) {
                opcaoRadio.checked = true;
                itemSelecionado = true;
            } else {
                opcaoRadio.checked = false;
            }
        });
        if (!itemSelecionado && opcoesRadio[0]) opcoesRadio[0].checked = true;
        atualizarBadgeTipoModal();
    }

    function informacaoGrupoSelecionado() {
        const opcaoMarcada = document.querySelector('.aniv-grupo-input:checked');
        if (opcaoMarcada) {
            return {
                grupo: opcaoMarcada.value,
                tipoId: Number(opcaoMarcada.dataset.tipoId) || 1
            };
        }
        return { grupo: 'Colaborador', tipoId: 1 };
    }

    function atualizarBadgeTipoModal() {
        const etiqueta = document.getElementById('aniv-tipo-badge');
        const informacao = informacaoGrupoSelecionado();
        if (etiqueta) etiqueta.textContent = informacao.grupo;
    }

    function abrirModal(identificadorModal) {
        const elementoModal = document.getElementById(identificadorModal);
        if (elementoModal) bootstrap.Modal.getOrCreateInstance(elementoModal).show();
    }

    function fecharModal(identificadorModal) {
        const elementoModal = document.getElementById(identificadorModal);
        if (elementoModal) bootstrap.Modal.getOrCreateInstance(elementoModal).hide();
    }

    function limparFormularioAniversario() {
        const formularioAtual = document.getElementById('form-novo-aniversario');
        if (!formularioAtual) return;
        formularioAtual.reset();
        document.getElementById('aniv-id').value = '';
        document.getElementById('aniv-form-title').textContent = 'Cadastrar Pessoa';
        document.getElementById('btn-salvar-aniversario').innerHTML =
            '<i class="bi bi-check-lg me-1"></i> Salvar Cadastro';
        marcarGrupoSelecionado('Colaborador', 1);
        atualizarAvatarPreview();
    }

    AniversariosInteractions.inicializar({
        filtroAtual,
        publicarFeedback,
        renderizarAniversarios,
        abrirModal,
        fecharModal,
        atualizarAvatarPreview,
        marcarGrupoSelecionado,
        atualizarBadgeTipoModal,
        limparFormularioAniversario,
        atualizarLinksMensagem
    });

    AniversariosForms.inicializar({
        fecharModal,
        renderizarAniversarios,
        publicarFeedback,
        informacaoGrupoSelecionado
    });
});
