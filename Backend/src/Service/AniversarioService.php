<?php
namespace App\Service;

use App\Models\Pessoa;
use App\Models\Ator;
use App\Repository\PessoaRepositoryInterface;
use DateTimeImmutable;

class AniversarioService
{
    public function __construct(private PessoaRepositoryInterface $repositorio) {}

    /**
     * Caso de Uso 5: Acompanhar Próximos Aniversários
     * Painel por período ou equipe
     * Atores: Gestor(a), RH, Colaborador, Admin
     */
    public function proximosAniversarios(
        int $dias = 30,
        ?string $equipe = null,
        ?int $mes = null,
        ?int $pessoaTipoId = null,
        string $ator = Ator::GESTOR
    ): array {
        $todas = $this->repositorio->all();

        $filtradas = array_filter($todas, function (Pessoa $elementoAtual) use ($dias, $equipe, $mes, $pessoaTipoId) {
            // Filtro por equipe/departamento (essencial para Gestor / Dono da Conta)
            if ($equipe !== null && $equipe !== '') {
                if (strtolower($elementoAtual->departamento) !== strtolower($equipe)) {
                    return false;
                }
            }

            // Filtro por tipo de pessoa (Colaborador vs Cliente)
            if ($pessoaTipoId !== null && $pessoaTipoId > 0) {
                if ($elementoAtual->pessoaTipoId !== $pessoaTipoId) {
                    return false;
                }
            }

            // Filtro por mês
            if ($mes !== null && $mes > 0) {
                if ((int)$elementoAtual->nascimento->format('m') !== $mes) {
                    return false;
                }
            }

            // Verifica se está dentro do período de dias solicitado
            return $elementoAtual->diasRestantes() <= $dias;
        });

        // Ordena pelos dias restantes (do mais próximo para o mais distante)
        usort($filtradas, fn(Pessoa $itemA, Pessoa $itemB) => $itemA->diasRestantes() <=> $itemB->diasRestantes());

        return array_values($filtradas);
    }

    /**
     * Aniversariantes de um mês específico
     */
    public function aniversariosDoMes(int $mes, ?string $equipe = null): array
    {
        $todas = $this->repositorio->all();
        $filtradas = array_filter($todas, function (Pessoa $elementoAtual) use ($mes, $equipe) {
            if ($equipe !== null && $equipe !== '') {
                if (strtolower($elementoAtual->departamento) !== strtolower($equipe)) {
                    return false;
                }
            }
            return (int)$elementoAtual->nascimento->format('m') === $mes;
        });

        usort($filtradas, function (Pessoa $itemA, Pessoa $itemB) {
            return (int)$itemA->nascimento->format('d') <=> (int)$itemB->nascimento->format('d');
        });

        return array_values($filtradas);
    }

    /**
     * Resumo anual dos 12 meses
     */
    public function resumoPorMes(?string $equipe = null): array
    {
        $resumo = array_fill(0, 12, 0);
        $todas = $this->repositorio->all();

        foreach ($todas as $elementoAtual) {
            if ($equipe !== null && $equipe !== '') {
                if (strtolower($elementoAtual->departamento) !== strtolower($equipe)) {
                    continue;
                }
            }
            $indiceMes = (int)$elementoAtual->nascimento->format('m') - 1;
            if ($indiceMes >= 0 && $indiceMes < 12) {
                $resumo[$indiceMes]++;
            }
        }

        return $resumo;
    }

    /**
     * Estatísticas gerais para o Dashboard
     */
    public function estatisticas(?string $equipe = null): array
    {
        $todas = $this->repositorio->all();
        if ($equipe !== null && $equipe !== '') {
            $todas = array_filter($todas, fn(Pessoa $elementoAtual) => strtolower($elementoAtual->departamento) === strtolower($equipe));
        }

        $estaSemana = 0;
        $hoje = 0;
        $equipes = [];

        foreach ($todas as $elementoAtual) {
            $dias = $elementoAtual->diasRestantes();
            if ($dias === 0) {
                $hoje++;
            }
            if ($dias <= 7) {
                $estaSemana++;
            }
            if ($elementoAtual->departamento !== '') {
                $equipes[$elementoAtual->departamento] = true;
            }
        }

        return [
            'total' => count($todas),
            'hoje' => $hoje,
            'estaSemana' => $estaSemana,
            'totalEquipes' => count($equipes),
            'equipes' => array_keys($equipes),
        ];
    }
}
