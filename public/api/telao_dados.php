<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config/database.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, max-age=0');

$pdo = getDB();
$instId = (int) ($_GET['instituicao_id'] ?? 1);
$categoria = (string) ($_GET['categoria'] ?? '');
$categoriasValidas = ['livros', 'materiais_tecnicos', 'eletronicos', 'vestuario', 'outros'];

$sql = "
    SELECT p.id, p.titulo, p.descricao, p.categoria, p.estado_conservacao,
           p.tipo_negociacao, p.valor, p.status, i.nome AS instituicao_nome
    FROM market_produtos p
    INNER JOIN instituicoes i ON i.id = p.instituicao_id
    WHERE p.instituicao_id = :inst_id AND p.status IN ('disponivel', 'negociando')
";
$params = [':inst_id' => $instId];

if (in_array($categoria, $categoriasValidas, true)) {
    $sql .= " AND p.categoria = :cat";
    $params[':cat'] = $categoria;
}

$sql .= " ORDER BY p.id DESC LIMIT 24";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$itens = $stmt->fetchAll();

$stmtStats = $pdo->prepare("
    SELECT
        SUM(CASE WHEN status IN ('disponivel', 'negociando') THEN 1 ELSE 0 END) AS ativos,
        SUM(CASE WHEN status = 'concluido' THEN 1 ELSE 0 END) AS reutilizados
    FROM market_produtos
    WHERE instituicao_id = :inst_id
");
$stmtStats->execute([':inst_id' => $instId]);
$stats = $stmtStats->fetch() ?: ['ativos' => 0, 'reutilizados' => 0];

echo json_encode([
    'atualizado_em' => date('H:i:s'),
    'stats' => [
        'ativos' => (int) ($stats['ativos'] ?? 0),
        'reutilizados' => (int) ($stats['reutilizados'] ?? 0),
    ],
    'produtos' => $itens,
], JSON_UNESCAPED_UNICODE);
