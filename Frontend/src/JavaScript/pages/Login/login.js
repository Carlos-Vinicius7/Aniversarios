document.addEventListener('DOMContentLoaded', () => {
    const formularioLogin = document.querySelector('.formulario-login');
    const areaLogin = document.getElementById('login-container');
    const areaAlteracaoSenha = document.getElementById('alterar-senha-container');

    function mostrarAlteracaoSenha() {
        areaLogin.hidden = true;
        areaAlteracaoSenha.hidden = false;
        window.location.hash = 'alterar-senha';
    }

    if (formularioLogin) {
        formularioLogin.addEventListener('submit', async function(eventoEntrada) {
            eventoEntrada.preventDefault();
            const erro = document.getElementById('login-error');
            const botaoAtual = formularioLogin.querySelector('button[type="submit"]');
            erro.hidden = true;
            botaoAtual.disabled = true;
            try {
                const dadosFormulario = new FormData(formularioLogin);
                const resultado = await DadosAplicacao.entrar(dadosFormulario.get('email'), dadosFormulario.get('senha'));
                if (resultado.senhaAlteracaoPendente) {
                    mostrarAlteracaoSenha();
                } else {
                    window.location.replace('../App/app.html');
                }
            } catch (erroCapturado) {
                erro.textContent = erroCapturado.message;
                erro.hidden = false;
            } finally {
                botaoAtual.disabled = false;
            }
        });
    }

    const formularioAlterarSenha = document.querySelector('.formulario-alterar-senha');
    if (formularioAlterarSenha) {
        if (window.location.hash === '#alterar-senha') {
            DadosAplicacao.consultarSessao().then(resultado => {
                if (resultado.usuario.senhaAlteracaoPendente) {
                    mostrarAlteracaoSenha();
                } else {
                    window.location.replace('../App/app.html');
                }
            }).catch(erroCapturado => {
                if (erroCapturado.statusCode !== 401) {
                    const mensagem = document.getElementById('alterar-senha-error');
                    mensagem.textContent = erroCapturado.message;
                    mensagem.hidden = false;
                }
            });
        }

        formularioAlterarSenha.addEventListener('submit', async eventoDisparado => {
            eventoDisparado.preventDefault();
            const erro = document.getElementById('alterar-senha-error');
            const botaoAtual = formularioAlterarSenha.querySelector('button[type="submit"]');
            erro.hidden = true;
            botaoAtual.disabled = true;
            try {
                const dadosFormulario = new FormData(formularioAlterarSenha);
                await DadosAplicacao.alterarSenha(
                    dadosFormulario.get('senhaAtual'),
                    dadosFormulario.get('novaSenha'),
                    dadosFormulario.get('confirmacao')
                );
                window.location.replace('../App/app.html');
            } catch (erroCapturado) {
                erro.textContent = erroCapturado.message;
                erro.hidden = false;
            } finally {
                botaoAtual.disabled = false;
            }
        });
    }
});
