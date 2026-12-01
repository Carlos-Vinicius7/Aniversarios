window.AniversariosForms = (() => {
    function inicializar({ fecharModal, renderizarAniversarios, publicarFeedback, informacaoGrupoSelecionado }) {
        document.addEventListener('submit', async evento => {
            const formulario = evento.target;

            if (formulario.id === 'form-preferencias-proprias') {
                evento.preventDefault();
                const botaoSalvar = document.getElementById('pref-salvar');
                const erro = document.getElementById('pref-erro');
                erro.hidden = true;
                botaoSalvar.disabled = true;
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
                    botaoSalvar.disabled = false;
                }
                return;
            }

            if (formulario.id === 'form-novo-aniversario') {
                evento.preventDefault();
                await salvarAniversario({
                    editar: Boolean(document.getElementById('aniv-id').value),
                    dados: coletarDadosAniversario(informacaoGrupoSelecionado()),
                    fecharModal,
                    renderizarAniversarios,
                    publicarFeedback
                });
                return;
            }

            if (formulario.id === 'form-planejar-acao') {
                evento.preventDefault();
                const botaoSalvar = document.getElementById('btn-salvar-acao');
                botaoSalvar.disabled = true;
                try {
                    await DadosAplicacao.planejarAcao({
                        pessoaId: Number(document.getElementById('acao-pessoa-id').value),
                        tipoAcao: document.getElementById('acao-tipo').value,
                        descricao: document.getElementById('acao-descricao').value.trim(),
                        responsavel: document.getElementById('acao-responsavel').value.trim(),
                        dataPlanejada: document.getElementById('acao-data').value,
                        orcamento: parseFloat(document.getElementById('acao-orcamento').value) || 0.0
                    });
                    fecharModal('modal-planejar-acao');
                    publicarFeedback('Ação comemorativa planejada. Você pode acompanhá-la na aba "Ações & Histórico".');
                } catch (erroCapturado) {
                    publicarFeedback(erroCapturado.message, true);
                } finally {
                    botaoSalvar.disabled = false;
                }
                return;
            }

            if (formulario.id === 'form-configurar-alerta') {
                evento.preventDefault();
                const responsaveis = Array.from(document.querySelectorAll('.check-resp:checked'))
                    .map(elemento => elemento.value);
                const canais = Array.from(document.querySelectorAll('.check-canal:checked'))
                    .map(elemento => elemento.value);
                try {
                    await DadosAplicacao.configurarAlerta({
                        pessoaId: Number(document.getElementById('alerta-pessoa-id').value),
                        diasAntecedencia: Number(document.getElementById('alerta-dias').value),
                        horario: document.getElementById('alerta-horario').value,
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
    }

    function coletarDadosAniversario(informacaoGrupo) {
        const nome = document.getElementById('aniv-nome').value.trim();
        const dataNascimento = document.getElementById('aniv-data').value;
        if (!nome || !dataNascimento) return null;

        const departamento = document.getElementById('aniv-departamento').value.trim();
        return {
            nome,
            dataNascimento,
            nascimento: dataNascimento,
            email: document.getElementById('aniv-email').value.trim(),
            telefone: document.getElementById('aniv-telefone').value.trim(),
            departamento,
            equipe: departamento,
            cargo: document.getElementById('aniv-cargo').value.trim(),
            gestorResponsavel: document.getElementById('aniv-gestor').value.trim(),
            consentimento: document.getElementById('aniv-consentimento').checked,
            canalPreferido: document.getElementById('aniv-canal').value,
            diasAntecedencia: Number(document.getElementById('aniv-antecedencia').value),
            observacoesCelebracao: document.getElementById('aniv-observacoes').value.trim(),
            grupo: informacaoGrupo.grupo,
            pessoaTipoId: informacaoGrupo.tipoId
        };
    }

    async function salvarAniversario({ editar, dados, fecharModal, renderizarAniversarios, publicarFeedback }) {
        if (!dados) return;

        const id = document.getElementById('aniv-id').value;
        const botaoSalvar = document.getElementById('btn-salvar-aniversario');
        botaoSalvar.disabled = true;
        try {
            if (editar) {
                await DadosAplicacao.atualizarAniversario(id, dados);
            } else {
                await DadosAplicacao.adicionarAniversario(dados);
            }
            fecharModal('modal-aniversario');
            renderizarAniversarios();
            publicarFeedback(editar ? 'Cadastro atualizado.' : 'Pessoa cadastrada.');
        } catch (erroCapturado) {
            publicarFeedback(erroCapturado.message, true);
        } finally {
            botaoSalvar.disabled = false;
        }
    }

    return { inicializar };
})();
