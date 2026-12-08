<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../../config/database.php';

$TOKEN_SENSOR = 'cria_porta_2026';

try {
    $pdo = getDB();
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['erro' => 'Erro ao conectar ao banco: ' . $e->getMessage()]);
    exit;
}

$metodo = $_SERVER['REQUEST_METHOD'];

if ($metodo === 'POST' || isset($_GET['estado'])) {
    $token = $_REQUEST['token'] ?? '';
    $estado = strtolower(trim($_REQUEST['estado'] ?? ''));

    if ($token !== $TOKEN_SENSOR) {
        http_response_code(403);
        echo json_encode(['erro' => 'Token do sensor invalido']);
        exit;
    }

    if (!in_array($estado, ['livre', 'ocupado'], true)) {
        http_response_code(400);
        echo json_encode(['erro' => 'Estado deve ser livre ou ocupado']);
        exit;
    }

    $origem = $_REQUEST['origem'] ?? 'sensor_porta';
    $stmt = $pdo->prepare("UPDATE status_sala_psicologia SET status_porta = :estado, origem = :origem WHERE id = 1");
    $stmt->execute([':estado' => $estado, ':origem' => $origem]);
}

$stmt = $pdo->query("SELECT sala, status_porta, origem, DATE_FORMAT(atualizado_em, '%d/%m/%Y %H:%i:%s') AS atualizado_em FROM status_sala_psicologia WHERE id = 1");
$dados = $stmt->fetch(PDO::FETCH_ASSOC);

echo json_encode($dados ?: [
    'sala' => 'Sala da Psicologia Escolar',
    'status_porta' => 'livre',
    'origem' => 'padrao',
    'atualizado_em' => date('d/m/Y H:i:s')
]);
