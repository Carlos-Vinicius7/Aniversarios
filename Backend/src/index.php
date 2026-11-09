<?php
require_once __DIR__ . '/../autoload.php';

use App\ApiException;
use App\Controller\ApiController;

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$protocoloSeguro = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
session_name('agenda_aniversarios');
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'secure' => $protocoloSeguro,
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

try {
    $corpoBruto = file_get_contents('php://input');
    $dadosRequisicao = $corpoBruto === '' ? [] : json_decode($corpoBruto, true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($dadosRequisicao)) {
        throw new ApiException('O corpo da requisição deve ser um objeto JSON.', 400);
    }

    $controladorApi = new ApiController();
    $resultado = $controladorApi->dispatch(
        (string) ($_GET['rota'] ?? ''),
        strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')),
        $dadosRequisicao
    );
    echo json_encode($resultado, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
} catch (JsonException $erro) {
    http_response_code(400);
    echo json_encode(['erro' => 'JSON inválido.'], JSON_UNESCAPED_UNICODE);
} catch (ApiException $erro) {
    http_response_code($erro->codigoStatus);
    echo json_encode(['erro' => $erro->getMessage()], JSON_UNESCAPED_UNICODE);
} catch (Throwable $erro) {
    error_log((string) $erro);
    http_response_code(500);
    echo json_encode(['erro' => 'Erro interno ao acessar o banco de dados.'], JSON_UNESCAPED_UNICODE);
}
