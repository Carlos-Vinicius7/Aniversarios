<?php
namespace App\Models;

class Pessoa
{
    public function __construct(
        public int $id,
        public string $nome,
        public string $email,
        public string $telefone,
        public \DateTimeImmutable $nascimento,
        public int $pessoaTipoId,
        public string $cargo = '',
        public string $departamento = '',
        public string $gestorResponsavel = '',
        public bool $consentimento = true,
        public string $canalPreferido = 'WhatsApp',
        public int $diasAntecedencia = 3,
        public string $observacoesCelebracao = '',
        public ?string $grupoDescricao = null
    ) {}

    public function calcularIdade(): int
    {
        $hoje = new \DateTimeImmutable('today');
        $idade = (int)$hoje->format('Y') - (int)$this->nascimento->format('Y');
        $mesHoje = (int)$hoje->format('m');
        $diaHoje = (int)$hoje->format('d');
        $mesNasc = (int)$this->nascimento->format('m');
        $diaNasc = (int)$this->nascimento->format('d');

        if ($mesHoje < $mesNasc || ($mesHoje === $mesNasc && $diaHoje < $diaNasc)) {
            $idade--;
        }

        return max(0, $idade);
    }

    public function proximoAniversario(): \DateTimeImmutable
    {
        $hoje = new \DateTimeImmutable('today');
        $anoAtual = (int)$hoje->format('Y');
        $dia = (int)$this->nascimento->format('d');
        $mes = (int)$this->nascimento->format('m');

        if ($mes === 2 && $dia === 29 && !checkdate(2, 29, $anoAtual)) {
            $dia = 28;
        }

        $esteAno = new \DateTimeImmutable(sprintf('%04d-%02d-%02d', $anoAtual, $mes, $dia));
        if ($esteAno < $hoje) {
            $anoSeguinte = $anoAtual + 1;
            if ($mes === 2 && $dia === 29 && !checkdate(2, 29, $anoSeguinte)) {
                $dia = 28;
            }
            return new \DateTimeImmutable(sprintf('%04d-%02d-%02d', $anoSeguinte, $mes, $dia));
        }

        return $esteAno;
    }

    public function diasRestantes(): int
    {
        $hoje = new \DateTimeImmutable('today');
        $proximo = $this->proximoAniversario();
        return (int)$hoje->diff($proximo)->days;
    }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'nome' => $this->nome,
            'email' => $this->email,
            'telefone' => $this->telefone,
            'nascimento' => $this->nascimento->format('Y-m-d'),
            'dataNascimento' => $this->nascimento->format('Y-m-d'),
            'pessoaTipoId' => $this->pessoaTipoId,
            'grupo' => $this->grupoDescricao ?? $this->nomeDoTipoPadrao($this->pessoaTipoId),
            'cargo' => $this->cargo,
            'departamento' => $this->departamento,
            'equipe' => $this->departamento,
            'gestorResponsavel' => $this->gestorResponsavel,
            'consentimento' => $this->consentimento,
            'canalPreferido' => $this->canalPreferido,
            'diasAntecedencia' => $this->diasAntecedencia,
            'observacoesCelebracao' => $this->observacoesCelebracao,
            'idade' => $this->calcularIdade(),
            'diasRestantes' => $this->diasRestantes(),
        ];
    }

    private function nomeDoTipoPadrao(int $tipoId): string
    {
        return match ($tipoId) {
            1 => 'Colaborador',
            2 => 'Cliente',
            3 => 'Contato Externo',
            4 => 'Família',
            5 => 'Amigos',
            6 => 'Trabalho',
            default => 'Outros',
        };
    }
}
