document.addEventListener('DOMContentLoaded', () => {
    function atualizarStatusNota(mensagem, ehErro = false) {
        const status = document.getElementById('nota-form-status');
        if (!status) return;
        status.textContent = mensagem;
        status.classList.toggle('text-danger', ehErro);
        status.classList.toggle('text-success', !ehErro && Boolean(mensagem));
        status.setAttribute('role', ehErro ? 'alert' : 'status');
        status.setAttribute('aria-live', ehErro ? 'assertive' : 'polite');
    }

    function renderNotas() {
        const elementoListaNotas = document.getElementById('lista-notas');
        const mensagemSemNotas = document.getElementById('no-notas-msg');
        if (!elementoListaNotas || !mensagemSemNotas) return;

        elementoListaNotas.querySelectorAll('.nota-card-item').forEach(cartaoElemento => cartaoElemento.remove());
        const notas = DadosAplicacao.getNotas();
        mensagemSemNotas.style.display = notas.length ? 'none' : 'block';

        notas.forEach(nota => {
            const cartaoElemento = document.createElement('div');
            const cabecalho = document.createElement('div');
            const titulo = document.createElement('h5');
            const acoes = document.createElement('div');
            const editar = document.createElement('button');
            const remover = document.createElement('button');
            const conteudo = document.createElement('p');
            const dataAtual = document.createElement('small');

            cartaoElemento.className = 'fragment-card nota-card-item p-3';
            cabecalho.className = 'd-flex justify-content-between align-items-start mb-2';
            titulo.className = 'mb-0 text-truncate';
            titulo.style.cssText = 'font-size: 1rem; font-weight: 600; max-width: 70%;';
            titulo.textContent = nota.titulo;
            acoes.className = 'd-flex gap-1';
            editar.className = 'btn btn-sm btn-outline-secondary py-0 px-1 btn-editar-nota';
            editar.dataset.id = nota.id;
            editar.title = 'Editar nota';
            editar.setAttribute('aria-label', `Editar nota: ${nota.titulo}`);
            const iconeEditar = document.createElement('i');
            iconeEditar.className = 'bi bi-pencil';
            iconeEditar.setAttribute('aria-hidden', 'true');
            editar.appendChild(iconeEditar);
            remover.className = 'btn btn-sm btn-outline-danger py-0 px-1 btn-remover-nota';
            remover.dataset.id = nota.id;
            remover.title = 'Excluir nota';
            remover.setAttribute('aria-label', `Excluir nota: ${nota.titulo}`);
            const iconeRemover = document.createElement('i');
            iconeRemover.className = 'bi bi-trash';
            iconeRemover.setAttribute('aria-hidden', 'true');
            remover.appendChild(iconeRemover);
            acoes.append(editar, remover);
            cabecalho.append(titulo, acoes);

            conteudo.className = 'mb-2';
            conteudo.style.cssText = 'font-size: 0.85rem; color: var(--text-body); display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden;';
            conteudo.textContent = nota.conteudo;
            dataAtual.className = 'd-inline-flex align-items-center gap-1';
            dataAtual.style.cssText = 'font-size: 0.75rem; color: var(--accent-purple); font-weight: 500;';
            const iconeData = document.createElement('i');
            iconeData.className = 'bi bi-calendar-event';
            iconeData.setAttribute('aria-hidden', 'true');
            dataAtual.appendChild(iconeData);
            dataAtual.append(nota.data ? DadosAplicacao.formatarDataExtenso(nota.data) : 'Sem data definida');
            cartaoElemento.append(cabecalho, conteudo, dataAtual);
            elementoListaNotas.appendChild(cartaoElemento);
        });
    }

    document.addEventListener('app:fragment-loaded', eventoDisparado => {
        if (eventoDisparado.detail.path.endsWith('Notas.html')) {
            renderNotas();
            limparEditorNota();
        }
    });

    function hojeISO() {
        const hoje = new Date();
        const mes = String(hoje.getMonth() + 1).padStart(2, '0');
        const dia = String(hoje.getDate()).padStart(2, '0');
        return `${hoje.getFullYear()}-${mes}-${dia}`;
    }

    function limparEditorNota() {
        const formularioAtual = document.getElementById('form-nova-nota');
        if (!formularioAtual) return;
        formularioAtual.reset();
        document.getElementById('nota-id').value = '';
        document.getElementById('nota-data').value = hojeISO();
        document.getElementById('btn-salvar-nota').innerHTML =
            '<i class="bi bi-save me-2"></i>Salvar Nota';
        document.getElementById('btn-cancelar-edicao-nota').classList.add('d-none');
    }

    document.addEventListener('click', async eventoDisparado => {
        const editar = eventoDisparado.target.closest('.btn-editar-nota');
        if (editar) {
            const nota = DadosAplicacao.getNotas().find(item => item.id === editar.dataset.id);
            if (!nota) return;
            document.getElementById('nota-id').value = nota.id;
            document.getElementById('nota-titulo').value = nota.titulo;
            document.getElementById('nota-conteudo').value = nota.conteudo;
            document.getElementById('nota-data').value = nota.data || hojeISO();
            document.getElementById('btn-salvar-nota').innerHTML =
                '<i class="bi bi-save me-2"></i>Atualizar Nota';
            document.getElementById('btn-cancelar-edicao-nota').classList.remove('d-none');
            document.getElementById('nota-titulo').focus();
            return;
        }

        if (eventoDisparado.target.closest('#btn-cancelar-edicao-nota')) {
            limparEditorNota();
            return;
        }

        const remover = eventoDisparado.target.closest('.btn-remover-nota');
        if (remover && confirm('Deseja excluir esta nota?')) {
            remover.disabled = true;
            try {
                await DadosAplicacao.removerNota(remover.dataset.id);
                if (document.getElementById('nota-id').value === remover.dataset.id) limparEditorNota();
                renderNotas();
                atualizarStatusNota('Nota excluída.');
            } catch (erroCapturado) {
                atualizarStatusNota(erroCapturado.message, true);
            } finally {
                remover.disabled = false;
            }
        }
    });

    document.addEventListener('submit', async eventoDisparado => {
        if (eventoDisparado.target.id !== 'form-nova-nota') return;
        eventoDisparado.preventDefault();

        const titulo = document.getElementById('nota-titulo').value.trim();
        const conteudo = document.getElementById('nota-conteudo').value.trim();
        const dataAtual = document.getElementById('nota-data').value;
        if (!titulo || !conteudo || !dataAtual) return;

        const id = document.getElementById('nota-id').value;
        const botaoAtual = document.getElementById('btn-salvar-nota');
        botaoAtual.disabled = true;
        atualizarStatusNota(id ? 'Atualizando nota...' : 'Salvando nota...');
        try {
            if (id) {
                await DadosAplicacao.atualizarNota(id, { titulo, conteudo: conteudo, data: dataAtual });
            } else {
                await DadosAplicacao.adicionarNota({ titulo, conteudo: conteudo, data: dataAtual });
            }
            limparEditorNota();
            renderNotas();
            atualizarStatusNota(id ? 'Nota atualizada.' : 'Nota salva.');
        } catch (erroCapturado) {
            atualizarStatusNota(erroCapturado.message, true);
        } finally {
            botaoAtual.disabled = false;
        }
    });
});
