document.addEventListener('DOMContentLoaded', () => {
    let filtroStatusAcao = '';
    let filtroTipoHistorico = '';

    function atualizarStatusAcao(mensagem, ehErro = false) {
        const status = document.getElementById('acoes-status');
        if (!status) return;
        status.textContent = mensagem;
        status.classList.toggle('text-danger', ehErro);
        status.classList.toggle('text-success', !ehErro && Boolean(mensagem));
        status.setAttribute('role', ehErro ? 'alert' : 'status');
        status.setAttribute('aria-live', ehErro ? 'assertive' : 'polite');
    }

    function renderizarAcoesEHistorico() {
        const corpoTabelaAcoes = document.getElementById('acoes-tbody');
        const estadoVazioAcoes = document.getElementById('acoes-vazio');
        const tabelaAcoes = document.getElementById('tabela-acoes-comemorativas');

        const corpoTabelaHistorico = document.getElementById('historico-tbody');
        const estadoVazioHistorico = document.getElementById('historico-vazio');
        const tabelaHistorico = document.getElementById('tabela-historico');

        if (!corpoTabelaAcoes || !corpoTabelaHistorico) return;

        const todasAcoes = DadosAplicacao.getAcoes();
        const historicoCompleto = DadosAplicacao.getHistorico();

        // 1. Atualizar Stat Cards
        const quantidadeTotal = todasAcoes.length;
        const planejadas = todasAcoes.filter(itemA => itemA.status === 'Planejada').length;
        const andamento = todasAcoes.filter(itemA => itemA.status === 'Em Andamento').length;
        const concluidas = todasAcoes.filter(itemA => itemA.status === 'Concluída').length;

        const elementoTotal = document.getElementById('stat-total-acoes');
        const elementoPlanejadas = document.getElementById('stat-acoes-planejadas');
        const elementoEmAndamento = document.getElementById('stat-acoes-andamento');
        const elementoConcluidas = document.getElementById('stat-acoes-concluidas');

        if (elementoTotal) elementoTotal.textContent = quantidadeTotal;
        if (elementoPlanejadas) elementoPlanejadas.textContent = planejadas;
        if (elementoEmAndamento) elementoEmAndamento.textContent = andamento;
        if (elementoConcluidas) elementoConcluidas.textContent = concluidas;

        // 2. Renderizar Tabela de Ações Comemorativas (Caso de Uso 8)
        let acoesFiltradas = todasAcoes;
        if (filtroStatusAcao) {
            acoesFiltradas = acoesFiltradas.filter(itemA => itemA.status === filtroStatusAcao);
        }

        corpoTabelaAcoes.replaceChildren();
        tabelaAcoes.style.display = acoesFiltradas.length ? '' : 'none';
        estadoVazioAcoes.style.display = acoesFiltradas.length ? 'none' : 'block';

        acoesFiltradas.forEach(acao => {
            const linhaTabela = document.createElement('tr');

            // Coluna: Aniversariante
            const celulaPessoa = document.createElement('td');
            celulaPessoa.className = 'fw-bold';
            celulaPessoa.textContent = acao.pessoaNome || `Pessoa #${acao.pessoaId}`;

            // Coluna: Tipo de Ação
            const celulaTipo = document.createElement('td');
            const etiquetaTipo = document.createElement('span');
            etiquetaTipo.className = 'badge bg-light text-dark border';
            etiquetaTipo.textContent = acao.tipoAcao;
            celulaTipo.appendChild(etiquetaTipo);

            // Coluna: Descrição
            const celulaDescricao = document.createElement('td');
            celulaDescricao.className = 'small';
            celulaDescricao.textContent = acao.descricao;

            // Coluna: Data Planejada
            const celulaData = document.createElement('td');
            celulaData.className = 'small fw-medium';
            celulaData.textContent = acao.dataPlanejadaBR || DadosAplicacao.formatarDataBR(acao.dataPlanejada);

            // Coluna: Responsável
            const celulaResponsavel = document.createElement('td');
            celulaResponsavel.className = 'small';
            celulaResponsavel.textContent = acao.responsavel;

            // Coluna: Orçamento
            const celulaOrcamento = document.createElement('td');
            celulaOrcamento.className = 'small';
            celulaOrcamento.textContent = acao.orcamento > 0
                ? new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' })
                    .format(Number(acao.orcamento))
                : '—';

            // Coluna: Status
            const celulaStatus = document.createElement('td');
            const etiquetaStatus = document.createElement('span');
            etiquetaStatus.className = 'badge';
            if (acao.status === 'Concluída') {
                etiquetaStatus.className += ' bg-success';
            } else if (acao.status === 'Em Andamento') {
                etiquetaStatus.className += ' bg-warning text-dark';
            } else {
                etiquetaStatus.className += ' bg-primary';
            }
            etiquetaStatus.textContent = acao.status;
            celulaStatus.appendChild(etiquetaStatus);

            // Coluna: Ações / Atualizar Status
            const celulaAcoes = document.createElement('td');
            celulaAcoes.className = 'text-end text-nowrap';

            if (acao.status !== 'Concluída') {
                const botaoConcluir = document.createElement('button');
                botaoConcluir.className = 'btn btn-sm btn-outline-success me-1 btn-mudar-status';
                botaoConcluir.dataset.id = acao.id;
                botaoConcluir.dataset.status = 'Concluída';
                botaoConcluir.title = 'Marcar como Concluída';
                botaoConcluir.setAttribute('aria-label', `Marcar ação de ${acao.pessoaNome || 'aniversariante'} como concluída`);
                botaoConcluir.innerHTML = '<i class="bi bi-check2"></i> Concluir';
                celulaAcoes.appendChild(botaoConcluir);
            }

            if (acao.status === 'Planejada') {
                const botaoEmAndamento = document.createElement('button');
                botaoEmAndamento.className = 'btn btn-sm btn-outline-warning text-dark me-1 btn-mudar-status';
                botaoEmAndamento.dataset.id = acao.id;
                botaoEmAndamento.dataset.status = 'Em Andamento';
                botaoEmAndamento.title = 'Iniciar Preparação';
                botaoEmAndamento.setAttribute('aria-label', `Iniciar preparação da ação de ${acao.pessoaNome || 'aniversariante'}`);
                botaoEmAndamento.innerHTML = '<i class="bi bi-play"></i> Iniciar';
                celulaAcoes.appendChild(botaoEmAndamento);
            }

            linhaTabela.append(celulaPessoa, celulaTipo, celulaDescricao, celulaData, celulaResponsavel, celulaOrcamento, celulaStatus, celulaAcoes);
            corpoTabelaAcoes.appendChild(linhaTabela);
        });

        // 3. Renderizar Tabela de Histórico (Caso de Uso 10)
        let historicoFiltrado = historicoCompleto;
        if (filtroTipoHistorico) {
            historicoFiltrado = historicoFiltrado.filter(h => String(h.avisoTipoId) === String(filtroTipoHistorico));
        }

        corpoTabelaHistorico.replaceChildren();
        tabelaHistorico.style.display = historicoFiltrado.length ? '' : 'none';
        estadoVazioHistorico.style.display = historicoFiltrado.length ? 'none' : 'block';

        historicoFiltrado.forEach(hist => {
            const linhaTabela = document.createElement('tr');

            // Data
            const celulaData = document.createElement('td');
            celulaData.className = 'small text-muted text-nowrap';
            celulaData.textContent = hist.data || hist.atualizadoEm || '';

            // Tipo
            const celulaTipo = document.createElement('td');
            const etiquetaTipo = document.createElement('span');
            etiquetaTipo.className = 'badge';
            if (hist.avisoTipoId === 1) {
                etiquetaTipo.className += ' bg-info text-dark';
                etiquetaTipo.textContent = '🔔 Alerta';
            } else if (hist.avisoTipoId === 2) {
                etiquetaTipo.className += ' bg-warning text-dark';
                etiquetaTipo.textContent = '📢 Notificação';
            } else if (hist.avisoTipoId === 3) {
                etiquetaTipo.className += ' bg-success';
                etiquetaTipo.textContent = '💬 Mensagem';
            } else {
                etiquetaTipo.className += ' bg-primary';
                etiquetaTipo.textContent = '🎁 Ação';
            }
            celulaTipo.appendChild(etiquetaTipo);

            // Pessoa
            const celulaPessoa = document.createElement('td');
            celulaPessoa.className = 'fw-medium';
            celulaPessoa.textContent = hist.pessoaNome || `Pessoa #${hist.pessoaId}`;

            // Descrição
            const celulaDescricao = document.createElement('td');
            celulaDescricao.className = 'small';
            celulaDescricao.textContent = hist.aviso;

            // Observações
            const celulaObservacoes = document.createElement('td');
            celulaObservacoes.className = 'small text-muted';
            celulaObservacoes.textContent = hist.observacao || hist.canal || '—';

            // Ator
            const celulaResponsavel = document.createElement('td');
            const etiquetaResponsavel = document.createElement('span');
            etiquetaResponsavel.className = 'badge bg-light text-dark border';
            etiquetaResponsavel.textContent = hist.ator || 'Sistema';
            celulaResponsavel.appendChild(etiquetaResponsavel);

            linhaTabela.append(celulaData, celulaTipo, celulaPessoa, celulaDescricao, celulaObservacoes, celulaResponsavel);
            corpoTabelaHistorico.appendChild(linhaTabela);
        });

        // Preenche o select de pessoas no modal de criar ação
        const seletorPessoas = document.getElementById('acao-nova-pessoa-id');
        if (seletorPessoas) {
            const valorSelecionado = seletorPessoas.value;
            seletorPessoas.replaceChildren();
            const opcaoVazia = document.createElement('option');
            opcaoVazia.value = '';
            opcaoVazia.textContent = 'Escolha a pessoa...';
            seletorPessoas.appendChild(opcaoVazia);

            DadosAplicacao.getAniversarios().forEach(pessoa => {
                const opcao = document.createElement('option');
                opcao.value = pessoa.id;
                opcao.textContent = `${pessoa.nome} (${pessoa.departamento || pessoa.grupo})`;
                if (String(pessoa.id) === valorSelecionado) opcao.selected = true;
                seletorPessoas.appendChild(opcao);
            });
        }
    }

    document.addEventListener('app:fragment-loaded', eventoDisparado => {
        if (eventoDisparado.detail.path.endsWith('Acoes.html')) {
            renderizarAcoesEHistorico();
            const campoData = document.getElementById('acao-nova-data');
            if (campoData) {
                const hoje = new Date();
                campoData.value = `${hoje.getFullYear()}-${String(hoje.getMonth() + 1).padStart(2, '0')}-${String(hoje.getDate()).padStart(2, '0')}`;
            }
            const responsavelAtual = document.getElementById('acao-novo-responsavel');
            if (responsavelAtual && !responsavelAtual.value.trim()) {
                responsavelAtual.value = DadosAplicacao.getUsuario()?.nome || '';
            }
        }
    });

    document.addEventListener('change', eventoDisparado => {
        if (eventoDisparado.target.id === 'filtro-status-acoes') {
            filtroStatusAcao = eventoDisparado.target.value;
            renderizarAcoesEHistorico();
        }
        if (eventoDisparado.target.id === 'filtro-hist-tipo') {
            filtroTipoHistorico = eventoDisparado.target.value;
            renderizarAcoesEHistorico();
        }
    });

    document.addEventListener('click', async eventoDisparado => {
        // Atualizar status de ação
        const botaoStatus = eventoDisparado.target.closest('.btn-mudar-status');
        if (botaoStatus) {
            const acaoId = botaoStatus.dataset.id;
            const novoStatus = botaoStatus.dataset.status;
            botaoStatus.disabled = true;
            atualizarStatusAcao(`Atualizando status para "${novoStatus}"...`);
            try {
                await DadosAplicacao.atualizarStatusAcao(acaoId, novoStatus);
                renderizarAcoesEHistorico();
                atualizarStatusAcao('Status da ação atualizado.');
            } catch (erroCapturado) {
                atualizarStatusAcao(erroCapturado.message, true);
            } finally {
                botaoStatus.disabled = false;
            }
            return;
        }

        // Recarregar histórico
        const botaoRecarregar = eventoDisparado.target.closest('#btn-recarregar-historico');
        if (botaoRecarregar) {
            botaoRecarregar.disabled = true;
            atualizarStatusAcao('Atualizando histórico...');
            try {
                await DadosAplicacao.carregarHistorico();
                renderizarAcoesEHistorico();
                atualizarStatusAcao('Histórico atualizado.');
            } catch (erroCapturado) {
                atualizarStatusAcao(erroCapturado.message, true);
            } finally {
                botaoRecarregar.disabled = false;
            }
        }
    });

    document.addEventListener('submit', async eventoDisparado => {
        if (eventoDisparado.target.id === 'form-criar-acao-direta') {
            eventoDisparado.preventDefault();
            const identificadorPessoa = Number(document.getElementById('acao-nova-pessoa-id').value);
            const tipoAcao = document.getElementById('acao-novo-tipo').value;
            const descricao = document.getElementById('acao-nova-descricao').value.trim();
            const responsavelAtual = document.getElementById('acao-novo-responsavel').value.trim();
            const dataPlanejada = document.getElementById('acao-nova-data').value;
            const orcamento = parseFloat(document.getElementById('acao-novo-orcamento').value) || 0.0;

            if (!identificadorPessoa || !descricao) return;

            const btn = document.getElementById('btn-confirmar-criar-acao');
            btn.disabled = true;
            atualizarStatusAcao('Salvando ação comemorativa...');
            try {
                await DadosAplicacao.planejarAcao({
                    pessoaId: identificadorPessoa,
                    tipoAcao,
                    descricao,
                    responsavel: responsavelAtual,
                    dataPlanejada,
                    orcamento
                });
                const elementoModal = document.getElementById('modal-nova-acao-comemorativa');
                if (elementoModal) bootstrap.Modal.getOrCreateInstance(elementoModal).hide();
                renderizarAcoesEHistorico();
                atualizarStatusAcao('Ação comemorativa planejada com sucesso.');
            } catch (erroCapturado) {
                atualizarStatusAcao(erroCapturado.message, true);
            } finally {
                btn.disabled = false;
            }
        }
    });
});
