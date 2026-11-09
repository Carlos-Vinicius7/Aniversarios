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

    let caminhoFragmentoAtual = null;
    const elementoNomePapel = document.getElementById('actor-active-name');
    const elementoDescricaoPapel = document.getElementById('actor-active-desc');
    const elementoLimitesPapel = document.getElementById('actor-active-limits');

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
            if (barraLateral.classList.contains('collapsed')) {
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
            sobreposicao.classList.toggle('show');
        });
    }

    if (sobreposicao) {
        sobreposicao.addEventListener('click', () => {
            barraLateral.classList.remove('mobile-open');
            sobreposicao.classList.remove('show');
        });
    }

    if (linkSair) {
        linkSair.addEventListener('click', async eventoDisparado => {
            eventoDisparado.preventDefault();
            try {
                await DadosAplicacao.sair();
                window.location.replace('../Auth/login.html#entrar');
            } catch (erroCapturado) {
                alert(erroCapturado.message);
            }
        });
    }

    // ==============================
    // NAVEGAÇÃO SPA - CARREGAR FRAGMENTOS
    // ==============================
    async function loadFragment(caminhoFragmento, linkAtivo = null, alvoFoco = null) {
        if (!areaConteudo) return;
        caminhoFragmentoAtual = caminhoFragmento;

        areaConteudo.innerHTML = `
            <div class="content-loading">
                <div class="spinner-border" role="status">
                    <span class="visually-hidden">Carregando...</span>
                </div>
            </div>
        `;

        try {
            const controladorRequisicao = new AbortController();
            const idTemporizador = setTimeout(() => controladorRequisicao.abort(), 10000);
            const respostaHttp = await fetch(caminhoFragmento, { signal: controladorRequisicao.signal });
            clearTimeout(idTemporizador);
            if (!respostaHttp.ok) throw new Error(`Erro ao carregar: ${respostaHttp.status}`);

            const marcacaoHtml = await respostaHttp.text();
            areaConteudo.innerHTML = marcacaoHtml;
            document.dispatchEvent(new CustomEvent('app:fragment-loaded', {
                detail: { path: caminhoFragmento }
            }));

            areaConteudo.style.animation = 'none';
            areaConteudo.offsetHeight;
            areaConteudo.style.animation = '';

        } catch (erroCapturado) {
            console.error('Erro ao carregar fragmento:', erroCapturado);
            const motivo = erroCapturado.name === 'AbortError'
                ? 'O servidor demorou demais para responder.'
                : 'Não foi possível carregar a página solicitada.';
            areaConteudo.innerHTML = `
                <div class="fragment-card" style="text-align: center; padding: 60px 24px;">
                    <i class="bi bi-exclamation-triangle" style="font-size: 3rem; color: #dc3545; margin-bottom: 16px; display: block;"></i>
                    <h5>Erro ao carregar conteúdo</h5>
                    <p style="color: #6c757d;">${motivo}</p>
                    <button type="button" class="btn btn-outline-secondary btn-sm mt-2" onclick="location.reload()">Tentar novamente</button>
                </div>
            `;
        }

        if (linkAtivo) {
            setActiveLink(linkAtivo);
        }
        if (alvoFoco) {
            document.getElementById(alvoFoco)?.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }

        if (window.innerWidth < 992) {
            barraLateral.classList.remove('mobile-open');
            sobreposicao.classList.remove('show');
        }
    }

    function setActiveLink(linkAtivo) {
        barraLateral.querySelectorAll('.nav-link').forEach(linkNavegacao => {
            linkNavegacao.classList.remove('active');
        });
        linkAtivo.classList.add('active');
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
        try {
            const sessao = await DadosAplicacao.consultarSessao();
            if (sessao.usuario.senhaAlteracaoPendente) {
                window.location.replace('../Auth/login.html#alterar-senha');
                return;
            }
            await DadosAplicacao.carregarDados();
            atualizarBarraAtor(DadosAplicacao.getAtorAtivo() || 'RH');
        } catch (erroCapturado) {
            if (erroCapturado.statusCode === 401) {
                window.location.replace('../Auth/login.html#entrar');
                return;
            }
            console.error('Não foi possível iniciar a aplicação:', erroCapturado);
            areaConteudo.innerHTML = `
                <div class="fragment-card" role="alert" style="text-align: center; padding: 60px 24px;">
                    <i class="bi bi-exclamation-triangle" style="font-size: 3rem; color: #dc3545; margin-bottom: 16px; display: block;"></i>
                    <h5>Não foi possível conectar ao banco de dados</h5>
                    <p style="color: #6c757d;">${erroCapturado.message}</p>
                    <button type="button" class="btn btn-outline-secondary btn-sm mt-2" onclick="location.reload()">Tentar novamente</button>
                </div>
            `;
            return;
        }
        loadDefaultFragment();
    }

    iniciarAplicacao();
});
