document.addEventListener('DOMContentLoaded', () => {
    const mesesAbreviados = ['Jan', 'Fev', 'Mar', 'Abr', 'Mai', 'Jun', 'Jul', 'Ago', 'Set', 'Out', 'Nov', 'Dez'];
    let mesAtual = new Date().getMonth();
    let anoAtual = new Date().getFullYear();
    let celulaSelecionada = null;

    function renderizarCalendario() {
        const gradeCalendario = document.getElementById('cal-grid');
        const titulo = document.getElementById('cal-titulo');
        if (!gradeCalendario || !titulo) return;

        const cabecalhos = Array.from(gradeCalendario.querySelectorAll('.calendar-day-header'));
        gradeCalendario.replaceChildren(...cabecalhos);
        titulo.textContent = `${DadosAplicacao.MESES[mesAtual]} ${anoAtual}`;

        const primeiroDia = new Date(anoAtual, mesAtual, 1).getDay();
        const diasNoMes = new Date(anoAtual, mesAtual + 1, 0).getDate();
        const hoje = new Date();
        const aniversariosPorDia = {};
        DadosAplicacao.getAniversariosDoMes(mesAtual, anoAtual).forEach(aniversario => {
            if (!aniversariosPorDia[aniversario.dia]) aniversariosPorDia[aniversario.dia] = [];
            aniversariosPorDia[aniversario.dia].push(aniversario);
        });

        const notasPorDia = {};
        DadosAplicacao.getNotas().forEach(nota => {
            if (!nota.data) return;
            const [ano, mes, dia] = nota.data.split('-').map(Number);
            if (ano === anoAtual && mes - 1 === mesAtual) {
                if (!notasPorDia[dia]) notasPorDia[dia] = [];
                notasPorDia[dia].push(nota);
            }
        });

        for (let estadoVazio = 0; estadoVazio < primeiroDia; estadoVazio++) {
            const celula = document.createElement('div');
            celula.className = 'calendar-day empty';
            gradeCalendario.appendChild(celula);
        }

        for (let dia = 1; dia <= diasNoMes; dia++) {
            const celula = document.createElement('div');
            const ehHoje = dia === hoje.getDate() && mesAtual === hoje.getMonth() && anoAtual === hoje.getFullYear();
            celula.className = `calendar-day${ehHoje ? ' today' : ''}`;
            celula.dataset.date = `${anoAtual}-${String(mesAtual + 1).padStart(2, '0')}-${String(dia).padStart(2, '0')}`;
            celula.tabIndex = 0;
            celula.setAttribute('role', 'button');
            const aniversariosDoDia = aniversariosPorDia[dia] || [];
            const notasDoDia = notasPorDia[dia] || [];
            const resumoEventos = [
                ...aniversariosDoDia.map(aniversario => `aniversário de ${aniversario.nome}`),
                ...notasDoDia.map(nota => `nota: ${nota.titulo}`)
            ];
            const rotuloEventos = resumoEventos.length
                ? `, ${resumoEventos.join(', ')}`
                : ', sem eventos';
            celula.setAttribute('aria-label', `Ver detalhes de ${dia} de ${DadosAplicacao.MESES[mesAtual]} de ${anoAtual}${rotuloEventos}`);
            if (ehHoje) celula.setAttribute('aria-current', 'date');

            const numero = document.createElement('span');
            numero.className = 'calendar-day-number';
            numero.textContent = dia;
            celula.appendChild(numero);

            (aniversariosPorDia[dia] || []).forEach(aniversario => {
                const eventoCalendario = document.createElement('div');
                eventoCalendario.className = 'calendar-event';
                eventoCalendario.title = `${aniversario.nome} - ${aniversario.idade} anos`;
                eventoCalendario.textContent = `🎂 ${aniversario.nome.split(' ')[0]} (${aniversario.idade})`;
                celula.appendChild(eventoCalendario);
            });

            (notasPorDia[dia] || []).forEach(nota => {
                const eventoNota = document.createElement('div');
                eventoNota.className = 'calendar-event calendar-event-nota';
                eventoNota.title = nota.titulo;
                eventoNota.textContent = `📝 ${nota.titulo}`;
                celula.appendChild(eventoNota);
            });
            gradeCalendario.appendChild(celula);
        }

        const diasRestantes = (primeiroDia + diasNoMes) % 7;
        if (diasRestantes > 0) {
            for (let estadoVazio = 0; estadoVazio < 7 - diasRestantes; estadoVazio++) {
                const celula = document.createElement('div');
                celula.className = 'calendar-day empty';
                gradeCalendario.appendChild(celula);
            }
        }

        renderizarListaDoMes();
        renderizarResumo();
    }

    function mostrarDetalhesDoDia(dataISO) {
        const [ano, mes, dia] = dataISO.split('-').map(Number);
        const dataSelecionada = new Date(ano, mes - 1, dia);
        const painel = document.getElementById('cal-dia-detalhes');
        const titulo = document.getElementById('cal-dia-titulo');
        const aniversariosContainer = document.getElementById('cal-dia-aniversarios');
        const notasContainer = document.getElementById('cal-dia-notas');
        const estadoVazio = document.getElementById('cal-dia-vazio');
        const aniversarios = DadosAplicacao.getAniversariosDoMes(mes - 1, ano)
            .filter(aniversario => aniversario.dia === dia);
        const notas = DadosAplicacao.getNotasDoDia(dataISO);
        celulaSelecionada = document.querySelector(`.calendar-day[data-date="${dataISO}"]`);

        titulo.textContent = dataSelecionada.toLocaleDateString('pt-BR', {
            weekday: 'long', day: '2-digit', month: 'long', year: 'numeric'
        });
        aniversariosContainer.replaceChildren();
        notasContainer.replaceChildren();
        estadoVazio.hidden = aniversarios.length + notas.length > 0;

        aniversarios.forEach(aniversario => {
            const item = document.createElement('div');
            const nome = document.createElement('strong');
            const detalhes = document.createElement('p');
            item.className = 'border-bottom py-2';
            nome.textContent = aniversario.nome;
            detalhes.className = 'mb-0 text-muted small';
            detalhes.textContent = `${DadosAplicacao.formatarDataBR(aniversario.dataNascimento)} · ${aniversario.idade} anos · ${aniversario.grupo}`;
            item.append(nome, detalhes);
            aniversariosContainer.appendChild(item);
        });

        notas.forEach(nota => {
            const item = document.createElement('div');
            const tituloNota = document.createElement('strong');
            const conteudo = document.createElement('p');
            item.className = 'border-bottom py-2';
            tituloNota.textContent = nota.titulo;
            conteudo.className = 'mb-0 text-muted';
            conteudo.textContent = nota.conteudo;
            item.append(tituloNota, conteudo);
            notasContainer.appendChild(item);
        });

        painel.hidden = false;
        titulo.tabIndex = -1;
        titulo.focus({ preventScroll: true });
        painel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }

    function renderizarListaDoMes() {
        const elementoPai = document.getElementById('cal-lista-mes');
        const estadoVazio = document.getElementById('cal-lista-mes-vazio');
        const tituloMes = document.getElementById('cal-mes-titulo');
        if (!elementoPai || !estadoVazio || !tituloMes) return;

        tituloMes.textContent = `${DadosAplicacao.MESES[mesAtual]} ${anoAtual}`;
        elementoPai.replaceChildren();
        const aniversarios = DadosAplicacao.getAniversariosDoMes(mesAtual, anoAtual);
        estadoVazio.style.display = aniversarios.length ? 'none' : 'block';

        aniversarios.forEach(aniversario => {
            const item = document.createElement('div');
            const texto = document.createElement('p');
            const dataAtual = document.createElement('strong');
            const grupo = document.createElement('span');
            item.className = 'col-12 mb-2';
            item.style.cssText = 'padding: 12px; border-left: 3px solid var(--accent-purple); background: rgba(157, 78, 221, 0.08);';
            dataAtual.textContent = `${String(aniversario.dia).padStart(2, '0')} de ${DadosAplicacao.MESES[mesAtual]}`;
            texto.className = 'mb-1';
            texto.append(dataAtual);
            const nome = document.createElement('span');
            nome.textContent = `${aniversario.nome} - ${aniversario.idade} anos`;
            texto.append(document.createElement('br'), nome);
            grupo.className = 'badge';
            grupo.style.backgroundColor = 'var(--accent-purple)';
            grupo.textContent = aniversario.grupo;
            item.append(texto, grupo);
            elementoPai.appendChild(item);
        });
    }

    function renderizarResumo() {
        const elementoPai = document.getElementById('cal-resumo-meses');
        if (!elementoPai) return;

        const resumo = DadosAplicacao.getAniversariosPorMesResumo();
        elementoPai.replaceChildren();
        mesesAbreviados.forEach((mes, indice) => {
            const coluna = document.createElement('div');
            const item = document.createElement('div');
            const nome = document.createElement('div');
            const quantidadeTotal = document.createElement('div');
            const ehAtual = indice === mesAtual;
            coluna.className = 'col-md-3 col-4';
            item.className = 'text-center p-2 rounded-3';
            item.style.background = `rgba(157, 78, 221, ${ehAtual ? '0.15' : '0.06'})`;
            if (ehAtual) item.style.border = '1px solid rgba(157, 78, 221, 0.3)';
            nome.style.fontWeight = '600';
            nome.textContent = mes;
            quantidadeTotal.style.cssText = 'font-size: 1.2rem; font-weight: 700; color: var(--accent-purple);';
            quantidadeTotal.textContent = resumo[indice];
            item.append(nome, quantidadeTotal);
            coluna.appendChild(item);
            elementoPai.appendChild(coluna);
        });
    }

    document.addEventListener('app:fragment-loaded', eventoDisparado => {
        if (eventoDisparado.detail.path.endsWith('Calendario.html')) renderizarCalendario();
    });

    document.addEventListener('click', eventoDisparado => {
        const dia = eventoDisparado.target.closest('.calendar-day[data-date]');
        if (dia) {
            mostrarDetalhesDoDia(dia.dataset.date);
        } else if (eventoDisparado.target.closest('#cal-dia-fechar')) {
            document.getElementById('cal-dia-detalhes').hidden = true;
            celulaSelecionada?.focus();
            celulaSelecionada = null;
        } else if (eventoDisparado.target.closest('#cal-prev')) {
            document.getElementById('cal-dia-detalhes').hidden = true;
            celulaSelecionada = null;
            mesAtual--;
            if (mesAtual < 0) { mesAtual = 11; anoAtual--; }
            renderizarCalendario();
        } else if (eventoDisparado.target.closest('#cal-next')) {
            document.getElementById('cal-dia-detalhes').hidden = true;
            celulaSelecionada = null;
            mesAtual++;
            if (mesAtual > 11) { mesAtual = 0; anoAtual++; }
            renderizarCalendario();
        }
    });

    document.addEventListener('keydown', eventoDisparado => {
        if ((eventoDisparado.key === 'Enter' || eventoDisparado.key === ' ') && eventoDisparado.target.matches('.calendar-day[data-date]')) {
            eventoDisparado.preventDefault();
            mostrarDetalhesDoDia(eventoDisparado.target.dataset.date);
        }
    });
});