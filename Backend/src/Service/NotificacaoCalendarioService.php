<?php
namespace App\Service;

use App\Models\Pessoa;
use App\Models\Ator;
use App\Repository\PessoaRepositoryInterface;

class NotificacaoCalendarioService
{
    public function __construct(
        private PessoaRepositoryInterface $pessoaRepo,
        private ?AvisoService $avisoService = null
    ) {}

    /**
     * Gera link direto para o WhatsApp Web / App com mensagem pré-formatada
     */
    public function gerarLinkWhatsApp(string $telefone, string $mensagem): string
    {
        $digitos = preg_replace('/\D+/', '', $telefone);
        if (strlen($digitos) === 10 || strlen($digitos) === 11) {
            $digitos = '55' . $digitos; // adiciona DDI Brasil se não houver
        }
        $textoCodificado = rawurlencode($mensagem);
        return "https://wa.me/{$digitos}?text={$textoCodificado}";
    }

    /**
     * Gera link de e-mail (mailto) com assunto e corpo prontos
     */
    public function gerarLinkEmail(string $email, string $assunto, string $corpo): string
    {
        $assuntoCod = rawurlencode($assunto);
        $corpoCod = rawurlencode($corpo);
        return "mailto:{$email}?subject={$assuntoCod}&body={$corpoCod}";
    }

    /**
     * Gera templates de mensagem personalizados de acordo com o perfil
     */
    public function gerarTemplateMensagem(Pessoa $pessoa, string $estilo = 'padrao'): string
    {
        $primeiroNome = explode(' ', trim($pessoa->nome))[0];
        $idade = $pessoa->calcularIdade();

        if ($pessoa->pessoaTipoId === 2) { // Cliente
            return "Olá, {$primeiroNome}! 🎉\n\nNossa equipe deseja a você um Feliz Aniversário! Que seu novo ciclo seja repleto de realizações, saúde e sucesso. É uma honra ter você como nosso cliente!\n\nUm forte abraço!";
        }

        if ($pessoa->cargo !== '') { // Colaborador corporativo
            return "Parabéns, {$primeiroNome}! 🎂🥳\n\nDesejamos a você um dia muito especial repleto de alegria. Agradecemos imensamente pela sua dedicação e contribuição na equipe de {$pessoa->departamento} como {$pessoa->cargo}.\n\nQue este novo ano traga muitas conquistas!";
        }

        return "Feliz aniversário, {$primeiroNome}! 🎈✨\n\nParabéns pelos seus {$idade} anos! Desejo muitas felicidades, paz, saúde e muito sucesso!";
    }

    /**
     * Gera arquivo padrão iCalendar (.ics) RFC 5545 com recorrência anual (RRULE:FREQ=YEARLY)
     */
    public function gerarExportacaoICS(?array $pessoas = null, string $nomeAgenda = 'Aniversários'): string
    {
        $lista = $pessoas ?? $this->pessoaRepo->all();
        $ics = [];
        $ics[] = "BEGIN:VCALENDAR";
        $ics[] = "VERSION:2.0";
        $ics[] = "PRODID:-//Sistema de Controle de Aniversarios//PT-BR";
        $ics[] = "CALSCALE:GREGORIAN";
        $ics[] = "METHOD:PUBLISH";
        $ics[] = "X-WR-CALNAME:" . $nomeAgenda;
        $ics[] = "X-WR-TIMEZONE:America/Sao_Paulo";

        $agora = gmdate('Ymd\THis\Z');

        foreach ($lista as $pessoa) {
            $dia = (int)$pessoa->nascimento->format('d');
            $mes = (int)$pessoa->nascimento->format('m');
            $ano = (int)$pessoa->nascimento->format('Y');

            $identificadorUnico = "aniv-" . $pessoa->id . "@sistemadeaniversarios.local";
            $dataHoraInicio = sprintf('%04d%02d%02d', $ano, $mes, $dia);

            $resumoEvento = "🎂 Aniversário de " . $pessoa->nome;
            $descricao = "Aniversário anual de " . $pessoa->nome;
            if ($pessoa->departamento !== '') {
                $descricao .= " (Equipe: " . $pessoa->departamento . ")";
            }

            $ics[] = "BEGIN:VEVENT";
            $ics[] = "UID:{$identificadorUnico}";
            $ics[] = "DTSTAMP:{$agora}";
            $ics[] = "DTSTART;VALUE=DATE:{$dataHoraInicio}";
            $ics[] = "RRULE:FREQ=YEARLY";
            $ics[] = "SUMMARY:{$resumoEvento}";
            $ics[] = "DESCRIPTION:{$descricao}";
            $ics[] = "TRANSP:TRANSPARENT";
            $ics[] = "END:VEVENT";
        }

        $ics[] = "END:VCALENDAR";
        return implode("\r\n", $ics);
    }

    /**
     * Executa a rotina automática de alertas (Serviço de Notificações / Calendário)
     */
    public function executarRotinaAlertasDiarios(): array
    {
        $todas = $this->pessoaRepo->all();
        $notificadas = [];

        foreach ($todas as $elementoAtual) {
            $dias = $elementoAtual->diasRestantes();

            // Dispara se for no dia (0 dias) ou no dia configurado de antecedência
            if ($dias === 0 || $dias === $elementoAtual->diasAntecedencia) {
                if ($this->avisoService) {
                    $responsaveis = ['RH'];
                    if ($elementoAtual->gestorResponsavel !== '') {
                        $responsaveis[] = $elementoAtual->gestorResponsavel;
                    } else {
                        $responsaveis[] = 'Gestor da Equipe';
                    }

                    $avisos = $this->avisoService->notificarResponsaveis(
                        pessoaId: $elementoAtual->id,
                        responsaveis: $responsaveis,
                        ator: Ator::SERVICO_NOTIFICACAO
                    );

                    $notificadas[] = [
                        'pessoaId' => $elementoAtual->id,
                        'nome' => $elementoAtual->nome,
                        'diasRestantes' => $dias,
                        'avisosGerados' => count($avisos),
                    ];
                }
            }
        }

        return [
            'status' => 'sucesso',
            'totalProcessados' => count($todas),
            'totalAlertasDisparados' => count($notificadas),
            'detalhes' => $notificadas,
        ];
    }
}

