document.addEventListener('DOMContentLoaded', () => {
    let temporizadorAtualizacaoLinks;
    let versaoAtualizacaoLinks = 0;
    let versaoTemplateMensagem = 0;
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

    function criarIconeBootstrap(nomeIcone) {
        const icone = document.createElement('i');
        icone.className = `bi ${nomeIcone}`;
        icone.setAttribute('aria-hidden', 'true');
        return icone;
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

    function preencherFiltroEquipes() {
        const selectEquipe = document.getElementById('filtro-equipe');
        if (!selectEquipe) return;

        const valorAtual = selectEquipe.value;
        const pessoas = DadosAplicacao.getAniversarios();
        const equipes = Array.from(new Set(pessoas.map(pessoa => pessoa.departamento).filter(Boolean))).sort();

        selectEquipe.replaceChildren();
        const optTodas = document.createElement('option');
        optTodas.value = '';
        optTodas.textContent = 'Todas as Equipes';
        selectEquipe.appendChild(optTodas);

        equipes.forEach(equipeAtual => {
            const opcao = document.createElement('option');
            opcao.value = equipeAtual;
            opcao.textContent = equipeAtual;
            if (equipeAtual === valorAtual) opcao.selected = true;
            selectEquipe.appendChild(opcao);
        });
    }

    function renderizarAniversarios() {
        const corpoTabela = document.getElementById('aniversarios-tbody');
        const estadoVazio = document.getElementById('aniversarios-vazio');
        const tabela = document.getElementById('tabela-aniversarios');
        const contagemEl = document.getElementById('contagem-filtrados');
        if (!corpoTabela || !estadoVazio || !tabela) return;
        const ator = DadosAplicacao.getAtorAtivo();

        preencherFiltroEquipes();

        // Caso de Uso 9: Buscar / Filtrar Pessoas e Datas
        const listaFiltrada = DadosAplicacao.filtrarPessoasLocal({
            termo: filtroAtual.termo,
            equipe: filtroAtual.equipe,
            tipoId: filtroAtual.tipoId,
            mes: filtroAtual.mes
        });

        corpoTabela.replaceChildren();
        tabela.style.display = listaFiltrada.length ? '' : 'none';
        estadoVazio.style.display = listaFiltrada.length ? 'none' : 'block';
        if (contagemEl) {
            contagemEl.textContent = `${listaFiltrada.length} ${listaFiltrada.length === 1 ? 'pessoa' : 'pessoas'}`;
        }

        listaFiltrada.forEach(item => {
            const linha = document.createElement('tr');

            // Coluna 1: Nome & Cargo / Contato
            const colNome = document.createElement('td');
            const nomeForte = document.createElement('div');
            nomeForte.className = 'fw-bold text-dark';
            nomeForte.textContent = item.nome;

            const cargoTexto = document.createElement('div');
            cargoTexto.className = 'small text-muted';
            const partesCargo = [];
            if (item.cargo) partesCargo.push(item.cargo);
            if (item.email) partesCargo.push(item.email);
            if (item.telefone) partesCargo.push(item.telefone);
            cargoTexto.textContent = partesCargo.join(' · ') || 'Sem cargo informado';

            colNome.append(nomeForte, cargoTexto);

            // Coluna 2: Nascimento e Idade
            const colData = document.createElement('td');
            const dataExtenso = document.createElement('div');
            dataExtenso.className = 'fw-semibold';
            dataExtenso.textContent = DadosAplicacao.formatarDataExtenso(item.dataNascimento);

            const diasRestantes = DadosAplicacao.calcularDiasRestantes(item.dataNascimento);
            const idade = DadosAplicacao.calcularIdade(item.dataNascimento);

            const badgeDias = document.createElement('span');
            badgeDias.className = 'badge me-1';
            if (diasRestantes === 0) {
                badgeDias.className += ' bg-danger';
                badgeDias.textContent = 'Hoje! 🎂';
            } else if (diasRestantes <= 7) {
                badgeDias.className += ' bg-warning text-dark';
                badgeDias.textContent = `Em ${diasRestantes} dias`;
            } else {
                badgeDias.className += ' bg-light text-dark border';
                badgeDias.textContent = `Em ${diasRestantes} dias`;
            }

            const idadeTexto = document.createElement('small');
            idadeTexto.className = 'text-muted';
            idadeTexto.textContent = `(${idade} anos)`;

            colData.append(dataExtenso, badgeDias, idadeTexto);

            // Coluna 3: Equipe & Tipo
            const colEquipe = document.createElement('td');
            const equipeDiv = document.createElement('div');
            equipeDiv.className = 'fw-medium';
            equipeDiv.textContent = item.departamento || 'Geral';

            const etiquetaTipo = document.createElement('span');
            etiquetaTipo.className = 'badge mt-1';
            if (item.pessoaTipoId === 2) {
                etiquetaTipo.style.backgroundColor = 'var(--accent-magenta)';
                etiquetaTipo.textContent = '⭐ Cliente';
            } else if (item.pessoaTipoId === 3) {
                etiquetaTipo.style.backgroundColor = 'var(--accent-peach)';
                etiquetaTipo.style.color = '#333';
                etiquetaTipo.textContent = '🌐 Contato Externo';
            } else {
                etiquetaTipo.style.backgroundColor = 'var(--accent-purple)';
                etiquetaTipo.textContent = `💼 ${item.grupo || 'Colaborador'}`;
            }

            colEquipe.append(equipeDiv, etiquetaTipo);

            // Coluna 4: Preferências & Consentimento (Caso de Uso 3)
            const colPref = document.createElement('td');
            const badgeConsentimento = document.createElement('span');
            if (item.consentimento) {
                badgeConsentimento.className = 'badge bg-success-subtle text-success border border-success-subtle me-1';
                const iconeConsentimento = criarIconeBootstrap('bi-check-circle');
                iconeConsentimento.classList.add('me-1');
                badgeConsentimento.append(iconeConsentimento, document.createTextNode(item.canalPreferido));
            } else {
                badgeConsentimento.className = 'badge bg-secondary-subtle text-secondary border';
                const iconeSemCelebracao = criarIconeBootstrap('bi-x-circle');
                iconeSemCelebracao.classList.add('me-1');
                badgeConsentimento.append(iconeSemCelebracao, document.createTextNode('Sem celebração'));
            }

            const antecedenciaTexto = document.createElement('div');
            antecedenciaTexto.className = 'small text-muted mt-1';
            antecedenciaTexto.textContent = item.diasAntecedencia === 0
                ? 'Lembrete no dia'
                : `Aviso ${item.diasAntecedencia}d antes`;

            colPref.append(badgeConsentimento, antecedenciaTexto);

            // Coluna 5: Ações completas
            const colAcoes = document.createElement('td');
            colAcoes.className = 'text-end text-nowrap';

            if (ator === 'Colaborador') {
                const btnPreferencias = document.createElement('button');
                btnPreferencias.className = 'btn btn-sm btn-outline-primary btn-pref-aniv';
                btnPreferencias.dataset.id = item.id;
                btnPreferencias.title = 'Alterar minhas preferências de celebração';
                btnPreferencias.setAttribute('aria-label', `${btnPreferencias.title} de ${item.nome}`);
                btnPreferencias.appendChild(criarIconeBootstrap('bi-heart'));
                colAcoes.appendChild(btnPreferencias);
            } else if (['Administrador', 'RH', 'Gestor'].includes(ator)) {
                const criarBotao = (classe, titulo, icone, variante = 'outline-secondary') => {
                    const botaoAtual = document.createElement('button');
                    botaoAtual.className = `btn btn-sm btn-${variante} me-1 ${classe}`;
                    botaoAtual.dataset.id = item.id;
                    botaoAtual.title = titulo;
                    botaoAtual.setAttribute('aria-label', `${titulo} para ${item.nome}`);
                    botaoAtual.appendChild(criarIconeBootstrap(icone));
                    return botaoAtual;
                };
                colAcoes.append(
                    criarBotao('btn-msg-aniv', 'Enviar mensagem de aniversário', 'bi-chat-heart', 'outline-success'),
                    criarBotao('btn-acao-aniv', 'Planejar ação comemorativa', 'bi-gift', 'outline-warning text-dark'),
                    criarBotao('btn-alerta-aniv', 'Configurar alerta e responsáveis', 'bi-bell', 'outline-info text-dark')
                );
                if (['Administrador', 'RH'].includes(ator)) {
                    colAcoes.append(
                        criarBotao('btn-editar-aniv', 'Editar cadastro e data', 'bi-pencil'),
                        criarBotao('btn-remover-aniv', 'Remover pessoa', 'bi-trash', 'outline-danger')
                    );
                }
            }

            linha.append(colNome, colData, colEquipe, colPref, colAcoes);
            corpoTabela.appendChild(linha);
        });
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

    // ============================================
    // DELEGAÇÃO DE EVENTOS CLIQUE
    // ============================================
    document.addEventListener('click', async eventoDisparado => {
        const btnPreferencias = eventoDisparado.target.closest('.btn-pref-aniv');
        if (btnPreferencias) {
            const pessoaAtual = DadosAplicacao.getAniversarios().find(item => item.id === btnPreferencias.dataset.id);
            if (!pessoaAtual) return;
            document.getElementById('pref-pessoa-id').value = pessoaAtual.id;
            document.getElementById('pref-consentimento').checked = pessoaAtual.consentimento !== false;
            document.getElementById('pref-canal').value = pessoaAtual.canalPreferido || 'WhatsApp';
            document.getElementById('pref-dias').value = String(pessoaAtual.diasAntecedencia ?? 3);
            document.getElementById('pref-observacoes').value = pessoaAtual.observacoesCelebracao || '';
            document.getElementById('pref-erro').hidden = true;
            abrirModal('modal-preferencias-proprias');
            return;
        }

        // 1. Exportar ICS
        if (eventoDisparado.target.closest('#btn-exportar-ics')) {
            try {
                await DadosAplicacao.baixarICS();
                publicarFeedback('Agenda exportada com sucesso.');
            } catch (erroCapturado) {
                publicarFeedback(erroCapturado.message, true);
            }
            return;
        }

        // 2. Limpar Filtros
        if (eventoDisparado.target.closest('#btn-limpar-filtros')) {
            filtroAtual = { termo: '', equipe: '', tipoId: '', mes: '' };
            const campoBusca = document.getElementById('filtro-termo');
            const selectEquipe = document.getElementById('filtro-equipe');
            const seletorTipo = document.getElementById('filtro-tipo');
            const seletorMes = document.getElementById('filtro-mes');
            if (campoBusca) campoBusca.value = '';
            if (selectEquipe) selectEquipe.value = '';
            if (seletorTipo) seletorTipo.value = '';
            if (seletorMes) seletorMes.value = '';
            renderizarAniversarios();
            publicarFeedback('Filtros limpos.');
            return;
        }

        // 3. Abrir Modal de Enviar Mensagem (Caso de Uso 7)
        const botaoMensagem = eventoDisparado.target.closest('.btn-msg-aniv');
        if (botaoMensagem) {
            const pessoaAtual = DadosAplicacao.getAniversarios().find(pessoa => pessoa.id === botaoMensagem.dataset.id);
            if (!pessoaAtual) return;
            const versaoAtual = ++versaoTemplateMensagem;

            document.getElementById('msg-pessoa-id').value = pessoaAtual.id;
            document.getElementById('msg-destinatario-nome').textContent = pessoaAtual.nome;
            document.getElementById('msg-destinatario-info').textContent =
                `${pessoaAtual.cargo || pessoaAtual.grupo} · ${pessoaAtual.departamento || ''} · ${pessoaAtual.telefone || pessoaAtual.email || 'Sem contato cadastrado'}`;

            // Busca template dinâmico
            let templateTexto = '';
            const statusTemplate = document.getElementById('msg-template-status');
            statusTemplate.textContent = '';
            try {
                const resultado = await DadosAplicacao.obterTemplateMensagem(pessoaAtual.id);
                templateTexto = resultado.mensagem;
            } catch (erroCapturado) {
                templateTexto = `Parabéns ${pessoaAtual.nome.split(' ')[0]}! Desejamos muitas felicidades e realizações em seu novo ciclo!`;
                statusTemplate.textContent = `Não foi possível carregar o modelo personalizado. Um modelo padrão foi preenchido. ${erroCapturado.message}`;
            }
            if (versaoAtual !== versaoTemplateMensagem
                || document.getElementById('msg-pessoa-id').value !== pessoaAtual.id) return;
            document.getElementById('msg-texto').value = templateTexto;

            atualizarLinksMensagem(pessoaAtual.id, templateTexto);

            abrirModal('modal-enviar-mensagem');
            return;
        }

        // Registrar envio manual de mensagem
        if (eventoDisparado.target.closest('#btn-registrar-envio-msg')) {
            const identificadorPessoa = document.getElementById('msg-pessoa-id').value;
            const mensagem = document.getElementById('msg-texto').value.trim();
            if (!identificadorPessoa || !mensagem) return;

            try {
                await DadosAplicacao.enviarMensagem({
                    pessoaId: identificadorPessoa,
                    mensagem,
                    canal: 'WhatsApp',
                    automatica: false
                });
                fecharModal('modal-enviar-mensagem');
                publicarFeedback('Mensagem registrada no histórico de ações comemorativas.');
            } catch (erroCapturado) {
                publicarFeedback(erroCapturado.message, true);
            }
            return;
        }

        // 4. Abrir Modal de Planejar Ação (Caso de Uso 8)
        const botaoAcao = eventoDisparado.target.closest('.btn-acao-aniv');
        if (botaoAcao) {
            const pessoaAtual = DadosAplicacao.getAniversarios().find(pessoa => pessoa.id === botaoAcao.dataset.id);
            if (!pessoaAtual) return;

            document.getElementById('acao-pessoa-id').value = pessoaAtual.id;
            document.getElementById('acao-aniversariante-nome').textContent = `${pessoaAtual.nome} (${pessoaAtual.departamento || pessoaAtual.grupo})`;
            document.getElementById('acao-descricao').value = '';
            document.getElementById('acao-responsavel').value = DadosAplicacao.getAtorAtivo() || 'RH';

            // Sugere a data do próximo aniversário
            const hoje = new Date();
            hoje.setHours(0, 0, 0, 0);
            const [ano, mes, dia] = pessoaAtual.dataNascimento.split('-').map(Number);
            let proxAno = hoje.getFullYear();
            let proxData = new Date(proxAno, mes - 1, dia);
            if (proxData < hoje) proxData = new Date(proxAno + 1, mes - 1, dia);
            const proxStr = `${proxData.getFullYear()}-${String(proxData.getMonth() + 1).padStart(2, '0')}-${String(proxData.getDate()).padStart(2, '0')}`;
            document.getElementById('acao-data').value = proxStr;

            abrirModal('modal-planejar-acao');
            return;
        }

        // 5. Abrir Modal de Configurar Alerta (Caso de Uso 4)
        const botaoAlerta = eventoDisparado.target.closest('.btn-alerta-aniv');
        if (botaoAlerta) {
            const pessoaAtual = DadosAplicacao.getAniversarios().find(pessoa => pessoa.id === botaoAlerta.dataset.id);
            if (!pessoaAtual) return;

            document.getElementById('alerta-pessoa-id').value = pessoaAtual.id;
            document.getElementById('alerta-pessoa-nome').textContent = `${pessoaAtual.nome} (${pessoaAtual.departamento || pessoaAtual.grupo})`;
            document.getElementById('alerta-dias').value = pessoaAtual.diasAntecedencia ?? 3;

            abrirModal('modal-configurar-alerta');
            return;
        }

        // 6. Editar Aniversariante / Pessoa (Caso de Uso 2)
        const botaoEditar = eventoDisparado.target.closest('.btn-editar-aniv');
        if (botaoEditar) {
            const pessoaAtual = DadosAplicacao.getAniversarios().find(pessoa => pessoa.id === botaoEditar.dataset.id);
            if (!pessoaAtual) return;

            document.getElementById('aniv-id').value = pessoaAtual.id;
            document.getElementById('aniv-nome').value = pessoaAtual.nome;
            document.getElementById('aniv-data').value = pessoaAtual.dataNascimento;
            document.getElementById('aniv-email').value = pessoaAtual.email || '';
            document.getElementById('aniv-telefone').value = pessoaAtual.telefone || '';
            document.getElementById('aniv-departamento').value = pessoaAtual.departamento || '';
            document.getElementById('aniv-cargo').value = pessoaAtual.cargo || '';
            document.getElementById('aniv-gestor').value = pessoaAtual.gestorResponsavel || '';
            document.getElementById('aniv-consentimento').checked = pessoaAtual.consentimento !== false;
            document.getElementById('aniv-canal').value = pessoaAtual.canalPreferido || 'WhatsApp';
            document.getElementById('aniv-antecedencia').value = pessoaAtual.diasAntecedencia ?? 3;
            document.getElementById('aniv-observacoes').value = pessoaAtual.observacoesCelebracao || '';

            marcarGrupoSelecionado(pessoaAtual.grupo, pessoaAtual.pessoaTipoId);
            atualizarAvatarPreview();

            document.getElementById('aniv-form-title').textContent = 'Editar Pessoa';
            document.getElementById('btn-salvar-aniversario').innerHTML =
                '<i class="bi bi-check-lg me-1"></i> Atualizar Cadastro';

            abrirModal('modal-aniversario');
            return;
        }

        // 7. Botão Novo Aniversário
        if (eventoDisparado.target.closest('#btn-toggle-form-aniversario')) {
            limparFormularioAniversario();
            return;
        }

        // 8. Remover Pessoa
        const botaoRemover = eventoDisparado.target.closest('.btn-remover-aniv');
        if (botaoRemover && confirm('Deseja remover este cadastro de aniversário?')) {
            try {
                await DadosAplicacao.removerAniversario(botaoRemover.dataset.id);
                renderizarAniversarios();
                publicarFeedback('Cadastro removido.');
            } catch (erroCapturado) {
                publicarFeedback(erroCapturado.message, true);
            }
        }
    });

    // ============================================
    // FILTROS EM TEMPO REAL (Caso de Uso 9)
    // ============================================
    document.addEventListener('input', eventoDisparado => {
        if (eventoDisparado.target.id === 'aniv-nome') atualizarAvatarPreview();

        if (eventoDisparado.target.id === 'filtro-termo') {
            filtroAtual.termo = eventoDisparado.target.value.trim();
            renderizarAniversarios();
        }

        if (eventoDisparado.target.id === 'msg-texto') {
            const identificadorPessoa = document.getElementById('msg-pessoa-id')?.value;
            const novoTexto = eventoDisparado.target.value;
            if (identificadorPessoa) {
                atualizarLinksMensagem(identificadorPessoa, novoTexto);
            }
        }
    });

    document.addEventListener('change', eventoDisparado => {
        if (eventoDisparado.target.name === 'aniv-grupo-radio') {
            atualizarBadgeTipoModal();
        }

        if (eventoDisparado.target.id === 'filtro-equipe') {
            filtroAtual.equipe = eventoDisparado.target.value;
            renderizarAniversarios();
        }
        if (eventoDisparado.target.id === 'filtro-tipo') {
            filtroAtual.tipoId = eventoDisparado.target.value;
            renderizarAniversarios();
        }
        if (eventoDisparado.target.id === 'filtro-mes') {
            filtroAtual.mes = eventoDisparado.target.value;
            renderizarAniversarios();
        }
    });

    document.addEventListener('hidden.bs.modal', eventoDisparado => {
        if (eventoDisparado.target.id === 'modal-aniversario') limparFormularioAniversario();
    });

    // ============================================
    // SUBMISSÃO DOS FORMULÁRIOS
    // ============================================
    document.addEventListener('submit', async eventoDisparado => {
        if (eventoDisparado.target.id === 'form-preferencias-proprias') {
            eventoDisparado.preventDefault();
            const botaoAtual = document.getElementById('pref-salvar');
            const erro = document.getElementById('pref-erro');
            erro.hidden = true;
            botaoAtual.disabled = true;
            try {
                await DadosAplicacao.definirPreferenciasCelebracao(
                    document.getElementById('pref-pessoa-id').value,
                    {
                        consentimento: document.getElementById('pref-consentimento').checked,
                        canalPreferido: document.getElementById('pref-canal').value,
                        diasAntecedencia: Number(document.getElementById('pref-dias').value),
                        observacoes: document.getElementById('pref-observacoes').value.trim()
                    }
                );
                fecharModal('modal-preferencias-proprias');
                renderizarAniversarios();
                publicarFeedback('Preferências de celebração atualizadas.');
            } catch (erroCapturado) {
                erro.textContent = erroCapturado.message;
                erro.hidden = false;
            } finally {
                botaoAtual.disabled = false;
            }
            return;
        }

        // 1. Salvar Cadastro de Pessoa / Aniversário (Casos de Uso 1 e 2)
        if (eventoDisparado.target.id === 'form-novo-aniversario') {
            eventoDisparado.preventDefault();
            const id = document.getElementById('aniv-id').value;
            const nome = document.getElementById('aniv-nome').value.trim();
            const dataNascimento = document.getElementById('aniv-data').value;
            const email = document.getElementById('aniv-email').value.trim();
            const telefone = document.getElementById('aniv-telefone').value.trim();
            const departamento = document.getElementById('aniv-departamento').value.trim();
            const cargo = document.getElementById('aniv-cargo').value.trim();
            const gestorResponsavel = document.getElementById('aniv-gestor').value.trim();
            const consentimento = document.getElementById('aniv-consentimento').checked;
            const canalPreferido = document.getElementById('aniv-canal').value;
            const diasAntecedencia = Number(document.getElementById('aniv-antecedencia').value);
            const observacoesCelebracao = document.getElementById('aniv-observacoes').value.trim();

            const informacaoGrupo = informacaoGrupoSelecionado();
            if (!nome || !dataNascimento) return;

            const dadosFormulario = {
                nome: nome,
                dataNascimento,
                nascimento: dataNascimento,
                email,
                telefone,
                departamento,
                equipe: departamento,
                cargo,
                gestorResponsavel,
                consentimento,
                canalPreferido,
                diasAntecedencia,
                observacoesCelebracao,
                grupo: informacaoGrupo.grupo,
                pessoaTipoId: informacaoGrupo.tipoId
            };

            const botaoAtual = document.getElementById('btn-salvar-aniversario');
            botaoAtual.disabled = true;
            try {
                if (id) {
                    await DadosAplicacao.atualizarAniversario(id, dadosFormulario);
                } else {
                    await DadosAplicacao.adicionarAniversario(dadosFormulario);
                }
                fecharModal('modal-aniversario');
                renderizarAniversarios();
                publicarFeedback(id ? 'Cadastro atualizado.' : 'Pessoa cadastrada.');
            } catch (erroCapturado) {
                publicarFeedback(erroCapturado.message, true);
            } finally {
                botaoAtual.disabled = false;
            }
            return;
        }

        // 2. Salvar Planejamento de Ação (Caso de Uso 8)
        if (eventoDisparado.target.id === 'form-planejar-acao') {
            eventoDisparado.preventDefault();
            const identificadorPessoa = Number(document.getElementById('acao-pessoa-id').value);
            const tipoAcao = document.getElementById('acao-tipo').value;
            const descricao = document.getElementById('acao-descricao').value.trim();
            const responsavelAtual = document.getElementById('acao-responsavel').value.trim();
            const dataPlanejada = document.getElementById('acao-data').value;
            const orcamento = parseFloat(document.getElementById('acao-orcamento').value) || 0.0;

            const botaoAtual = document.getElementById('btn-salvar-acao');
            botaoAtual.disabled = true;
            try {
                await DadosAplicacao.planejarAcao({
                    pessoaId: identificadorPessoa,
                    tipoAcao,
                    descricao,
                    responsavel: responsavelAtual,
                    dataPlanejada,
                    orcamento
                });
                fecharModal('modal-planejar-acao');
                publicarFeedback('Ação comemorativa planejada. Você pode acompanhá-la na aba "Ações & Histórico".');
            } catch (erroCapturado) {
                publicarFeedback(erroCapturado.message, true);
            } finally {
                botaoAtual.disabled = false;
            }
            return;
        }

        // 3. Salvar Configuração de Alerta (Caso de Uso 4)
        if (eventoDisparado.target.id === 'form-configurar-alerta') {
            eventoDisparado.preventDefault();
            const identificadorPessoa = Number(document.getElementById('alerta-pessoa-id').value);
            const diasAntecedencia = Number(document.getElementById('alerta-dias').value);
            const horario = document.getElementById('alerta-horario').value;

            const responsaveis = Array.from(document.querySelectorAll('.check-resp:checked')).map(el => el.value);
            const canais = Array.from(document.querySelectorAll('.check-canal:checked')).map(el => el.value);

            try {
                await DadosAplicacao.configurarAlerta({
                    pessoaId: identificadorPessoa,
                    diasAntecedencia,
                    horario,
                    responsaveis,
                    canais
                });
                fecharModal('modal-configurar-alerta');
                publicarFeedback('Configuração de alerta salva.');
                renderizarAniversarios();
            } catch (erroCapturado) {
                publicarFeedback(erroCapturado.message, true);
            }
        }
    });
});
