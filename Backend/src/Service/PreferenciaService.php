<?php
namespace App\Service;

use App\Models\PreferenciaCelebracao;
use App\Models\Ator;
use App\Repository\PessoaRepositoryInterface;

class PreferenciaService
{
    private array $preferenciasMemoria = [];

    public function __construct(private ?PessoaRepositoryInterface $pessoaRepo = null) {}

    /**
     * Caso de Uso 3: Definir Preferências de Celebração
     * Consentimento e canais de contato
     * Atores: Colaborador(a), RH, Admin
     */
    public function definir(
        int $pessoaId,
        bool $consentimento,
        string $canal = 'WhatsApp',
        int $diasAntecedencia = 3,
        string $observacoes = '',
        string $ator = Ator::COLABORADOR
    ): PreferenciaCelebracao {
        $pref = new PreferenciaCelebracao(
            pessoaId: $pessoaId,
            consentimento: $consentimento,
            canalPreferido: $canal,
            diasAntecedencia: $diasAntecedencia,
            observacoes: $observacoes
        );
        $this->preferenciasMemoria[$pessoaId] = $pref;

        // Se houver repositório de pessoas, atualiza diretamente a entidade
        if ($this->pessoaRepo) {
            $pessoa = $this->pessoaRepo->find($pessoaId);
            if ($pessoa) {
                $pessoa->consentimento = $consentimento;
                $pessoa->canalPreferido = $canal;
                $pessoa->diasAntecedencia = $diasAntecedencia;
                $pessoa->observacoesCelebracao = $observacoes;
                $this->pessoaRepo->save($pessoa);
            }
        }

        return $pref;
    }

    public function obter(int $pessoaId): ?PreferenciaCelebracao
    {
        if (isset($this->preferenciasMemoria[$pessoaId])) {
            return $this->preferenciasMemoria[$pessoaId];
        }

        if ($this->pessoaRepo) {
            $pessoa = $this->pessoaRepo->find($pessoaId);
            if ($pessoa) {
                return new PreferenciaCelebracao(
                    pessoaId: $pessoa->id,
                    consentimento: $pessoa->consentimento,
                    canalPreferido: $pessoa->canalPreferido,
                    diasAntecedencia: $pessoa->diasAntecedencia,
                    observacoes: $pessoa->observacoesCelebracao
                );
            }
        }

        return null;
    }
}
