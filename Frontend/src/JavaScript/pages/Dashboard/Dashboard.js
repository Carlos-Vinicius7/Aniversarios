document.addEventListener('DOMContentLoaded', () => {
    let periodoDiasAtual = 30;
    let equipeFiltroAtual = '';
    let versaoRenderizacao = 0;

    function definirLinkWhatsAppIndisponivel(link) {
        link.removeAttribute('href');
        link.setAttribute('aria-disabled', 'true');
        link.tabIndex = -1;
        link.classList.add('disabled');
    }

    function definirLinkWhatsAppDisponivel(link, endereco) {
        link.href = endereco;
        link.removeAttribute('aria-disabled');
        link.removeAttribute('tabindex');
        link.classList.remove('disabled');
    }

    function atualizarStatusAcao(mensagem, ehErro = false) {
        const status = document.getElementById('dash-action-status');
        if (!status) return;
        status.textContent = mensagem;
        status.classList.toggle('text-danger', ehErro);
        status.classList.toggle('text-success', !ehErro && Boolean(mensagem));
        status.setAttribute('role', ehErro ? 'alert' : 'status');
        status.setAttribute('aria-live', ehErro ? 'assertive' : 'polite');
    }

    function renderizarDashboard() {
        const quantidadeTotal = document.getElementById('stat-total');
        const corpoTabela = document.getElementById('dashboard-proximos-tbody');
        const listaAtividades = document.getElementById('dashboard-atividades');
        if (!quantidadeTotal || !corpoTabela || !listaAtividades) return;

        // Atualiza Cards
        const estatisticas = DadosAplicacao.getEstatisticas(equipeFiltroAtual || null);
        quantidadeTotal.textContent = estatisticas.total;
        document.getElementById('stat-semana').textContent = estatisticas.estaSemana;
        document.getElementById('stat-acoes').textContent = estatisticas.acoes || 0;
        document.getElementById('stat-equipes').textContent = estatisticas.departamentos ? estatisticas.departamentos.length : 0;

        // Preenche dropdown de equipes no Dashboard
        const selectEquipe = document.getElementById('dash-filtro-equipe');
        if (selectEquipe) {
            const valorAtual = selectEquipe.value;
            selectEquipe.replaceChildren();
            const optTodas = document.createElement('option');
            optTodas.value = '';
            optTodas.textContent = 'Todas as Equipes';
            selectEquipe.appendChild(optTodas);

            (estatisticas.departamentos || []).forEach(equipeAtual => {
                const opcao = document.createElement('option');
                opcao.value = equipeAtual;
                opcao.textContent = equipeAtual;
                if (equipeAtual === valorAtual) opcao.selected = true;
                selectEquipe.appendChild(opcao);
            });
        }

        // Caso de Uso 5: Acompanhar Próximos Aniversários por período e equipe
        const proximos = DadosAplicacao.getProximosAniversarios(10, equipeFiltroAtual || null, periodoDiasAtual);
        const tabela = corpoTabela.closest('table');
        const aniversariosVazio = document.getElementById('dashboard-proximos-vazio');
        const statusLinks = document.getElementById('dash-links-status');
        const versaoAtual = ++versaoRenderizacao;

        corpoTabela.replaceChildren();
        statusLinks.textContent = '';
        tabela.style.display = proximos.length ? '' : 'none';
        aniversariosVazio.style.display = proximos.length ? 'none' : 'block';

        proximos.forEach(aniversario => {
            const linha = document.createElement('tr');

            // Coluna 1: Nome & Cargo
            const colNome = document.createElement('td');
            const nomeDiv = document.createElement('div');
            nomeDiv.className = 'fw-bold';
            nomeDiv.textContent = aniversario.nome;
            const cargoDiv = document.createElement('small');
            cargoDiv.className = 'text-muted';
            cargoDiv.textContent = aniversario.cargo || aniversario.grupo;
            colNome.append(nomeDiv, cargoDiv);

            // Coluna 2: Data
            const colData = document.createElement('td');
            colData.className = 'fw-medium';
            colData.textContent = DadosAplicacao.formatarDataExtenso(aniversario.dataNascimento);

            // Coluna 3: Idade
            const colIdade = document.createElement('td');
            colIdade.textContent = `${aniversario.idade} anos`;

            // Coluna 4: Contagem Regressiva
            const colDias = document.createElement('td');
            const etiqueta = document.createElement('span');
            const diasRestantes = aniversario.diasRestantes;
            etiqueta.className = 'badge';
            if (diasRestantes === 0) {
                etiqueta.className += ' bg-danger';
                etiqueta.textContent = 'Hoje! 🎂';
            } else if (diasRestantes <= 7) {
                etiqueta.className += ' bg-warning text-dark';
                etiqueta.textContent = `${diasRestantes} dias`;
            } else {
                etiqueta.style.backgroundColor = 'var(--accent-purple)';
                etiqueta.textContent = `${diasRestantes} dias`;
            }
            colDias.appendChild(etiqueta);

            // Coluna 5: Equipe & Tipo
            const colEquipe = document.createElement('td');
            const badgeEq = document.createElement('span');
            badgeEq.className = 'badge bg-light text-dark border';
            badgeEq.textContent = aniversario.departamento || aniversario.grupo;
            colEquipe.appendChild(badgeEq);

            // Coluna 6: Comemoração Rápida (WhatsApp direto)
            const colAcao = document.createElement('td');
            colAcao.className = 'text-end';
            if (aniversario.telefone) {
                const botaoWhatsApp = document.createElement('a');
                botaoWhatsApp.className = 'btn btn-sm btn-outline-success py-0 px-2';
                botaoWhatsApp.setAttribute('aria-label', `Enviar parabéns para ${aniversario.nome} no WhatsApp`);
                botaoWhatsApp.target = '_blank';
                botaoWhatsApp.rel = 'noopener noreferrer';
                botaoWhatsApp.textContent = 'Parabéns';
                definirLinkWhatsAppIndisponivel(botaoWhatsApp);

                DadosAplicacao.obterLinkWhatsApp(aniversario.id).then(resultado => {
                    if (versaoAtual === versaoRenderizacao && botaoWhatsApp.isConnected) {
                        definirLinkWhatsAppDisponivel(botaoWhatsApp, resultado.link);
                    }
                }).catch(erroCapturado => {
                    if (versaoAtual !== versaoRenderizacao || !botaoWhatsApp.isConnected) return;
                    botaoWhatsApp.title = `Não foi possível preparar o link: ${erroCapturado.message}`;
                    statusLinks.textContent = `Não foi possível preparar um link do WhatsApp para ${aniversario.nome}. ${erroCapturado.message}`;
                });

                colAcao.appendChild(botaoWhatsApp);
            } else {
                const semTelefone = document.createElement('span');
                semTelefone.className = 'text-muted small';
                semTelefone.textContent = 'Sem telefone';
                colAcao.appendChild(semTelefone);
            }

            linha.append(colNome, colData, colIdade, colDias, colEquipe, colAcao);
            corpoTabela.appendChild(linha);
        });

        // Alertas e Notificações Recentes
        const listaAlertas = document.getElementById('dash-lista-alertas');
        const alertasVazio = document.getElementById('dash-alertas-vazio');
        if (listaAlertas && alertasVazio) {
            const historico = DadosAplicacao.getHistorico().slice(0, 6);
            listaAlertas.replaceChildren();
            alertasVazio.style.display = historico.length ? 'none' : 'block';

            historico.forEach((item, indice) => {
                const itemLista = document.createElement('li');
                itemLista.className = 'd-flex align-items-start py-2';
                if (indice < historico.length - 1) itemLista.classList.add('border-bottom');

                const icone = document.createElement('i');
                icone.className = 'bi bi-bell-fill text-warning me-2 mt-1';
                if (item.avisoTipoId === 3) icone.className = 'bi bi-chat-heart-fill text-success me-2 mt-1';
                if (item.avisoTipoId === 4) icone.className = 'bi bi-gift-fill text-danger me-2 mt-1';

                const conteudoDiv = document.createElement('div');
                conteudoDiv.className = 'flex-grow-1';

                const texto = document.createElement('div');
                texto.className = 'small fw-medium';
                texto.textContent = item.aviso;

                const meta = document.createElement('small');
                meta.className = 'text-muted d-block';
                meta.textContent = `${item.ator} · ${item.canal} · ${item.data || ''}`;

                conteudoDiv.append(texto, meta);
                itemLista.append(icone, conteudoDiv);
                listaAlertas.appendChild(itemLista);
            });
        }

        // Atividades do Sistema
        const atividades = DadosAplicacao.getAtividades().slice(0, 5);
        const atividadesVazio = document.getElementById('dashboard-atividades-vazio');
        listaAtividades.replaceChildren();
        atividadesVazio.style.display = atividades.length ? 'none' : 'block';

        atividades.forEach((atividade, indice) => {
            const item = document.createElement('li');
            const icone = document.createElement('i');
            const conteudo = document.createElement('div');
            const descricao = document.createElement('div');
            const quando = document.createElement('small');

            item.className = 'd-flex align-items-center py-2';
            if (indice < atividades.length - 1) item.classList.add('border-bottom', 'dashboard-activity-item');

            icone.className = 'bi bi-check2-circle text-primary me-3';
            descricao.className = 'dashboard-activity-text small';
            descricao.textContent = atividade.descricao.replace(/<\/?strong>/g, '');
            quando.className = 'text-muted';
            quando.textContent = DadosAplicacao.tempoAtras(atividade.data);

            conteudo.append(descricao, quando);
            item.append(icone, conteudo);
            listaAtividades.appendChild(item);
        });
    }

    document.addEventListener('app:fragment-loaded', eventoDisparado => {
        if (eventoDisparado.detail.path.endsWith('Dashboard.html')) {
            const ator = DadosAplicacao.getAtorAtivo();
            const rotina = document.getElementById('dash-btn-disparar-alertas');
            const exportar = document.getElementById('dash-btn-exportar-ics');
            if (rotina) rotina.hidden = !['Administrador', 'RH'].includes(ator);
            if (exportar) exportar.hidden = ator === 'Colaborador';
            renderizarDashboard();
        }
    });

    document.addEventListener('app:ator-mudou', () => {
        const corpoTabela = document.getElementById('dashboard-proximos-tbody');
        if (corpoTabela) renderizarDashboard();
    });

    document.addEventListener('change', eventoDisparado => {
        if (eventoDisparado.target.id === 'dash-filtro-periodo') {
            periodoDiasAtual = Number(eventoDisparado.target.value) || 30;
            renderizarDashboard();
        }
        if (eventoDisparado.target.id === 'dash-filtro-equipe') {
            equipeFiltroAtual = eventoDisparado.target.value;
            renderizarDashboard();
        }
    });

    document.addEventListener('click', async eventoDisparado => {
        if (eventoDisparado.target.closest('#dash-btn-disparar-alertas')) {
            const btn = eventoDisparado.target.closest('#dash-btn-disparar-alertas');
            btn.disabled = true;
            atualizarStatusAcao('Executando a rotina de notificações...');
            try {
                const resultado = await DadosAplicacao.dispararRotinaAlertas();
                atualizarStatusAcao(`Rotina concluída. Total de alertas disparados: ${resultado.totalAlertasDisparados}.`);
                renderizarDashboard();
            } catch (erroCapturado) {
                atualizarStatusAcao(erroCapturado.message, true);
            } finally {
                btn.disabled = false;
            }
            return;
        }

        if (eventoDisparado.target.closest('#dash-btn-exportar-ics')) {
            try {
                await DadosAplicacao.baixarICS();
                atualizarStatusAcao('Agenda exportada com sucesso.');
            } catch (erroCapturado) {
                atualizarStatusAcao(erroCapturado.message, true);
            }
        }
    });
});
