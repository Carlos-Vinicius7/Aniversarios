document.addEventListener('DOMContentLoaded', () => {
    const camposPreferencia = {
        notifEmail: 'notificacao_email',
        notifPush: 'notificacao_push',
        lembrete3dias: 'lembrete_3_dias',
        lembreteNoDia: 'lembrete_no_dia'
    };

    function renderizarPerfil() {
        const usuario = DadosAplicacao.getUsuario();
        const preferencias = DadosAplicacao.getPreferencias();
        if (!usuario || !preferencias) return;

        document.getElementById('perfil-nome').value = usuario.nome;
        document.getElementById('perfil-email').value = usuario.email;
        document.getElementById('perfil-telefone').value = usuario.telefone || '';
        document.getElementById('perfil-nascimento').value = usuario.nascimento || '';
        document.getElementById('perfil-display-nome').textContent = usuario.nome;
        document.getElementById('perfil-display-email').textContent = usuario.email;

        Object.entries(camposPreferencia).forEach(([id, campo]) => {
            document.getElementById(id).checked = preferencias[campo];
        });

        renderizarHierarquia();
    }

    function renderizarHierarquia() {
        const elementoPai = document.getElementById('hierarquia-atores');
        if (!elementoPai) return;
        elementoPai.replaceChildren();

        DadosAplicacao.getAtores()
            .filter(ator => ator.nivel !== null && ator.nivel !== undefined)
            .sort((itemA, itemB) => itemA.nivel - itemB.nivel)
            .forEach(ator => {
                const cartaoElemento = document.createElement('article');
                cartaoElemento.className = 'actor-hierarchy-card';
                const titulo = document.createElement('h6');
                titulo.textContent = `${ator.nivel}. ${ator.nome}`;
                const descricao = document.createElement('p');
                descricao.textContent = ator.limites || ator.descricao;
                cartaoElemento.append(titulo, descricao);
                elementoPai.appendChild(cartaoElemento);
            });
    }

    async function renderizarGestaoContas(usuario) {
        const painel = document.getElementById('gestao-contas');
        const corpoTabela = document.getElementById('gestao-contas-tbody');
        if (!painel || !corpoTabela) return;
        const acessoNegado = document.getElementById('gestao-contas-acesso-negado');
        const bancoIndisponivel = document.getElementById('gestao-contas-banco-indisponivel');
        const podeGerenciarContas = usuario?.ator === 'Administrador';
        painel.hidden = !podeGerenciarContas;
        if (acessoNegado) acessoNegado.hidden = podeGerenciarContas;
        corpoTabela.replaceChildren();
        if (!podeGerenciarContas) return;

        const erro = document.getElementById('gestao-contas-erro');
        const sucesso = document.getElementById('gestao-contas-sucesso');
        erro.hidden = true;
        sucesso.hidden = true;
        if (bancoIndisponivel) bancoIndisponivel.hidden = true;
        try {
            const statusBanco = await DadosAplicacao.consultarStatusBanco();
            if (statusBanco.status !== 'conectado') {
                bancoIndisponivel.textContent = 'O banco de dados está desconectado. As contas cadastradas não estão disponíveis enquanto o sistema estiver usando dados em memória.';
                bancoIndisponivel.hidden = false;
                return;
            }
            const usuarios = await DadosAplicacao.listarUsuarios();
            const papeis = DadosAplicacao.getAtores().filter(ator => ator.nivel !== null && ator.nivel !== undefined);
            const seletorNovoAtor = document.getElementById('nova-conta-ator');
            seletorNovoAtor.replaceChildren();
            papeis.forEach(ator => {
                const opcao = document.createElement('option');
                opcao.value = ator.id;
                opcao.textContent = ator.nome;
                opcao.selected = ator.id === 'Cliente';
                seletorNovoAtor.appendChild(opcao);
            });
            usuarios.forEach(conta => {
                const linha = document.createElement('tr');
                const nome = document.createElement('td');
                nome.textContent = conta.nome;
                const email = document.createElement('td');
                email.textContent = conta.email;
                const papel = document.createElement('td');
                const seletor = document.createElement('select');
                seletor.className = 'form-select form-select-sm';
                seletor.dataset.usuarioId = conta.id;
                papeis.forEach(ator => {
                    const opcao = document.createElement('option');
                    opcao.value = ator.id;
                    opcao.textContent = ator.nome;
                    opcao.selected = ator.id === conta.ator;
                    seletor.appendChild(opcao);
                });
                seletor.disabled = String(conta.id) === String(usuario.id);
                papel.appendChild(seletor);
                const equipe = document.createElement('td');
                const campoEquipe = document.createElement('input');
                campoEquipe.type = 'text';
                campoEquipe.className = 'form-control form-control-sm';
                campoEquipe.maxLength = 100;
                campoEquipe.placeholder = 'Ex.: Engenharia';
                campoEquipe.value = conta.departamento || '';
                campoEquipe.dataset.departamentoId = conta.id;
                campoEquipe.disabled = String(conta.id) === String(usuario.id);
                equipe.appendChild(campoEquipe);
                const acao = document.createElement('td');
                acao.className = 'text-end';
                if (seletor.disabled) {
                    acao.textContent = 'Conta atual';
                } else {
                    const salvar = document.createElement('button');
                    salvar.type = 'button';
                    salvar.className = 'btn btn-sm btn-outline-primary btn-salvar-ator';
                    salvar.dataset.usuarioId = conta.id;
                    salvar.textContent = 'Salvar';
                    acao.appendChild(salvar);
                }
                linha.append(nome, email, papel, equipe, acao);
                corpoTabela.appendChild(linha);
            });
            if (usuarios.length === 0) {
                const linhaVazia = document.createElement('tr');
                const celulaVazia = document.createElement('td');
                celulaVazia.colSpan = 5;
                celulaVazia.className = 'text-center text-muted py-3';
                celulaVazia.textContent = 'Nenhuma conta cadastrada.';
                linhaVazia.appendChild(celulaVazia);
                corpoTabela.appendChild(linhaVazia);
            }
        } catch (erroCapturado) {
            erro.textContent = erroCapturado.message;
            erro.hidden = false;
        }
    }

    document.addEventListener('app:fragment-loaded', eventoDisparado => {
        if (eventoDisparado.detail.path.endsWith('Perfil.html')) renderizarPerfil();
        if (eventoDisparado.detail.path.endsWith('Contas.html')) renderizarGestaoContas(DadosAplicacao.getUsuario());
    });

    document.addEventListener('submit', async eventoDisparado => {
        if (eventoDisparado.target.id === 'form-criar-conta') {
            eventoDisparado.preventDefault();
            const formularioAtual = eventoDisparado.target;
            const erro = document.getElementById('gestao-contas-erro');
            const sucesso = document.getElementById('gestao-contas-sucesso');
            const botaoAtual = document.getElementById('btn-criar-conta');
            erro.hidden = true;
            sucesso.hidden = true;
            botaoAtual.disabled = true;
            try {
                const dadosFormulario = new FormData(formularioAtual);
                await DadosAplicacao.criarUsuario(
                    dadosFormulario.get('nome').trim(),
                    dadosFormulario.get('email').trim(),
                    dadosFormulario.get('ator'),
                    dadosFormulario.get('departamento').trim()
                );
                formularioAtual.reset();
                await renderizarGestaoContas(DadosAplicacao.getUsuario());
                sucesso.textContent = 'Conta criada. Senha inicial: 12345678. A troca será solicitada no primeiro acesso.';
                sucesso.hidden = false;
            } catch (erroCapturado) {
                erro.textContent = erroCapturado.message;
                erro.hidden = false;
            } finally {
                botaoAtual.disabled = false;
            }
            return;
        }
        if (eventoDisparado.target.id !== 'form-perfil') return;
        eventoDisparado.preventDefault();

        const erro = document.getElementById('perfil-msg-erro');
        const salvo = document.getElementById('perfil-msg-salvo');
        const botaoAtual = document.getElementById('btn-salvar-perfil');
        erro.hidden = true;
        salvo.hidden = true;
        botaoAtual.disabled = true;
        try {
            const usuario = await DadosAplicacao.atualizarPerfil({
                nome: document.getElementById('perfil-nome').value.trim(),
                email: document.getElementById('perfil-email').value.trim(),
                telefone: document.getElementById('perfil-telefone').value.trim(),
                nascimento: document.getElementById('perfil-nascimento').value
            });
            document.getElementById('perfil-display-nome').textContent = usuario.nome;
            document.getElementById('perfil-display-email').textContent = usuario.email;
            salvo.hidden = false;
        } catch (erroCapturado) {
            erro.textContent = erroCapturado.message;
            erro.hidden = false;
        } finally {
            botaoAtual.disabled = false;
        }
    });

    document.addEventListener('change', async eventoDisparado => {
        const campo = camposPreferencia[eventoDisparado.target.id];
        if (!campo) return;

        const preferencias = { ...DadosAplicacao.getPreferencias() };
        preferencias[campo] = eventoDisparado.target.checked;
        const erro = document.getElementById('preferencias-msg-erro');
        erro.hidden = true;
        try {
            await DadosAplicacao.atualizarPreferencias(preferencias);
        } catch (erroCapturado) {
            eventoDisparado.target.checked = DadosAplicacao.getPreferencias()[campo];
            erro.textContent = erroCapturado.message;
            erro.hidden = false;
        }
    });

    document.addEventListener('click', async eventoDisparado => {
        const botaoAtual = eventoDisparado.target.closest('.btn-salvar-ator');
        if (!botaoAtual) return;
        const seletor = document.querySelector(`select[data-usuario-id="${botaoAtual.dataset.usuarioId}"]`);
        const equipe = document.querySelector(`input[data-departamento-id="${botaoAtual.dataset.usuarioId}"]`);
        const erro = document.getElementById('gestao-contas-erro');
        const sucesso = document.getElementById('gestao-contas-sucesso');
        erro.hidden = true;
        sucesso.hidden = true;
        botaoAtual.disabled = true;
        try {
            await DadosAplicacao.atualizarAtorUsuario(botaoAtual.dataset.usuarioId, seletor.value, equipe.value.trim());
            sucesso.textContent = seletor.value === 'Gestor' && !equipe.value.trim()
                ? 'Papel atualizado. Defina uma equipe para liberar o acesso aos dados do gestor.'
                : 'Responsabilidade atualizada.';
            sucesso.hidden = false;
        } catch (erroCapturado) {
            erro.textContent = erroCapturado.message;
            erro.hidden = false;
        } finally {
            botaoAtual.disabled = false;
        }
    });
});
