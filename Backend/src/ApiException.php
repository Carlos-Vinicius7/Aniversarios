<?php
namespace App;

use RuntimeException;

class ApiException extends RuntimeException
{
    public function __construct(string $mensagemErro, public int $codigoStatus)
    {
        parent::__construct($mensagemErro);
    }
}
