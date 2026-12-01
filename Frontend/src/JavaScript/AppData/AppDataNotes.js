window.AppDataNotes = {
    criar({ requisitar, normalizarNota, getNotas, atualizarNotas }) {
        function getNotasDoDia(dataISO) {
            return getNotas().filter(nota => nota.data === dataISO);
        }

        async function adicionarNota(dadosFormulario) {
            const resultado = await requisitar('notas.criar', 'POST', dadosFormulario);
            const nota = normalizarNota(resultado.nota);
            getNotas().unshift(nota);
            return nota;
        }

        async function atualizarNota(id, dadosFormulario) {
            const resultado = await requisitar('notas.editar', 'PUT', { ...dadosFormulario, id });
            const atualizada = normalizarNota(resultado.nota);
            atualizarNotas(getNotas().map(nota => nota.id === String(id) ? atualizada : nota));
            return atualizada;
        }

        async function removerNota(id) {
            await requisitar('notas.excluir', 'DELETE', { id });
            atualizarNotas(getNotas().filter(nota => nota.id !== String(id)));
        }

        return {
            getNotas,
            getNotasDoDia,
            adicionarNota,
            atualizarNota,
            removerNota
        };
    }
};
