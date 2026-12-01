window.AniversariosInteractions = (() => {
    let versaoTemplateMensagem = 0;

    function inicializar({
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
    }) {
        document.addEventListener('click', async evento => {
            const botaoPreferencias = evento.target.closest('.btn-pref-aniv');
            if (botaoPreferencias) {
                const pessoa = obterPessoa(botaoPreferencias.dataset.id);
                if (!pessoa) return;
                document.getElementById('pref-pessoa-id').value = pessoa.id;
                document.getElementById('pref-consentimento').checked = pessoa.consentimento !== false;
                document.getElementById('pref-canal').value = pessoa.canalPreferido || 'WhatsApp';
                document.getElementById('pref-dias').value = String(pessoa.diasAntecedencia ?? 3);
                document.getElementById('pref-observacoes').value = pessoa.observacoesCelebracao || '';
                document.getElementById('pref-erro').hidden = true;
                abrirModal('modal-preferencias-proprias');
                return;
            }

            if (evento.target.closest('#btn-exportar-ics')) {
                try {
                    await DadosAplicacao.baixarICS();
                    publicarFeedback('Agenda exportada com sucesso.');
                } catch (erro) {
                    publicarFeedback(erro.message, true);
                }
                return;
            }

            if (evento.target.closest('#btn-limpar-filtros')) {
                Object.assign(filtroAtual, { termo: '', equipe: '', tipoId: '', mes: '' });
                ['filtro-termo', 'filtro-equipe', 'filtro-tipo', 'filtro-mes'].forEach(id => {
                    const campo = document.getElementById(id);
                    if (campo) campo.value = '';
                });
                renderizarAniversarios();
                publicarFeedback('Filtros limpos.');
                return;
            }

            const botaoMensagem = evento.target.closest('.btn-msg-aniv');
            if (botaoMensagem) {
                const pessoa = obterPessoa(botaoMensagem.dataset.id);
                if (!pessoa) return;
                const statusTemplate = document.getElementById('msg-template-status');
                const nomeDestinatario = document.getElementById('msg-destinatario-nome');
                const versaoAtual = ++versaoTemplateMensagem;
                document.getElementById('msg-pessoa-id').value = pessoa.id;
                nomeDestinatario.textContent = pessoa.nome;
                document.getElementById('msg-destinatario-info').textContent =
                    `${pessoa.cargo || pessoa.grupo} · ${pessoa.departamento || ''} · ${pessoa.telefone || pessoa.email || 'Sem contato cadastrado'}`;
                statusTemplate.textContent = '';

                let texto = '';
                try {
                    const resultado = await DadosAplicacao.obterTemplateMensagem(pessoa.id);
                    texto = resultado.mensagem;
                } catch (erro) {
                    texto = `Parabéns ${pessoa.nome.split(' ')[0]}! Desejamos muitas felicidades e realizações em seu novo ciclo!`;
                    statusTemplate.textContent = `Não foi possível carregar o modelo personalizado. Um modelo padrão foi preenchido. ${erro.message}`;
                }
                if (versaoAtual !== versaoTemplateMensagem
                    || document.getElementById('msg-pessoa-id').value !== pessoa.id) return;
                document.getElementById('msg-texto').value = texto;
                atualizarLinksMensagem(pessoa.id, texto);
                abrirModal('modal-enviar-mensagem');
                return;
            }

            if (evento.target.closest('#btn-registrar-envio-msg')) {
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
                } catch (erro) {
                    publicarFeedback(erro.message, true);
                }
                return;
            }

            const botaoAcao = evento.target.closest('.btn-acao-aniv');
            if (botaoAcao) {
                const pessoa = obterPessoa(botaoAcao.dataset.id);
                if (!pessoa) return;
                document.getElementById('acao-pessoa-id').value = pessoa.id;
                document.getElementById('acao-aniversariante-nome').textContent =
                    `${pessoa.nome} (${pessoa.departamento || pessoa.grupo})`;
                document.getElementById('acao-descricao').value = '';
                document.getElementById('acao-responsavel').value = DadosAplicacao.getAtorAtivo() || 'RH';

                const hoje = new Date();
                hoje.setHours(0, 0, 0, 0);
                const [ano, mes, dia] = pessoa.dataNascimento.split('-').map(Number);
                let proximaData = new Date(hoje.getFullYear(), mes - 1, dia);
                if (proximaData < hoje) proximaData = new Date(hoje.getFullYear() + 1, mes - 1, dia);
                document.getElementById('acao-data').value = [
                    proximaData.getFullYear(),
                    String(proximaData.getMonth() + 1).padStart(2, '0'),
                    String(proximaData.getDate()).padStart(2, '0')
                ].join('-');
                abrirModal('modal-planejar-acao');
                return;
            }

            const botaoAlerta = evento.target.closest('.btn-alerta-aniv');
            if (botaoAlerta) {
                const pessoa = obterPessoa(botaoAlerta.dataset.id);
                if (!pessoa) return;
                document.getElementById('alerta-pessoa-id').value = pessoa.id;
                document.getElementById('alerta-pessoa-nome').textContent =
                    `${pessoa.nome} (${pessoa.departamento || pessoa.grupo})`;
                document.getElementById('alerta-dias').value = pessoa.diasAntecedencia ?? 3;
                abrirModal('modal-configurar-alerta');
                return;
            }

            const botaoEditar = evento.target.closest('.btn-editar-aniv');
            if (botaoEditar) {
                const pessoa = obterPessoa(botaoEditar.dataset.id);
                if (!pessoa) return;
                document.getElementById('aniv-id').value = pessoa.id;
                document.getElementById('aniv-nome').value = pessoa.nome;
                document.getElementById('aniv-data').value = pessoa.dataNascimento;
                document.getElementById('aniv-email').value = pessoa.email || '';
                document.getElementById('aniv-telefone').value = pessoa.telefone || '';
                document.getElementById('aniv-departamento').value = pessoa.departamento || '';
                document.getElementById('aniv-cargo').value = pessoa.cargo || '';
                document.getElementById('aniv-gestor').value = pessoa.gestorResponsavel || '';
                document.getElementById('aniv-consentimento').checked = pessoa.consentimento !== false;
                document.getElementById('aniv-canal').value = pessoa.canalPreferido || 'WhatsApp';
                document.getElementById('aniv-antecedencia').value = pessoa.diasAntecedencia ?? 3;
                document.getElementById('aniv-observacoes').value = pessoa.observacoesCelebracao || '';
                marcarGrupoSelecionado(pessoa.grupo, pessoa.pessoaTipoId);
                atualizarAvatarPreview();
                document.getElementById('aniv-form-title').textContent = 'Editar Pessoa';
                document.getElementById('btn-salvar-aniversario').innerHTML =
                    '<i class="bi bi-check-lg me-1"></i> Atualizar Cadastro';
                abrirModal('modal-aniversario');
                return;
            }

            if (evento.target.closest('#btn-toggle-form-aniversario')) {
                limparFormularioAniversario();
                return;
            }

            const botaoRemover = evento.target.closest('.btn-remover-aniv');
            if (botaoRemover && confirm('Deseja remover este cadastro de aniversário?')) {
                try {
                    await DadosAplicacao.removerAniversario(botaoRemover.dataset.id);
                    renderizarAniversarios();
                    publicarFeedback('Cadastro removido.');
                } catch (erro) {
                    publicarFeedback(erro.message, true);
                }
            }
        });

        document.addEventListener('input', evento => {
            if (evento.target.id === 'aniv-nome') atualizarAvatarPreview();
            if (evento.target.id === 'filtro-termo') {
                filtroAtual.termo = evento.target.value.trim();
                renderizarAniversarios();
            }
            if (evento.target.id === 'msg-texto') {
                const identificadorPessoa = document.getElementById('msg-pessoa-id')?.value;
                if (identificadorPessoa) atualizarLinksMensagem(identificadorPessoa, evento.target.value);
            }
        });

        document.addEventListener('change', evento => {
            if (evento.target.name === 'aniv-grupo-radio') atualizarBadgeTipoModal();
            if (['filtro-equipe', 'filtro-tipo', 'filtro-mes'].includes(evento.target.id)) {
                const filtro = {
                    'filtro-equipe': 'equipe',
                    'filtro-tipo': 'tipoId',
                    'filtro-mes': 'mes'
                }[evento.target.id];
                filtroAtual[filtro] = evento.target.value;
                renderizarAniversarios();
            }
        });

        document.addEventListener('hidden.bs.modal', evento => {
            if (evento.target.id === 'modal-aniversario') limparFormularioAniversario();
        });
    }

    function obterPessoa(id) {
        return DadosAplicacao.getAniversarios().find(pessoa => pessoa.id === id);
    }

    return { inicializar };
})();
