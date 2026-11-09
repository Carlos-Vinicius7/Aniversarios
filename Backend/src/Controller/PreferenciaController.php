<?php
namespace App\Controller;

use App\Service\PreferenciaService;

class PreferenciaController
{
    public function __construct(private PreferenciaService $servico) {}

    public function definir(array $dados): array
    {
        $pessoaId = (int)($dados['pessoaId'] ?? $dados['id'] ?? 0);
        $consentimento = isset($dados['consentimento']) ? (bool)$dados['consentimento'] : true;
        $canal = (string)($dados['canal'] ?? $dados['canalPreferido'] ?? 'WhatsApp');
        $dias = (int)($dados['dias'] ?? $dados['diasAntecedencia'] ?? 3);
        $obs = (string)($dados['observacoes'] ?? '');

        $pref = $this->servico->definir($pessoaId, $consentimento, $canal, $dias, $obs);
        return [
            'status' => 'salvo',
            'preferencia' => $pref->toArray(),
        ];
    }

    public function obter(array $consulta): array
    {
        $pessoaId = (int)($consulta['pessoaId'] ?? $consulta['id'] ?? 0);
        $pref = $this->servico->obter($pessoaId);
        return [
            'status' => $pref ? 'encontrado' : 'não encontrado',
            'preferencia' => $pref?->toArray(),
        ];
    }
}
