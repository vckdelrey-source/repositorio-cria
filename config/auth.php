<?php
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

function usuarioAtual(): ?array
{
    return $_SESSION['usuario'] ?? null;
}

function exigirLogin(): array
{
    $user = usuarioAtual();
    if (!$user) {
        header('Location: /index.php');
        exit;
    }
    return $user;
}

function exigirPerfil(array $perfisPermitidos): array
{
    $user = exigirLogin();
    if (!in_array($user['perfil'],$perfisPermitidos, true)) {
        http_response_code(403);
        echo 'Acesso restrito ao perfil autorizado.';
        exit;
    }
    return $user;
}

function e(string $valor): string
{
    return htmlspecialchars($valor, ENT_QUOTES, 'UTF-8');
}
