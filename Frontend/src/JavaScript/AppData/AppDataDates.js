window.AppDataDates = (() => {
    const MESES = [
        'Janeiro', 'Fevereiro', 'Março', 'Abril', 'Maio', 'Junho',
        'Julho', 'Agosto', 'Setembro', 'Outubro', 'Novembro', 'Dezembro'
    ];

    function parseDataNascimento(dataISO) {
        const [ano, mes, dia] = dataISO.split('-').map(Number);
        return new Date(ano, mes - 1, dia);
    }

    function calcularIdade(dataNascimento) {
        const hoje = new Date();
        const nascimento = parseDataNascimento(dataNascimento);
        let idade = hoje.getFullYear() - nascimento.getFullYear();
        if (hoje.getMonth() < nascimento.getMonth()
            || (hoje.getMonth() === nascimento.getMonth() && hoje.getDate() < nascimento.getDate())) {
            idade--;
        }
        return Math.max(0, idade);
    }

    function calcularDiasRestantes(dataNascimento) {
        const hoje = new Date();
        hoje.setHours(0, 0, 0, 0);
        const nascimento = parseDataNascimento(dataNascimento);
        let proximoAniversario = new Date(hoje.getFullYear(), nascimento.getMonth(), nascimento.getDate());
        if (proximoAniversario < hoje) {
            proximoAniversario = new Date(hoje.getFullYear() + 1, nascimento.getMonth(), nascimento.getDate());
        }
        return Math.ceil((proximoAniversario - hoje) / (1000 * 60 * 60 * 24));
    }

    function formatarDataBR(dataISO) {
        if (!dataISO) return '';
        const [ano, mes, dia] = dataISO.split('-');
        return `${dia}/${mes}/${ano}`;
    }

    function formatarDataExtenso(dataISO) {
        if (!dataISO) return '';
        const [ano, mes, dia] = dataISO.split('-');
        return `${String(Number(dia)).padStart(2, '0')} de ${MESES[Number(mes) - 1]}`;
    }

    function tempoAtras(dataISO) {
        if (!dataISO) return '';
        const instante = dataISO.includes(' ') ? dataISO.replace(' ', 'T') : dataISO;
        const diferencaMinutos = Math.floor((Date.now() - new Date(instante).getTime()) / 60000);
        if (diferencaMinutos < 1) return 'Agora mesmo';
        if (diferencaMinutos < 60) return `Há ${diferencaMinutos} min`;
        const diferencaHoras = Math.floor(diferencaMinutos / 60);
        if (diferencaHoras < 24) return `Há ${diferencaHoras}h`;
        const diferencaDias = Math.floor(diferencaHoras / 24);
        if (diferencaDias === 1) return 'Ontem';
        return `Há ${diferencaDias} dias`;
    }

    return {
        MESES,
        parseDataNascimento,
        calcularIdade,
        calcularDiasRestantes,
        formatarDataBR,
        formatarDataExtenso,
        tempoAtras
    };
})();
