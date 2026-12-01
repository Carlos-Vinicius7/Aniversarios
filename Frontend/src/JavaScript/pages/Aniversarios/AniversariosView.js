window.AniversariosView = (() => {
    function criarIconeBootstrap(nomeIcone) {
        const icone = document.createElement('i');
        icone.className = `bi ${nomeIcone}`;
        icone.setAttribute('aria-hidden', 'true');
        return icone;
    }

    function preencherFiltroEquipes() {
        const selectEquipe = document.getElementById('filtro-equipe');
        if (!selectEquipe) return;

        const valorAtual = selectEquipe.value;
        const equipes = Array.from(new Set(
            DadosAplicacao.getAniversarios()
                .map(pessoa => pessoa.departamento)
                .filter(Boolean)
        )).sort();

        selectEquipe.replaceChildren();
        const opcaoTodas = document.createElement('option');
        opcaoTodas.value = '';
        opcaoTodas.textContent = 'Todas as Equipes';
        selectEquipe.appendChild(opcaoTodas);

        equipes.forEach(equipe => {
            const opcao = document.createElement('option');
            opcao.value = equipe;
            opcao.textContent = equipe;
            opcao.selected = equipe === valorAtual;
            selectEquipe.appendChild(opcao);
        });
    }

    function criarCelulaNome(pessoa) {
        const celula = document.createElement('td');
        const nome = document.createElement('div');
        nome.className = 'fw-bold text-dark';
        nome.textContent = pessoa.nome;

        const detalhes = document.createElement('div');
        detalhes.className = 'small text-muted';
        detalhes.textContent = [
            pessoa.cargo,
            pessoa.email,
            pessoa.telefone
        ].filter(Boolean).join(' · ') || 'Sem cargo informado';

        celula.append(nome, detalhes);
        return celula;
    }

    function criarCelulaData(pessoa) {
        const celula = document.createElement('td');
        const data = document.createElement('div');
        data.className = 'fw-semibold';
        data.textContent = DadosAplicacao.formatarDataExtenso(pessoa.dataNascimento);

        const diasRestantes = DadosAplicacao.calcularDiasRestantes(pessoa.dataNascimento);
        const badgeDias = document.createElement('span');
        badgeDias.className = `badge me-1 ${
            diasRestantes === 0
                ? 'bg-danger'
                : diasRestantes <= 7
                    ? 'bg-warning text-dark'
                    : 'bg-light text-dark border'
        }`;
        badgeDias.textContent = diasRestantes === 0
            ? 'Hoje! 🎂'
            : `Em ${diasRestantes} dias`;

        const idade = document.createElement('small');
        idade.className = 'text-muted';
        idade.textContent = `(${DadosAplicacao.calcularIdade(pessoa.dataNascimento)} anos)`;

        celula.append(data, badgeDias, idade);
        return celula;
    }

    function criarCelulaEquipe(pessoa) {
        const celula = document.createElement('td');
        const equipe = document.createElement('div');
        equipe.className = 'fw-medium';
        equipe.textContent = pessoa.departamento || 'Geral';

        const tipo = document.createElement('span');
        tipo.className = 'badge mt-1';
        if (pessoa.pessoaTipoId === 2) {
            tipo.style.backgroundColor = 'var(--accent-magenta)';
            tipo.textContent = '⭐ Cliente';
        } else if (pessoa.pessoaTipoId === 3) {
            tipo.style.backgroundColor = 'var(--accent-peach)';
            tipo.style.color = '#333';
            tipo.textContent = '🌐 Contato Externo';
        } else {
            tipo.style.backgroundColor = 'var(--accent-purple)';
            tipo.textContent = `💼 ${pessoa.grupo || 'Colaborador'}`;
        }

        celula.append(equipe, tipo);
        return celula;
    }

    function criarCelulaPreferencias(pessoa) {
        const celula = document.createElement('td');
        const consentimento = document.createElement('span');
        const icone = criarIconeBootstrap(pessoa.consentimento ? 'bi-check-circle' : 'bi-x-circle');
        icone.classList.add('me-1');

        if (pessoa.consentimento) {
            consentimento.className = 'badge bg-success-subtle text-success border border-success-subtle me-1';
            consentimento.append(icone, document.createTextNode(pessoa.canalPreferido));
        } else {
            consentimento.className = 'badge bg-secondary-subtle text-secondary border';
            consentimento.append(icone, document.createTextNode('Sem celebração'));
        }

        const antecedencia = document.createElement('div');
        antecedencia.className = 'small text-muted mt-1';
        antecedencia.textContent = pessoa.diasAntecedencia === 0
            ? 'Lembrete no dia'
            : `Aviso ${pessoa.diasAntecedencia}d antes`;

        celula.append(consentimento, antecedencia);
        return celula;
    }

    function criarBotaoAcao(pessoa, classe, titulo, icone, variante = 'outline-secondary') {
        const botao = document.createElement('button');
        botao.className = `btn btn-sm btn-${variante} me-1 ${classe}`;
        botao.dataset.id = pessoa.id;
        botao.title = titulo;
        botao.setAttribute('aria-label', `${titulo} para ${pessoa.nome}`);
        botao.appendChild(criarIconeBootstrap(icone));
        return botao;
    }

    function criarCelulaAcoes(pessoa, ator) {
        const celula = document.createElement('td');
        celula.className = 'text-end text-nowrap';

        if (ator === 'Colaborador') {
            const botao = document.createElement('button');
            botao.className = 'btn btn-sm btn-outline-primary btn-pref-aniv';
            botao.dataset.id = pessoa.id;
            botao.title = 'Alterar minhas preferências de celebração';
            botao.setAttribute('aria-label', `${botao.title} de ${pessoa.nome}`);
            botao.appendChild(criarIconeBootstrap('bi-heart'));
            celula.appendChild(botao);
        } else if (['Administrador', 'RH', 'Gestor'].includes(ator)) {
            celula.append(
                criarBotaoAcao(pessoa, 'btn-msg-aniv', 'Enviar mensagem de aniversário', 'bi-chat-heart', 'outline-success'),
                criarBotaoAcao(pessoa, 'btn-acao-aniv', 'Planejar ação comemorativa', 'bi-gift', 'outline-warning text-dark'),
                criarBotaoAcao(pessoa, 'btn-alerta-aniv', 'Configurar alerta e responsáveis', 'bi-bell', 'outline-info text-dark')
            );
            if (['Administrador', 'RH'].includes(ator)) {
                celula.append(
                    criarBotaoAcao(pessoa, 'btn-editar-aniv', 'Editar cadastro e data', 'bi-pencil'),
                    criarBotaoAcao(pessoa, 'btn-remover-aniv', 'Remover pessoa', 'bi-trash', 'outline-danger')
                );
            }
        }

        return celula;
    }

    function renderizarLinha(pessoa, ator) {
        const linha = document.createElement('tr');
        linha.append(
            criarCelulaNome(pessoa),
            criarCelulaData(pessoa),
            criarCelulaEquipe(pessoa),
            criarCelulaPreferencias(pessoa),
            criarCelulaAcoes(pessoa, ator)
        );
        return linha;
    }

    function renderizar(filtroAtual) {
        const corpoTabela = document.getElementById('aniversarios-tbody');
        const estadoVazio = document.getElementById('aniversarios-vazio');
        const tabela = document.getElementById('tabela-aniversarios');
        const contagem = document.getElementById('contagem-filtrados');
        if (!corpoTabela || !estadoVazio || !tabela) return;

        preencherFiltroEquipes();
        const pessoas = DadosAplicacao.filtrarPessoasLocal(filtroAtual);
        const temResultados = pessoas.length > 0;
        const ator = DadosAplicacao.getAtorAtivo();

        corpoTabela.replaceChildren(...pessoas.map(pessoa => renderizarLinha(pessoa, ator)));
        tabela.style.display = temResultados ? '' : 'none';
        estadoVazio.style.display = temResultados ? 'none' : 'block';
        if (contagem) {
            contagem.textContent = `${pessoas.length} ${pessoas.length === 1 ? 'pessoa' : 'pessoas'}`;
        }
    }

    return { renderizar };
})();
