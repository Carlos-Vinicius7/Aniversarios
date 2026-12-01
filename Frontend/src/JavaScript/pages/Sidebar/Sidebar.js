/**
 * Sidebar.js
 * Controla toggle da sidebar, seletor de atores e navegação SPA por fragmentos.
 * Os fragmentos são carregados via fetch() e injetados no #content-area.
 */

document.addEventListener('DOMContentLoaded', () => {
    const barraLateral = document.getElementById('sidebar');
    const botaoAlternarBarraLateral = document.getElementById('sidebar-toggle');
    const botaoAlternarMenuMovel = document.getElementById('mobile-toggle');
    const sobreposicao = document.getElementById('sidebar-overlay');
    const areaConteudo = document.getElementById('content-area');
    const linksNavegacao = document.querySelectorAll('.sidebar-nav .nav-link[data-fragment]');
    const linkSair = document.getElementById('btn-sair');

    let controladorFragmentoAtual = null;
    const elementoNomePapel = document.getElementById('actor-active-name');
    const elementoDescricaoPapel = document.getElementById('actor-active-desc');
    const elementoLimitesPapel = document.getElementById('actor-active-limits');

    function mostrarFeedbackAplicacao(mensagem) {
        const feedback = document.getElementById('app-feedback');
        if (!feedback) return;
        feedback.textContent = mensagem;
        feedback.hidden = false;
        feedback.setAttribute('role', 'alert');
        feedback.setAttribute('aria-live', 'assertive');
    }

    function atualizarBarraAtor(ator) {
        const perfil = DadosAplicacao.getAtores().find(item => item.id === ator);
        if (elementoNomePapel) elementoNomePapel.textContent = perfil?.nome || ator;
        if (elementoDescricaoPapel) elementoDescricaoPapel.textContent = perfil?.descricao || '';
        if (elementoLimitesPapel) elementoLimitesPapel.textContent = perfil?.limites || '';
        linksNavegacao.forEach(linkNavegacao => {
            const papeisPermitidos = (linkNavegacao.dataset.roles || '').split(',');
            linkNavegacao.hidden = !papeisPermitidos.includes(ator);
        });
    }

    // ==============================
    // TOGGLE SIDEBAR (Desktop)
    // ==============================
    if (botaoAlternarBarraLateral) {
        botaoAlternarBarraLateral.addEventListener('click', () => {
            barraLateral.classList.toggle('collapsed');
            const recolhida = barraLateral.classList.contains('collapsed');
            botaoAlternarBarraLateral.setAttribute('aria-expanded', String(!recolhida));
            botaoAlternarBarraLateral.setAttribute('aria-label', recolhida ? 'Expandir menu' : 'Recolher menu');
            if (recolhida) {
                const openCollapses = barraLateral.querySelectorAll('.collapse.show');
                openCollapses.forEach(col => {
                    const bsCollapse = bootstrap.Collapse.getInstance(col);
                    if (bsCollapse) bsCollapse.hide();
                });
            }
        });
    }

    // ==============================
    // TOGGLE SIDEBAR (Mobile)
    // ==============================
    if (botaoAlternarMenuMovel) {
        botaoAlternarMenuMovel.addEventListener('click', () => {
            barraLateral.classList.toggle('mobile-open');
            const menuAberto = barraLateral.classList.contains('mobile-open');
            sobreposicao?.classList.toggle('show', menuAberto);
            botaoAlternarMenuMovel.setAttribute('aria-expanded', String(menuAberto));
            botaoAlternarMenuMovel.setAttribute('aria-label', menuAberto ? 'Fechar menu' : 'Abrir menu');
        });
    }

    if (sobreposicao) {
        sobreposicao.addEventListener('click', () => {
            barraLateral.classList.remove('mobile-open');
            sobreposicao.classList.remove('show');
            botaoAlternarMenuMovel?.setAttribute('aria-expanded', 'false');
            botaoAlternarMenuMovel?.setAttribute('aria-label', 'Abrir menu');
        });
    }

    if (linkSair) {
        linkSair.addEventListener('click', async eventoDisparado => {
            eventoDisparado.preventDefault();
            try {
                await DadosAplicacao.sair();
                window.location.replace('../Auth/login.html#entrar');
            } catch (erroCapturado) {
                mostrarFeedbackAplicacao(erroCapturado.message);
            }
        });
    }

    // ==============================
    // NAVEGAÇÃO SPA - CARREGAR FRAGMENTOS
    // ==============================
    async function loadFragment(caminhoFragmento, linkAtivo = null, alvoFoco = null) {
        if (!areaConteudo) return;
        const controladorAnterior = controladorFragmentoAtual;
        const controladorRequisicao = new AbortController();
        controladorFragmentoAtual = controladorRequisicao;
        controladorAnterior?.abort();

        areaConteudo.innerHTML = `
            <div class="content-loading">
                <div class="spinner-border" role="status">
                    <span class="visually-hidden">Carregando...</span>
                </div>
            </div>
        `;
        areaConteudo.setAttribute('aria-busy', 'true');

        let idTemporizador;
        try {
            idTemporizador = setTimeout(() => controladorRequisicao.abort(), 10000);
            const respostaHttp = await fetch(caminhoFragmento, { signal: controladorRequisicao.signal });
            if (!respostaHttp.ok) throw new Error(`Erro ao carregar: ${respostaHttp.status}`);

            let marcacaoHtml = await respostaHttp.text();
            if (caminhoFragmento.endsWith('/Aniversarios.html')) {
                const arquivosModais = [
                    'AniversariosModalPessoaPreferencias.html',
                    'AniversariosModalMensagem.html',
                    'AniversariosModalAcao.html',
                    'AniversariosModalAlerta.html'
                ];
                const respostasModais = await Promise.all(arquivosModais.map(arquivo =>
                    fetch(caminhoFragmento.replace(/Aniversarios\.html$/, `Aniversarios/${arquivo}`), {
                        signal: controladorRequisicao.signal
                    })
                ));
                const respostaComErro = respostasModais.find(resposta => !resposta.ok);
                if (respostaComErro) throw new Error(`Erro ao carregar: ${respostaComErro.status}`);
                const marcacoesModais = await Promise.all(respostasModais.map(resposta => resposta.text()));
                marcacaoHtml += marcacoesModais.join('\n');
            }
            if (controladorFragmentoAtual !== controladorRequisicao) return;
            areaConteudo.innerHTML = marcacaoHtml;
            document.dispatchEvent(new CustomEvent('app:fragment-loaded', {
                detail: { path: caminhoFragmento }
            }));

            areaConteudo.style.animation = 'none';
            areaConteudo.offsetHeight;
            areaConteudo.style.animation = '';

        } catch (erroCapturado) {
            if (controladorFragmentoAtual !== controladorRequisicao) return;
            console.error('Erro ao carregar fragmento:', erroCapturado);
            const motivo = erroCapturado.name === 'AbortError'
                ? 'O servidor demorou demais para responder.'
                : 'Não foi possível carregar a página solicitada.';
            renderizarErroCarregamento(
                'Erro ao carregar conteúdo',
                motivo,
                () => loadFragment(caminhoFragmento, linkAtivo, alvoFoco)
            );
        } finally {
            clearTimeout(idTemporizador);
            if (controladorFragmentoAtual === controladorRequisicao) {
                areaConteudo.setAttribute('aria-busy', 'false');
            }
        }

        if (linkAtivo) {
            setActiveLink(linkAtivo);
        }
        if (alvoFoco) {
            document.getElementById(alvoFoco)?.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
        const tituloPagina = areaConteudo.querySelector('h1, h2');
        if (tituloPagina) {
            tituloPagina.tabIndex = -1;
            tituloPagina.focus({ preventScroll: true });
        }

        if (window.innerWidth < 992) {
            barraLateral.classList.remove('mobile-open');
            sobreposicao.classList.remove('show');
            botaoAlternarMenuMovel?.setAttribute('aria-expanded', 'false');
            botaoAlternarMenuMovel?.setAttribute('aria-label', 'Abrir menu');
        }
    }

    function setActiveLink(linkAtivo) {
        barraLateral.querySelectorAll('.nav-link').forEach(linkNavegacao => {
            linkNavegacao.classList.remove('active');
            linkNavegacao.removeAttribute('aria-current');
        });
        linkAtivo.classList.add('active');
        linkAtivo.setAttribute('aria-current', 'page');
    }

    function renderizarErroCarregamento(titulo, mensagem, tentarNovamente) {
        const cartaoErro = document.createElement('div');
        cartaoErro.className = 'fragment-card';
        cartaoErro.setAttribute('role', 'alert');
        cartaoErro.style.textAlign = 'center';
        cartaoErro.style.padding = '60px 24px';

        const iconeErro = document.createElement('i');
        iconeErro.className = 'bi bi-exclamation-triangle';
        iconeErro.setAttribute('aria-hidden', 'true');
        iconeErro.style.cssText = 'font-size: 3rem; color: #dc3545; margin-bottom: 16px; display: block;';

        const tituloErro = document.createElement('h2');
        tituloErro.className = 'h5';
        tituloErro.textContent = titulo;
        tituloErro.tabIndex = -1;

        const descricaoErro = document.createElement('p');
        descricaoErro.className = 'text-muted';
        descricaoErro.textContent = mensagem;

        const botaoTentarNovamente = document.createElement('button');
        botaoTentarNovamente.type = 'button';
        botaoTentarNovamente.className = 'btn btn-outline-secondary btn-sm mt-2';
        botaoTentarNovamente.textContent = 'Tentar novamente';
        botaoTentarNovamente.addEventListener('click', tentarNovamente);

        cartaoErro.append(iconeErro, tituloErro, descricaoErro, botaoTentarNovamente);
        areaConteudo.replaceChildren(cartaoErro);
        tituloErro.focus({ preventScroll: true });
    }

    linksNavegacao.forEach(linkNavegacao => {
        linkNavegacao.addEventListener('click', (eventoEntrada) => {
            eventoEntrada.preventDefault();
            const fragment = linkNavegacao.getAttribute('data-fragment');
            if (fragment) {
                loadFragment(fragment, linkNavegacao, linkNavegacao.dataset.focus);
                const nomePagina = fragment.split('/').pop().replace('.html', '');
                history.pushState({ fragment: fragment, focus: linkNavegacao.dataset.focus || null }, '', `#${nomePagina}`);
            }
        });
    });

    window.addEventListener('popstate', (eventoEntrada) => {
        if (eventoEntrada.state && eventoEntrada.state.fragment) {
            const linkNavegacao = [...linksNavegacao].find(item =>
                item.dataset.fragment === eventoEntrada.state.fragment && (item.dataset.focus || null) === (eventoEntrada.state.focus || null)
            );
            loadFragment(eventoEntrada.state.fragment, linkNavegacao, eventoEntrada.state.focus);
            if (linkNavegacao) setActiveLink(linkNavegacao);
        }
    });

    function loadDefaultFragment() {
        const fragmentoUrl = window.location.hash.replace('#', '');
        let linkPadrao = null;
        let fragmentoPadrao = null;

        if (fragmentoUrl) {
            linksNavegacao.forEach(linkNavegacao => {
                const fragment = linkNavegacao.getAttribute('data-fragment');
                const nomePagina = fragment.split('/').pop().replace('.html', '');
                if (!linkNavegacao.hidden && nomePagina.toLowerCase() === fragmentoUrl.toLowerCase()) {
                    linkPadrao = linkNavegacao;
                    fragmentoPadrao = fragment;
                }
            });
        }

        if (!linkPadrao) {
            linkPadrao = [...linksNavegacao].find(linkNavegacao => !linkNavegacao.hidden) || null;
            fragmentoPadrao = linkPadrao ? linkPadrao.getAttribute('data-fragment') : null;
        }

        if (fragmentoPadrao && linkPadrao) {
            loadFragment(fragmentoPadrao, linkPadrao);
        }
    }

    async function iniciarAplicacao() {
        areaConteudo.setAttribute('aria-busy', 'true');
        try {
            const sessao = await DadosAplicacao.consultarSessao();
            if (sessao.usuario.senhaAlteracaoPendente) {
                window.location.replace('../Auth/login.html#alterar-senha');
                return;
            }
            await DadosAplicacao.carregarDados();
            atualizarBarraAtor(DadosAplicacao.getAtorAtivo() || 'RH');
        } catch (erroCapturado) {
            areaConteudo.setAttribute('aria-busy', 'false');
            if (erroCapturado.statusCode === 401) {
                window.location.replace('../Auth/login.html#entrar');
                return;
            }
            console.error('Não foi possível iniciar a aplicação:', erroCapturado);
            renderizarErroCarregamento(
                'Não foi possível conectar ao banco de dados',
                erroCapturado.message,
                iniciarAplicacao
            );
            return;
        }
        loadDefaultFragment();
    }

    iniciarAplicacao();
});
