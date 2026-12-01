window.AppDataHistory = {
    criar({ requisitar, getHistorico, atualizarHistorico }) {
        async function carregarHistorico(filtros = {}) {
            const resultado = await requisitar('avisos.historico', 'GET', filtros);
            atualizarHistorico(resultado.historico || []);
            return getHistorico();
        }

        async function baixarICS() {
            const resultado = await requisitar('calendario.ics', 'GET');
            const blob = new Blob([resultado.conteudo], { type: 'text/calendar;charset=utf-8' });
            const linkNavegacao = document.createElement('a');
            linkNavegacao.href = URL.createObjectURL(blob);
            linkNavegacao.download = resultado.nomeArquivo || 'aniversarios.ics';
            document.body.appendChild(linkNavegacao);
            linkNavegacao.click();
            document.body.removeChild(linkNavegacao);
        }

        async function dispararRotinaAlertas() {
            const resultado = await requisitar('notificacoes.disparar-rotina', 'POST');
            await carregarHistorico();
            return resultado;
        }

        return { carregarHistorico, baixarICS, dispararRotinaAlertas };
    }
};
