<?php
namespace App\Controller;

use App\Service\AniversarioService;

class AniversarioController
{
    public function __construct(private AniversarioService $servico) {}

    public function proximos(array $consulta = []): array
    {
        $dias = isset($consulta['dias']) ? (int)$consulta['dias'] : 30;
        $equipe = $consulta['equipe'] ?? $consulta['departamento'] ?? null;
        $mes = isset($consulta['mes']) && $consulta['mes'] !== '' ? (int)$consulta['mes'] : null;
        $tipoId = isset($consulta['tipoId']) && $consulta['tipoId'] !== '' ? (int)$consulta['tipoId'] : null;

        $proximos = $this->servico->proximosAniversarios($dias, $equipe, $mes, $tipoId);
        return array_map(fn($elementoAtual) => $elementoAtual->toArray(), array_values($proximos));
    }

    public function doMes(array $consulta): array
    {
        $mes = (int)($consulta['mes'] ?? date('n'));
        $equipe = $consulta['equipe'] ?? null;
        $lista = $this->servico->aniversariosDoMes($mes, $equipe);
        return array_map(fn($elementoAtual) => $elementoAtual->toArray(), array_values($lista));
    }

    public function resumo(array $consulta = []): array
    {
        $equipe = $consulta['equipe'] ?? null;
        return $this->servico->resumoPorMes($equipe);
    }

    public function estatisticas(array $consulta = []): array
    {
        $equipe = $consulta['equipe'] ?? null;
        return $this->servico->estatisticas($equipe);
    }
}
