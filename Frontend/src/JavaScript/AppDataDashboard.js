window.AppDataDashboard = {
    criar({
        getAniversarios,
        getNotas,
        getAcoes,
        parseDataNascimento,
        calcularIdade,
        calcularDiasRestantes
    }) {
        function getProximosAniversarios(limite = null, equipe = null, periodoDias = 30) {
            let lista = getAniversarios().map(item => ({
                ...item,
                diasRestantes: calcularDiasRestantes(item.dataNascimento),
                idade: calcularIdade(item.dataNascimento)
            }));

            if (equipe) {
                lista = lista.filter(item => item.departamento.toLowerCase() === equipe.toLowerCase());
            }
            if (periodoDias) {
                lista = lista.filter(item => item.diasRestantes <= periodoDias);
            }
            lista.sort((itemA, itemB) => itemA.diasRestantes - itemB.diasRestantes);
            return limite ? lista.slice(0, limite) : lista;
        }

        function getAniversariosDoMes(mes, ano = null, equipe = null) {
            let lista = getAniversarios()
                .filter(item => parseDataNascimento(item.dataNascimento).getMonth() === mes);
            if (equipe) {
                lista = lista.filter(item => item.departamento.toLowerCase() === equipe.toLowerCase());
            }
            return lista.map(item => ({
                ...item,
                idade: calcularIdade(item.dataNascimento),
                dia: parseDataNascimento(item.dataNascimento).getDate()
            })).sort((itemA, itemB) => itemA.dia - itemB.dia);
        }

        function getAniversariosPorMesResumo(equipe = null) {
            const resumo = new Array(12).fill(0);
            getAniversarios().forEach(item => {
                if (equipe && item.departamento.toLowerCase() !== equipe.toLowerCase()) return;
                resumo[parseDataNascimento(item.dataNascimento).getMonth()]++;
            });
            return resumo;
        }

        function getEstatisticas(equipe = null) {
            let lista = getAniversarios();
            if (equipe) {
                lista = lista.filter(item => item.departamento.toLowerCase() === equipe.toLowerCase());
            }

            let quantidadeHoje = 0;
            let quantidadeSemana = 0;
            lista.forEach(item => {
                const dias = calcularDiasRestantes(item.dataNascimento);
                if (dias === 0) quantidadeHoje++;
                if (dias <= 7) quantidadeSemana++;
            });

            const aniversarios = getAniversarios();
            const departamentos = Array.from(new Set(aniversarios.map(item => item.departamento).filter(Boolean)));
            return {
                total: lista.length,
                hoje: quantidadeHoje,
                estaSemana: quantidadeSemana,
                notas: getNotas().length,
                acoes: getAcoes().length,
                acoesConcluidas: getAcoes().filter(acao => acao.status === 'Concluída').length,
                grupos: new Set(aniversarios.map(item => item.grupo)).size,
                departamentos
            };
        }

        return {
            getProximosAniversarios,
            getAniversariosDoMes,
            getAniversariosPorMesResumo,
            getEstatisticas
        };
    }
};
