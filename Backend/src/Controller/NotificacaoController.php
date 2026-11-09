<?php
namespace App\Controller;

use App\Service\NotificacaoCalendarioService;
use App\Service\PessoaService;

class NotificacaoController
{
    public function __construct(
        private NotificacaoCalendarioService $servico,
        private ?PessoaService $pessoaService = null
    ) {}

    public function whatsapp(array $dados): array
    {
        $pessoaId = (int)($dados['pessoaId'] ?? $dados['id'] ?? 0);
        $telefone = (string)($dados['telefone'] ?? '');
        $mensagem = (string)($dados['mensagem'] ?? '');

        if ($pessoaId > 0 && ($telefone === '' || $mensagem === '') && $this->pessoaService) {
            $pessoa = $this->pessoaService->obter($pessoaId);
            if ($pessoa) {
                $telefone = $telefone !== '' ? $telefone : $pessoa->telefone;
                $mensagem = $mensagem !== '' ? $mensagem : $this->servico->gerarTemplateMensagem($pessoa);
            }
        }

        $link = $this->servico->gerarLinkWhatsApp($telefone, $mensagem);
        return [
            'status' => 'sucesso',
            'telefone' => $telefone,
            'mensagem' => $mensagem,
            'link' => $link,
        ];
    }

    public function email(array $dados): array
    {
        $pessoaId = (int)($dados['pessoaId'] ?? $dados['id'] ?? 0);
        $email = (string)($dados['email'] ?? '');
        $assunto = (string)($dados['assunto'] ?? 'Feliz Aniversário! 🎉');
        $corpo = (string)($dados['mensagem'] ?? $dados['corpo'] ?? '');

        if ($pessoaId > 0 && ($email === '' || $corpo === '') && $this->pessoaService) {
            $pessoa = $this->pessoaService->obter($pessoaId);
            if ($pessoa) {
                $email = $email !== '' ? $email : $pessoa->email;
                $corpo = $corpo !== '' ? $corpo : $this->servico->gerarTemplateMensagem($pessoa);
            }
        }

        $link = $this->servico->gerarLinkEmail($email, $assunto, $corpo);
        return [
            'status' => 'sucesso',
            'email' => $email,
            'assunto' => $assunto,
            'mensagem' => $corpo,
            'link' => $link,
        ];
    }

    public function template(array $consulta): array
    {
        $pessoaId = (int)($consulta['pessoaId'] ?? $consulta['id'] ?? 0);
        if ($pessoaId > 0 && $this->pessoaService) {
            $pessoa = $this->pessoaService->obter($pessoaId);
            if ($pessoa) {
                $mensagem = $this->servico->gerarTemplateMensagem($pessoa);
                return [
                    'status' => 'sucesso',
                    'mensagem' => $mensagem,
                    'pessoa' => $pessoa->toArray(),
                ];
            }
        }
        return ['status' => 'erro', 'mensagem' => 'Pessoa não encontrada'];
    }

    public function exportarICS(array $consulta = []): array
    {
        $pessoas = null;
        if (isset($consulta['equipe']) && $consulta['equipe'] !== '' && $this->pessoaService) {
            $pessoas = $this->pessoaService->buscarFiltrar(equipe: (string) $consulta['equipe']);
        }
        $conteudoIcs = $this->servico->gerarExportacaoICS($pessoas);
        return [
            'status' => 'sucesso',
            'nomeArquivo' => 'aniversarios.ics',
            'conteudo' => $conteudoIcs,
        ];
    }

    public function rotinaAlertas(): array
    {
        return $this->servico->executarRotinaAlertasDiarios();
    }
}
