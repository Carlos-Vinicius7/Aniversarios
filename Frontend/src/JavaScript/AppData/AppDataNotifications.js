window.AppDataNotifications = {
    criar({ requisitar, getAtorAtivo, getAniversarios, atualizarAniversarios, carregarHistorico }) {
        async function definirPreferenciasCelebracao(
            identificadorPessoa,
            { consentimento, canalPreferido, diasAntecedencia, observacoes }
        ) {
            const resultado = await requisitar('preferencias.definir', 'POST', {
                pessoaId: identificadorPessoa,
                consentimento,
                canal: canalPreferido,
                dias: diasAntecedencia,
                observacoes,
                ator: getAtorAtivo()
            });
            const aniversarios = getAniversarios();
            const indice = aniversarios.findIndex(pessoa => pessoa.id === String(identificadorPessoa));
            if (indice !== -1) {
                aniversarios[indice].consentimento = consentimento;
                aniversarios[indice].canalPreferido = canalPreferido;
                aniversarios[indice].diasAntecedencia = diasAntecedencia;
                aniversarios[indice].observacoesCelebracao = observacoes;
            }
            return resultado.preferencia;
        }

        async function configurarAlerta({ pessoaId, diasAntecedencia, responsaveis, horario, canais }) {
            const resultado = await requisitar('alertas.configurar', 'POST', {
                pessoaId,
                dias: diasAntecedencia,
                responsaveis,
                horario,
                canais,
                ator: getAtorAtivo()
            });
            await carregarHistorico();
            return resultado.aviso;
        }

        async function notificarResponsaveis({ pessoaId, responsaveis, mensagem }) {
            const resultado = await requisitar('avisos.notificar', 'POST', {
                pessoaId,
                responsaveis,
                mensagem,
                ator: getAtorAtivo()
            });
            await carregarHistorico();
            return resultado.avisos;
        }

        async function enviarMensagem({ pessoaId, mensagem, canal, automatica }) {
            const resultado = await requisitar('avisos.mensagem', 'POST', {
                pessoaId,
                mensagem,
                canal,
                automatica,
                ator: getAtorAtivo()
            });
            await carregarHistorico();
            return resultado.aviso;
        }

        function obterTemplateMensagem(identificadorPessoa) {
            return requisitar('notificacoes.template', 'GET', { pessoaId: identificadorPessoa });
        }

        function obterLinkWhatsApp(identificadorPessoa, mensagem = '') {
            return requisitar('notificacoes.whatsapp', 'POST', { pessoaId: identificadorPessoa, mensagem });
        }

        function obterLinkEmail(identificadorPessoa, assunto = '', mensagem = '') {
            return requisitar('notificacoes.email', 'POST', { pessoaId: identificadorPessoa, assunto, mensagem });
        }

        return {
            definirPreferenciasCelebracao,
            configurarAlerta,
            notificarResponsaveis,
            enviarMensagem,
            obterTemplateMensagem,
            obterLinkWhatsApp,
            obterLinkEmail
        };
    }
};
