<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/auth.php';

$usuario = exigirLogin();
$pdo = getDB();

$perfil = (string) ($usuario['perfil'] ?? 'educando');
$nome = (string) ($usuario['nome'] ?? '');
$email = (string) ($usuario['email_institucional'] ?? '');
$instituicaoId = (int) ($usuario['instituicao_id'] ?? 0);
$usuarioId = (int) ($usuario['id'] ?? 0);
$instituicaoNome = (string) ($usuario['instituicao_nome'] ?? '');

$rotuloPerfil = $perfil === 'gestao' ? 'Gestão' : 'Educando';

$storageDir = __DIR__ . '/../storage';
if (!is_dir($storageDir)) {
    @mkdir($storageDir, 0775, true);
}
$avisosFile = $storageDir . '/absorventes_avisos.json';
$exigenciasFile = $storageDir . '/absorventes_exigencias.json';

function lerJsonSeguro(string $file): array {
    if (!is_file($file)) {
        return [];
    }
    $data = json_decode((string) file_get_contents($file), true);
    return is_array($data) ? $data : [];
}

function salvarJsonSeguro(string $file, array $data): void {
    file_put_contents($file, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
}

function exigenciasPadrao(): array {
    return [
        [
            'requisito' => 'Vínculo estudantil ativo',
            'descricao' => 'Estar regularmente matriculada(o) na instituição com login institucional válido.',
            'obrigatorio' => 'Obrigatório',
            'validacao' => 'Automática pelo sistema',
        ],
        [
            'requisito' => 'Limite por retirada',
            'descricao' => 'Até 5 unidades por solicitação, respeitando a disponibilidade do estoque da unidade.',
            'obrigatorio' => 'Obrigatório',
            'validacao' => 'Por solicitação',
        ],
        [
            'requisito' => 'Retirada presencial no ponto indicado',
            'descricao' => 'Apresentar apenas o código discreto da solicitação no local específico de entrega, sem exposição em sala.',
            'obrigatorio' => 'Obrigatório',
            'validacao' => 'No ponto de retirada',
        ],
        [
            'requisito' => 'Intervalo entre solicitações',
            'descricao' => 'Priorização de novas retiradas conforme necessidade individual e reposição mensal da escola.',
            'obrigatorio' => 'Obrigatório',
            'validacao' => 'Acompanhamento interno',
        ],
        [
            'requisito' => 'Observação discreta',
            'descricao' => 'Campo opcional para registrar alguma necessidade específica antes da retirada presencial.',
            'obrigatorio' => 'Opcional',
            'validacao' => 'No formulário',
        ],
    ];
}

// Garante linha inicial de estoque para a instituição
try {
    if ($instituicaoId > 0) {
        $stCheck = $pdo->prepare("SELECT id FROM estoque_absorventes WHERE instituicao_id = :inst LIMIT 1");
        $stCheck->execute([':inst' => $instituicaoId]);
        if ($stCheck->fetch() === false) {
            $stInit = $pdo->prepare("INSERT INTO estoque_absorventes (instituicao_id, quantidade_disponivel) VALUES (:inst, 0)");
            $stInit->execute([':inst' => $instituicaoId]);
        }
    }
} catch (Throwable $e) {
    // Fallback silencioso
}

$mensagem = '';
$tipoMensagem = '';
$ultimoProtocolo = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $acao = (string) ($_POST['acao'] ?? '');

    if ($acao === 'registrar_retirada') {
        $qtdSolicitada = max(1, min(5, (int) ($_POST['quantidade'] ?? 1)));
        $observacaoFinal = trim((string) ($_POST['observacao'] ?? ''));

        try {
            $pdo->beginTransaction();

            $stEst = $pdo->prepare("SELECT id, quantidade_disponivel FROM estoque_absorventes WHERE instituicao_id = :inst LIMIT 1");
            $stEst->execute([':inst' => $instituicaoId]);
            $rowEst = $stEst->fetch();

            $disponivel = $rowEst !== false ? (int) ($rowEst['quantidade_disponivel'] ?? 0) : 0;

            if ($disponivel < $qtdSolicitada) {
                $pdo->rollBack();
                $mensagem = 'Quantidade indisponível no estoque atual da unidade.';
                $tipoMensagem = 'erro';
            } else {
                $stUpd = $pdo->prepare("UPDATE estoque_absorventes SET quantidade_disponivel = quantidade_disponivel - :qtd WHERE instituicao_id = :inst");
                $stUpd->execute([':qtd' => $qtdSolicitada, ':inst' => $instituicaoId]);

                try {
                    $stIns = $pdo->prepare("INSERT INTO retiradas_absorventes (instituicao_id, usuario_id, quantidade, observacao, data_retirada) VALUES (:inst, :uid, :qtd, :obs, NOW())");
                    $stIns->execute([
                        ':inst' => $instituicaoId,
                        ':uid' => $usuarioId,
                        ':qtd' => $qtdSolicitada,
                        ':obs' => $observacaoFinal,
                    ]);
                } catch (Throwable $eIns) {
                    $stInsMin = $pdo->prepare("INSERT INTO retiradas_absorventes (instituicao_id, usuario_id, quantidade) VALUES (:inst, :uid, :qtd)");
                    $stInsMin->execute([
                        ':inst' => $instituicaoId,
                        ':uid' => $usuarioId,
                        ':qtd' => $qtdSolicitada,
                    ]);
                }

                $novoId = (int) $pdo->lastInsertId();
                $ultimoProtocolo = $novoId > 0 ? sprintf('ABS-%04d', $novoId) : ('ABS-' . random_int(1000, 9999));

                $pdo->commit();
                $mensagem = 'Solicitação registrada com sigilo! Guarde seu código discreto: ' . $ultimoProtocolo . '.';
                $tipoMensagem = 'sucesso';
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $mensagem = 'Não foi possível concluir o registro agora. Tente novamente em instantes.';
            $tipoMensagem = 'erro';
        }
    } elseif ($acao === 'atualizar_gestao' && $perfil === 'gestao') {
        $novoEstoque = max(0, (int) ($_POST['quantidade_disponivel'] ?? 0));
        $proximaData = trim((string) ($_POST['proxima_data'] ?? 'A definir'));
        $horarioRetirada = trim((string) ($_POST['horario_retirada'] ?? 'A definir'));
        $localRetirada = trim((string) ($_POST['local_retirada'] ?? 'A definir'));
        $orientacoes = trim((string) ($_POST['orientacoes'] ?? ''));

        if ($proximaData === '') {
            $proximaData = 'A definir';
        }
        if ($horarioRetirada === '') {
            $horarioRetirada = 'A definir';
        }
        if ($localRetirada === '') {
            $localRetirada = 'A definir';
        }

        try {
            $stUpd = $pdo->prepare("UPDATE estoque_absorventes SET quantidade_disponivel = :qtd WHERE instituicao_id = :inst");
            $stUpd->execute([':qtd' => $novoEstoque, ':inst' => $instituicaoId]);
        } catch (Throwable $e) {
            // Salva os avisos mesmo se a tabela de estoque ainda não estiver criada
        }

        $avisos = lerJsonSeguro($avisosFile);
        $avisos[(string) $instituicaoId] = [
            'proxima_data' => $proximaData,
            'horario_retirada' => $horarioRetirada,
            'local_retirada' => $localRetirada,
            'orientacoes' => $orientacoes,
            'atualizado_em' => date('d/m/Y H:i'),
        ];
        salvarJsonSeguro($avisosFile, $avisos);

        $mensagem = 'Estoque, local, horário e orientações atualizados com sucesso.';
        $tipoMensagem = 'sucesso';
    } elseif ($acao === 'adicionar_exigencia' && $perfil === 'gestao') {
        $reqTitulo = trim((string) ($_POST['requisito'] ?? ''));
        $reqDesc = trim((string) ($_POST['descricao'] ?? ''));
        $reqObrig = trim((string) ($_POST['obrigatorio'] ?? 'Obrigatório'));
        $reqValid = trim((string) ($_POST['validacao'] ?? 'Conferência interna'));

        if ($reqTitulo !== '' && $reqDesc !== '') {
            $todasExig = lerJsonSeguro($exigenciasFile);
            $listaAtual = $todasExig[(string) $instituicaoId] ?? exigenciasPadrao();
            $listaAtual[] = [
                'requisito' => $reqTitulo,
                'descricao' => $reqDesc,
                'obrigatorio' => $reqObrig === 'Opcional' ? 'Opcional' : 'Obrigatório',
                'validacao' => $reqValid !== '' ? $reqValid : 'Conferência interna',
            ];
            $todasExig[(string) $instituicaoId] = array_values($listaAtual);
            salvarJsonSeguro($exigenciasFile, $todasExig);

            $mensagem = 'Novo critério adicionado à tabela dos alunos.';
            $tipoMensagem = 'sucesso';
        }
    } elseif ($acao === 'remover_exigencia' && $perfil === 'gestao') {
        $idxRemover = (int) ($_POST['indice'] ?? -1);
        $todasExig = lerJsonSeguro($exigenciasFile);
        $listaAtual = $todasExig[(string) $instituicaoId] ?? exigenciasPadrao();

        if (isset($listaAtual[$idxRemover])) {
            unset($listaAtual[$idxRemover]);
            $todasExig[(string) $instituicaoId] = array_values($listaAtual);
            salvarJsonSeguro($exigenciasFile, $todasExig);

            $mensagem = 'Item removido da tabela de exigências.';
            $tipoMensagem = 'sucesso';
        }
    }
}

// Leitura atualizada de estoque, avisos, exigências e histórico
$estoqueQtd = 0;
$historico = [];
$totalRetiradasUnidade = 0;
try {
    if ($instituicaoId > 0) {
        $stEst = $pdo->prepare("SELECT quantidade_disponivel FROM estoque_absorventes WHERE instituicao_id = :inst LIMIT 1");
        $stEst->execute([':inst' => $instituicaoId]);
        $rowEst = $stEst->fetch();
        if ($rowEst !== false && isset($rowEst['quantidade_disponivel'])) {
            $estoqueQtd = (int) $rowEst['quantidade_disponivel'];
        }

        $stTot = $pdo->prepare("SELECT COUNT(*) AS total FROM retiradas_absorventes WHERE instituicao_id = :inst");
        $stTot->execute([':inst' => $instituicaoId]);
        $rowTot = $stTot->fetch();
        if ($rowTot !== false && isset($rowTot['total'])) {
            $totalRetiradasUnidade = (int) $rowTot['total'];
        }

        if ($perfil === 'gestao') {
            $stHist = $pdo->prepare("
                SELECT r.*, u.nome AS usuario_nome
                FROM retiradas_absorventes r
                LEFT JOIN usuarios u ON u.id = r.usuario_id
                WHERE r.instituicao_id = :inst
                ORDER BY r.id DESC
                LIMIT 15
            ");
            $stHist->execute([':inst' => $instituicaoId]);
        } else {
            $stHist = $pdo->prepare("
                SELECT *
                FROM retiradas_absorventes
                WHERE instituicao_id = :inst AND usuario_id = :uid
                ORDER BY id DESC
                LIMIT 10
            ");
            $stHist->execute([':inst' => $instituicaoId, ':uid' => $usuarioId]);
        }
        $historico = $stHist->fetchAll() ?: [];
    }
} catch (Throwable $e) {
    $historico = [];
}

$avisosData = lerJsonSeguro($avisosFile);
$avisoInst = $avisosData[(string) $instituicaoId] ?? [];
$proximaData = trim((string) ($avisoInst['proxima_data'] ?? '')) ?: 'A definir';
$horarioRetirada = trim((string) ($avisoInst['horario_retirada'] ?? '')) ?: 'A definir';
$localRetirada = trim((string) ($avisoInst['local_retirada'] ?? '')) ?: 'A definir';
$orientacoes = trim((string) ($avisoInst['orientacoes'] ?? ''));
$atualizadoEm = trim((string) ($avisoInst['atualizado_em'] ?? ''));

$exigenciasData = lerJsonSeguro($exigenciasFile);
$exigenciasAlunos = $exigenciasData[(string) $instituicaoId] ?? exigenciasPadrao();
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Assistência Social — Empodera CRIA</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,600;0,700;1,600;1,700&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --bg-cream: #fff8fb;
            --bg-white: #ffffff;
            --bg-blush: #fdecf3;
            --bg-petal: #fce2ee;
            --bg-lilac: #f5effb;
            --ink-plum: #3b1245;
            --ink-body: #594162;
            --ink-soft: #856b8f;
            --lace-border: #efc0d6;
            --lace-strong: #df90b6;
            --ribbon-pink: #d63384;
            --ribbon-deep: #ab1e64;
            --velvet-purple: #6b21a8;
            --shadow-coquette: 0 10px 30px rgba(214, 51, 132, 0.08), 0 2px 8px rgba(59, 18, 69, 0.04);
            --shadow-hover: 0 16px 38px rgba(214, 51, 132, 0.14), 0 4px 12px rgba(107, 33, 168, 0.08);
        }

        *, *::before, *::after { box-sizing: border-box; }

        @keyframes floatIn {
            from { opacity: 0; transform: translateY(12px); }
            to { opacity: 1; transform: translateY(0); }
        }

        @keyframes bowFlutter {
            0%, 100% { transform: rotate(0deg) scale(1); }
            35% { transform: rotate(-6deg) scale(1.06); }
            70% { transform: rotate(5deg) scale(1.03); }
        }

        @keyframes iconPop {
            0% { transform: scale(1); }
            45% { transform: scale(1.12) rotate(-4deg); }
            100% { transform: scale(1.04) rotate(0deg); }
        }

        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after {
                animation: none !important;
                transition-duration: 0.01ms !important;
            }
        }

        body {
            margin: 0;
            min-height: 100vh;
            font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, sans-serif;
            color: var(--ink-plum);
            background-color: var(--bg-cream);
            background-image:
                radial-gradient(circle at 20px 20px, rgba(223, 144, 182, 0.20) 1.3px, transparent 1.4px),
                radial-gradient(circle at 90% 4%, rgba(236, 72, 153, 0.12), transparent 36%),
                radial-gradient(circle at 8% 22%, rgba(168, 85, 247, 0.10), transparent 38%),
                radial-gradient(circle at 50% 96%, rgba(244, 114, 182, 0.10), transparent 42%);
            background-size: 38px 38px, 100% 100%, 100% 100%, 100% 100%;
            -webkit-font-smoothing: antialiased;
        }

        :focus-visible {
            outline: 2px solid var(--ribbon-pink);
            outline-offset: 2px;
        }

        /* Cabeçalho limpo sem logos e sem linha tracejada */
        .topbar {
            width: 100%;
            background: rgba(255, 255, 255, 0.96);
            backdrop-filter: blur(8px);
            border-bottom: 1.5px solid var(--lace-border);
            position: sticky;
            top: 0;
            z-index: 30;
        }

        .topbar-inner {
            width: 100%;
            padding: 14px 24px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 18px;
            flex-wrap: wrap;
        }

        .brand-identity {
            display: flex;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
            font-size: 0.96rem;
        }

        .brand-bow {
            width: 24px;
            height: 18px;
            color: var(--ribbon-pink);
            flex-shrink: 0;
        }

        .brand-identity strong {
            font-family: 'Cormorant Garamond', Georgia, serif;
            font-size: 1.42rem;
            font-weight: 700;
            color: var(--ink-plum);
        }

        .brand-identity span {
            color: var(--ink-body);
            font-weight: 500;
        }

        .coquette-pill {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            font-size: 0.75rem;
            font-weight: 700;
            color: var(--ribbon-pink);
            background: var(--bg-blush);
            border: 1px solid var(--lace-strong);
            padding: 3px 12px;
            border-radius: 999px;
        }

        .user-right {
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 0.86rem;
            color: var(--ink-body);
        }

        .user-email { color: var(--ink-soft); }

        @media (max-width: 900px) {
            .user-email { display: none; }
        }

        .btn-nav {
            color: var(--velvet-purple);
            font-weight: 700;
            text-decoration: none;
            padding: 7px 15px;
            border-radius: 999px;
            border: 1.5px solid #d8b4fe;
            background: var(--bg-lilac);
            transition: all 0.18s ease;
        }

        .btn-nav:hover {
            background: #ede9fe;
            border-color: var(--velvet-purple);
        }

        .btn-sair {
            color: var(--ribbon-pink);
            font-weight: 700;
            text-decoration: none;
            padding: 7px 15px;
            border-radius: 999px;
            border: 1.5px solid var(--lace-strong);
            background: var(--bg-white);
            transition: all 0.18s ease;
        }

        .btn-sair:hover {
            background: var(--ribbon-pink);
            border-color: var(--ribbon-pink);
            color: #ffffff;
        }

        /* Conteúdo */
        .container {
            max-width: 1160px;
            margin: 0 auto;
            padding: 30px 24px 64px;
            display: grid;
            gap: 24px;
        }

        /* Divisor ornamental coquette */
        .coquette-divider {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 12px;
            color: var(--lace-strong);
            margin: -4px 0;
        }

        .coquette-divider::before,
        .coquette-divider::after {
            content: "";
            height: 1px;
            flex: 1;
            max-width: 240px;
            background: linear-gradient(90deg, transparent, var(--lace-strong), transparent);
        }

        .coquette-divider svg {
            width: 24px;
            height: 17px;
            color: var(--ribbon-pink);
        }

        .alert-banner {
            padding: 15px 22px;
            border-radius: 18px;
            font-size: 0.92rem;
            font-weight: 600;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: wrap;
            animation: floatIn 0.35s ease both;
        }

        .alert-sucesso {
            background: linear-gradient(135deg, var(--bg-blush) 0%, var(--bg-lilac) 100%);
            border: 1.5px solid var(--ribbon-pink);
            color: var(--ink-plum);
        }

        .alert-erro {
            background: #fff1f2;
            border: 1.5px solid #fb7185;
            color: #9f1239;
        }

        /* Cabeçalho da página coquette */
        .hero-card {
            background: var(--bg-white);
            border: 1.5px solid var(--lace-border);
            border-radius: 26px;
            padding: 30px 32px;
            box-shadow: var(--shadow-coquette);
            display: grid;
            grid-template-columns: minmax(0, 1.35fr) minmax(0, 1fr);
            gap: 24px;
            align-items: center;
            position: relative;
            animation: floatIn 0.45s ease both;
        }

        .hero-card::after {
            content: "";
            position: absolute;
            inset: 7px;
            border: 1px solid rgba(223, 144, 182, 0.45);
            border-radius: 20px;
            pointer-events: none;
        }

        .corner-bow {
            position: absolute;
            top: 14px;
            right: 18px;
            width: 26px;
            height: 18px;
            color: var(--ribbon-pink);
            opacity: 0.78;
            z-index: 2;
        }

        .hero-card:hover .corner-bow,
        .coquette-panel:hover .corner-bow {
            animation: bowFlutter 0.75s ease;
        }

        @media (max-width: 860px) {
            .hero-card { grid-template-columns: 1fr; }
        }

        .hero-badge {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            font-size: 0.78rem;
            font-weight: 700;
            color: var(--ribbon-pink);
            background: var(--bg-blush);
            border: 1px solid var(--lace-strong);
            padding: 4px 13px;
            border-radius: 999px;
            margin-bottom: 10px;
        }

        .hero-badge svg {
            width: 17px;
            height: 17px;
        }

        .hero-card h1 {
            margin: 0 0 8px;
            font-family: 'Cormorant Garamond', Georgia, serif;
            font-size: clamp(2rem, 3.4vw, 2.6rem);
            font-weight: 700;
            color: var(--ink-plum);
            line-height: 1.08;
        }

        .hero-card h1 em {
            font-style: italic;
            color: var(--ribbon-pink);
        }

        .hero-card p {
            margin: 0;
            font-size: 0.94rem;
            color: var(--ink-body);
            line-height: 1.58;
        }

        /* Painel de disponibilidade */
        .status-box {
            background: linear-gradient(145deg, var(--bg-blush) 0%, var(--bg-lilac) 100%);
            border: 1.5px solid var(--lace-border);
            border-radius: 20px;
            padding: 20px 22px;
            position: relative;
            z-index: 1;
            display: grid;
            gap: 12px;
        }

        .status-top {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
        }

        .status-top small {
            font-size: 0.74rem;
            font-weight: 700;
            letter-spacing: 0.05em;
            color: var(--velvet-purple);
            text-transform: uppercase;
        }

        .emblem-circle {
            width: 38px;
            height: 38px;
            border-radius: 50%;
            background: var(--bg-white);
            border: 1.5px solid var(--lace-strong);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            color: var(--ribbon-pink);
            box-shadow: 0 3px 10px rgba(214, 51, 132, 0.12);
        }

        .emblem-circle svg {
            width: 21px;
            height: 21px;
        }

        .hero-card:hover .emblem-circle {
            animation: iconPop 0.45s ease forwards;
        }

        .stock-number {
            font-family: 'Cormorant Garamond', Georgia, serif;
            font-size: 2.15rem;
            font-weight: 700;
            color: var(--ink-plum);
            line-height: 1.05;
        }

        .stock-number span {
            font-family: 'Plus Jakarta Sans', sans-serif;
            font-size: 0.85rem;
            font-weight: 600;
            color: var(--ink-body);
        }

        .schedule-pills {
            display: grid;
            gap: 7px;
            font-size: 0.84rem;
        }

        .schedule-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            padding: 7px 12px;
            border-radius: 12px;
            background: rgba(255, 255, 255, 0.82);
            border: 1px solid var(--lace-border);
        }

        .schedule-row span {
            color: var(--ink-body);
            font-weight: 600;
        }

        .schedule-row strong {
            color: var(--ink-plum);
        }

        .badge-definir {
            display: inline-flex;
            align-items: center;
            padding: 2px 10px;
            border-radius: 999px;
            font-size: 0.76rem;
            font-weight: 700;
            color: var(--velvet-purple);
            background: var(--bg-lilac);
            border: 1px solid #d8b4fe;
        }

        /* Faixa de indicadores robustos */
        .metrics-row {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 16px;
            animation: floatIn 0.5s ease 0.04s both;
        }

        @media (max-width: 820px) {
            .metrics-row { grid-template-columns: 1fr; }
        }

        .metric-card {
            background: var(--bg-white);
            border: 1.5px solid var(--lace-border);
            border-radius: 20px;
            padding: 16px 20px;
            box-shadow: var(--shadow-coquette);
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
        }

        .metric-card small {
            display: block;
            font-size: 0.75rem;
            font-weight: 700;
            color: var(--ink-soft);
            margin-bottom: 3px;
        }

        .metric-card strong {
            font-family: 'Cormorant Garamond', Georgia, serif;
            font-size: 1.45rem;
            font-weight: 700;
            color: var(--ink-plum);
        }

        .metric-heart {
            width: 34px;
            height: 34px;
            border-radius: 50%;
            background: var(--bg-blush);
            border: 1px solid var(--lace-border);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            color: var(--ribbon-pink);
            font-size: 0.95rem;
            flex-shrink: 0;
        }

        /* Painéis e Tabela de Exigências */
        .coquette-panel {
            background: var(--bg-white);
            border: 1.5px solid var(--lace-border);
            border-radius: 24px;
            padding: 26px 28px;
            box-shadow: var(--shadow-coquette);
            position: relative;
            animation: floatIn 0.52s ease 0.06s both;
        }

        .coquette-panel::before {
            content: "";
            position: absolute;
            inset: 7px;
            border: 1px solid rgba(239, 192, 214, 0.45);
            border-radius: 18px;
            pointer-events: none;
        }

        .panel-head-flex {
            display: flex;
            align-items: flex-end;
            justify-content: space-between;
            gap: 16px;
            flex-wrap: wrap;
            margin-bottom: 16px;
            position: relative;
            z-index: 1;
        }

        .coquette-panel h2 {
            margin: 0 0 5px;
            font-family: 'Cormorant Garamond', Georgia, serif;
            font-size: 1.62rem;
            font-weight: 700;
            color: var(--ink-plum);
            position: relative;
            z-index: 1;
        }

        .panel-sub {
            margin: 0;
            font-size: 0.88rem;
            color: var(--ink-body);
            line-height: 1.5;
            position: relative;
            z-index: 1;
        }

        .filter-req {
            width: 100%;
            max-width: 280px;
        }

        .table-wrap {
            width: 100%;
            overflow-x: auto;
            border-radius: 18px;
            border: 1.5px solid var(--lace-border);
            position: relative;
            z-index: 1;
        }

        .req-table {
            width: 100%;
            border-collapse: collapse;
            text-align: left;
            font-size: 0.88rem;
            background: var(--bg-white);
        }

        .req-table thead {
            background: linear-gradient(135deg, var(--bg-blush) 0%, var(--bg-lilac) 100%);
        }

        .req-table th {
            padding: 13px 16px;
            font-size: 0.77rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: var(--ink-plum);
            border-bottom: 1.5px solid var(--lace-border);
        }

        .req-table td {
            padding: 14px 16px;
            color: var(--ink-body);
            border-bottom: 1px solid var(--lace-border);
            vertical-align: middle;
        }

        .req-table tbody tr:last-child td {
            border-bottom: 0;
        }

        .req-table tbody tr:hover {
            background: var(--bg-cream);
        }

        .req-table tbody tr[hidden] {
            display: none;
        }

        .req-title {
            font-weight: 700;
            color: var(--ink-plum);
        }

        .status-tag {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            padding: 3px 11px;
            border-radius: 999px;
            font-size: 0.75rem;
            font-weight: 700;
        }

        .tag-obrig {
            color: var(--ribbon-pink);
            background: var(--bg-blush);
            border: 1px solid var(--lace-strong);
        }

        .tag-opc {
            color: var(--velvet-purple);
            background: var(--bg-lilac);
            border: 1px solid #d8b4fe;
        }

        .valid-text {
            font-size: 0.81rem;
            font-weight: 600;
            color: var(--ink-soft);
        }

        .btn-remove {
            padding: 5px 12px;
            border-radius: 999px;
            border: 1px solid #fda4af;
            background: #fff1f2;
            color: #be123c;
            font-family: inherit;
            font-size: 0.76rem;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.16s ease;
        }

        .btn-remove:hover {
            background: #e11d48;
            border-color: #e11d48;
            color: #ffffff;
        }

        .inline-add-form {
            margin-top: 16px;
            padding-top: 16px;
            border-top: 1px solid var(--lace-border);
            display: grid;
            grid-template-columns: minmax(170px, 1fr) minmax(220px, 1.5fr) 150px 140px auto;
            gap: 10px;
            align-items: center;
            position: relative;
            z-index: 1;
        }

        @media (max-width: 980px) {
            .inline-add-form {
                grid-template-columns: 1fr;
            }
        }

        /* Grade principal */
        .main-grid {
            display: grid;
            grid-template-columns: minmax(0, 1.1fr) minmax(0, 1fr);
            gap: 22px;
            align-items: start;
        }

        @media (max-width: 900px) {
            .main-grid { grid-template-columns: 1fr; }
        }

        .form-grid {
            margin-top: 16px;
            display: grid;
            gap: 14px;
            position: relative;
            z-index: 1;
        }

        .two-cols {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 12px;
        }

        @media (max-width: 600px) {
            .two-cols { grid-template-columns: 1fr; }
        }

        .field {
            display: grid;
            gap: 6px;
        }

        .field label {
            font-size: 0.83rem;
            font-weight: 700;
            color: var(--ink-plum);
        }

        input,
        select,
        textarea {
            width: 100%;
            padding: 10px 15px;
            border-radius: 16px;
            border: 1.5px solid var(--lace-border);
            background: var(--bg-cream);
            color: var(--ink-plum);
            font-family: inherit;
            font-size: 0.9rem;
            transition: border-color 0.18s ease, box-shadow 0.18s ease, background-color 0.18s ease;
        }

        input:focus,
        select:focus,
        textarea:focus {
            outline: none;
            background: var(--bg-white);
            border-color: var(--ribbon-pink);
            box-shadow: 0 0 0 3px rgba(214, 51, 132, 0.12);
        }

        .check-line {
            display: flex;
            align-items: flex-start;
            gap: 10px;
            padding: 11px 14px;
            border-radius: 14px;
            background: var(--bg-blush);
            border: 1px solid var(--lace-border);
            font-size: 0.83rem;
            color: var(--ink-plum);
            cursor: pointer;
        }

        .check-line input[type="checkbox"] {
            width: 17px;
            height: 17px;
            margin-top: 2px;
            accent-color: var(--ribbon-pink);
            flex-shrink: 0;
        }

        .btn-ribbon {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            padding: 11px 22px;
            border: 0;
            border-radius: 999px;
            background: linear-gradient(135deg, var(--ribbon-pink) 0%, #9333ea 100%);
            color: #ffffff;
            font-family: inherit;
            font-size: 0.9rem;
            font-weight: 700;
            cursor: pointer;
            box-shadow: 0 5px 14px rgba(214, 51, 132, 0.24);
            transition: transform 0.16s ease, filter 0.16s ease;
            white-space: nowrap;
        }

        .btn-ribbon:hover {
            filter: brightness(1.06);
            transform: translateY(-1px);
        }

        .btn-ribbon:disabled {
            opacity: 0.55;
            cursor: not-allowed;
            transform: none;
        }

        /* Lista de registros */
        .records-list {
            margin-top: 16px;
            display: grid;
            gap: 10px;
            position: relative;
            z-index: 1;
        }

        .record-item {
            padding: 13px 16px;
            border-radius: 16px;
            background: linear-gradient(135deg, var(--bg-blush) 0%, var(--bg-lilac) 100%);
            border: 1px solid var(--lace-border);
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: wrap;
            font-size: 0.85rem;
        }

        .record-item strong {
            color: var(--ink-plum);
        }

        .record-meta {
            color: var(--ink-soft);
            font-size: 0.8rem;
            margin-top: 2px;
        }

        .qty-pill {
            padding: 4px 12px;
            border-radius: 999px;
            background: var(--bg-white);
            border: 1px solid var(--lace-strong);
            color: var(--ribbon-pink);
            font-weight: 700;
            font-size: 0.78rem;
        }

        .empty-note {
            margin-top: 16px;
            padding: 18px;
            border-radius: 16px;
            background: var(--bg-cream);
            border: 1px solid var(--lace-border);
            text-align: center;
            font-size: 0.87rem;
            color: var(--ink-body);
            position: relative;
            z-index: 1;
        }

        /* Rodapé */
        .footer-ribbon {
            background: var(--bg-white);
            border: 1.5px solid var(--lace-border);
            border-radius: 20px;
            padding: 16px 24px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            flex-wrap: wrap;
            font-size: 0.85rem;
            color: var(--ink-body);
            animation: floatIn 0.6s ease 0.2s both;
        }

        .footer-ribbon strong {
            color: var(--ink-plum);
        }
    </style>
</head>
<body>
    <svg width="0" height="0" style="position:absolute" aria-hidden="true">
        <defs>
            <symbol id="coquette-bow" viewBox="0 0 32 22">
                <path d="M16 11 C11 4, 3 3, 3 9 C3 14, 10 14, 16 11 Z" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                <path d="M16 11 C21 4, 29 3, 29 9 C29 14, 22 14, 16 11 Z" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                <path d="M14 12 L10 20 M18 12 L22 20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/>
                <circle cx="16" cy="11" r="2.2" fill="currentColor"/>
            </symbol>

            <symbol id="icon-absorvente" viewBox="0 0 24 24">
                <path d="M9.5 3.5 C9.5 2.4 10.6 2 12 2 C13.4 2 14.5 2.4 14.5 3.5 L15 8.5 L18.2 9.5 C19.1 9.8 19.5 10.6 19.5 12 C19.5 13.4 19.1 14.2 18.2 14.5 L15 15.5 L14.5 20.5 C14.5 21.6 13.4 22 12 22 C10.6 22 9.5 21.6 9.5 20.5 L9 15.5 L5.8 14.5 C4.9 14.2 4.5 13.4 4.5 12 C4.5 10.6 4.9 9.8 5.8 9.5 L9 8.5 Z" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/>
                <ellipse cx="12" cy="12" rx="2" ry="5.2" fill="none" stroke="currentColor" stroke-width="1.4"/>
            </symbol>
        </defs>
    </svg>

    <header class="topbar">
        <div class="topbar-inner">
            <div class="brand-identity">
                <svg class="brand-bow" aria-hidden="true"><use href="#coquette-bow"/></svg>
                <strong>Empodera CRIA</strong>
                <span>— <?= e($instituicaoNome) ?></span>
                <span class="coquette-pill">♀ <?= e($rotuloPerfil) ?></span>
            </div>

            <div class="user-right">
                <span><?= e($nome) ?></span>
                <?php if ($email !== ''): ?>
                    <span class="user-email">(<?= e($email) ?>)</span>
                <?php endif; ?>
                <a href="/dashboard.php" class="btn-nav">Painel inicial</a>
                <a href="/logout.php" class="btn-sair">Sair</a>
            </div>
        </div>
    </header>

    <main class="container">
        <?php if ($mensagem !== ''): ?>
            <div class="alert-banner <?= $tipoMensagem === 'sucesso' ? 'alert-sucesso' : 'alert-erro' ?>" role="status">
                <span><?= e($mensagem) ?></span>
                <?php if ($ultimoProtocolo !== ''): ?>
                    <span class="qty-pill">Protocolo: <?= e($ultimoProtocolo) ?></span>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <section class="hero-card" aria-label="Assistência Social">
            <svg class="corner-bow" aria-hidden="true"><use href="#coquette-bow"/></svg>

            <div>
                <div class="hero-badge">
                    <svg aria-hidden="true"><use href="#icon-absorvente"/></svg>
                    <span>01 • Assistência Social</span>
                </div>
                <h1>Espaço de <em>Absorventes</em></h1>
                <p>Consulte a disponibilidade atual da unidade, confira a tabela de exigências dos estudantes e registre sua solicitação para retirada presencial no local indicado.</p>
            </div>

            <div class="status-box">
                <div class="status-top">
                    <small>Disponibilidade &amp; Logística</small>
                    <span class="emblem-circle" aria-hidden="true">
                        <svg><use href="#icon-absorvente"/></svg>
                    </span>
                </div>
                <div class="stock-number">
                    <?= $estoqueQtd ?> <span>unidade(s) disponível(is)</span>
                </div>
                <div class="schedule-pills">
                    <div class="schedule-row">
                        <span>Data prevista</span>
                        <?php if (mb_strtolower($proximaData) === 'a definir'): ?>
                            <span class="badge-definir">A definir</span>
                        <?php else: ?>
                            <strong><?= e($proximaData) ?></strong>
                        <?php endif; ?>
                    </div>
                    <div class="schedule-row">
                        <span>Horário de retirada</span>
                        <?php if (mb_strtolower($horarioRetirada) === 'a definir'): ?>
                            <span class="badge-definir">A definir</span>
                        <?php else: ?>
                            <strong><?= e($horarioRetirada) ?></strong>
                        <?php endif; ?>
                    </div>
                    <div class="schedule-row">
                        <span>Local específico</span>
                        <?php if (mb_strtolower($localRetirada) === 'a definir'): ?>
                            <span class="badge-definir">A definir</span>
                        <?php else: ?>
                            <strong><?= e($localRetirada) ?></strong>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </section>

        <section class="metrics-row" aria-label="Indicadores do programa">
            <div class="metric-card">
                <div>
                    <small>Estoque na escola</small>
                    <strong><?= $estoqueQtd ?> un.</strong>
                </div>
                <span class="metric-heart" aria-hidden="true">♡</span>
            </div>
            <div class="metric-card">
                <div>
                    <small>Critérios na tabela</small>
                    <strong><?= count($exigenciasAlunos) ?> regra(s)</strong>
                </div>
                <span class="metric-heart" aria-hidden="true">✦</span>
            </div>
            <div class="metric-card">
                <div>
                    <small><?= $perfil === 'gestao' ? 'Retiradas na unidade' : 'Suas retiradas' ?></small>
                    <strong><?= $perfil === 'gestao' ? $totalRetiradasUnidade : count($historico) ?> registro(s)</strong>
                </div>
                <span class="metric-heart" aria-hidden="true">♀</span>
            </div>
        </section>

        <div class="coquette-divider" aria-hidden="true">
            <svg><use href="#coquette-bow"/></svg>
        </div>

        <!-- Tabela das exigências dos alunos -->
        <section class="coquette-panel" aria-label="Tabela de exigências dos alunos">
            <svg class="corner-bow" aria-hidden="true"><use href="#coquette-bow"/></svg>

            <div class="panel-head-flex">
                <div>
                    <h2>Tabela de Exigências dos Alunos</h2>
                    <p class="panel-sub">Requisitos e combinados da unidade escolar para garantir organização, equidade e sigilo nas retiradas.</p>
                </div>
                <div class="filter-req">
                    <input type="search" id="filtro-exigencias" placeholder="Filtrar critério ou regra..." aria-label="Filtrar exigências">
                </div>
            </div>

            <div class="table-wrap">
                <table class="req-table" id="tabela-exigencias">
                    <thead>
                        <tr>
                            <th>Exigência / Critério</th>
                            <th>Detalhamento para o(a) aluno(a)</th>
                            <th>Caráter</th>
                            <th>Verificação</th>
                            <?php if ($perfil === 'gestao'): ?>
                                <th style="width: 110px;">Ação</th>
                            <?php endif; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($exigenciasAlunos as $idx => $exig): ?>
                            <?php
                            $tituloExig = (string) ($exig['requisito'] ?? '');
                            $descExig = (string) ($exig['descricao'] ?? '');
                            $obrigExig = (string) ($exig['obrigatorio'] ?? 'Obrigatório');
                            $validExig = (string) ($exig['validacao'] ?? 'Conferência interna');
                            ?>
                            <tr class="req-row">
                                <td class="req-title"><?= e($tituloExig) ?></td>
                                <td><?= e($descExig) ?></td>
                                <td>
                                    <span class="status-tag <?= $obrigExig === 'Opcional' ? 'tag-opc' : 'tag-obrig' ?>">
                                        <?= $obrigExig === 'Opcional' ? '✦ Opcional' : '♥ Obrigatório' ?>
                                    </span>
                                </td>
                                <td class="valid-text"><?= e($validExig) ?></td>
                                <?php if ($perfil === 'gestao'): ?>
                                    <td>
                                        <form method="post" style="margin:0;">
                                            <input type="hidden" name="acao" value="remover_exigencia">
                                            <input type="hidden" name="indice" value="<?= (int) $idx ?>">
                                            <button type="submit" class="btn-remove">Remover</button>
                                        </form>
                                    </td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <?php if ($perfil === 'gestao'): ?>
                <form method="post" class="inline-add-form" aria-label="Adicionar nova exigência">
                    <input type="hidden" name="acao" value="adicionar_exigencia">
                    <input type="text" name="requisito" placeholder="Nome da exigência" required>
                    <input type="text" name="descricao" placeholder="Descrição clara para o aluno..." required>
                    <select name="obrigatorio" aria-label="Caráter da exigência">
                        <option value="Obrigatório">Obrigatório</option>
                        <option value="Opcional">Opcional</option>
                    </select>
                    <input type="text" name="validacao" placeholder="Verificação (ex.: Sistema)">
                    <button type="submit" class="btn-ribbon">Adicionar</button>
                </form>
            <?php endif; ?>
        </section>

        <section class="main-grid">
            <?php if ($perfil === 'gestao'): ?>
                <article class="coquette-panel">
                    <svg class="corner-bow" aria-hidden="true"><use href="#coquette-bow"/></svg>
                    <h2>Atualizar estoque, local e horário</h2>
                    <p class="panel-sub">Mantenha "A definir" enquanto o ponto específico e os horários estiverem sendo organizados, ou preencha assim que estiverem confirmados.</p>

                    <form method="post" class="form-grid">
                        <input type="hidden" name="acao" value="atualizar_gestao">

                        <div class="two-cols">
                            <div class="field">
                                <label for="quantidade_disponivel">Quantidade em estoque (un.)</label>
                                <input type="number" id="quantidade_disponivel" name="quantidade_disponivel" min="0" value="<?= $estoqueQtd ?>" required>
                            </div>

                            <div class="field">
                                <label for="proxima_data">Data prevista</label>
                                <input type="text" id="proxima_data" name="proxima_data" value="<?= e($proximaData) ?>" placeholder="A definir">
                            </div>
                        </div>

                        <div class="two-cols">
                            <div class="field">
                                <label for="horario_retirada">Horário de retirada</label>
                                <input type="text" id="horario_retirada" name="horario_retirada" value="<?= e($horarioRetirada) ?>" placeholder="A definir">
                            </div>

                            <div class="field">
                                <label for="local_retirada">Local específico de retirada</label>
                                <input type="text" id="local_retirada" name="local_retirada" value="<?= e($localRetirada) ?>" placeholder="A definir">
                            </div>
                        </div>

                        <div class="field">
                            <label for="orientacoes">Orientações adicionais (opcional)</label>
                            <textarea id="orientacoes" name="orientacoes" rows="2" placeholder="Ex.: Local e horário serão divulgados em breve com total discrição."><?= e($orientacoes) ?></textarea>
                        </div>

                        <div>
                            <button type="submit" class="btn-ribbon">Salvar informações</button>
                        </div>
                    </form>
                </article>
            <?php else: ?>
                <article class="coquette-panel">
                    <svg class="corner-bow" aria-hidden="true"><use href="#coquette-bow"/></svg>
                    <h2>Solicitar retirada discreta</h2>
                    <p class="panel-sub">Seu pedido gera um código reservado para retirada presencial no local específico da unidade, sem exposição em sala de aula.</p>

                    <?php if ($orientacoes !== ''): ?>
                        <div class="empty-note" style="margin-top: 12px; text-align: left;">
                            <strong>Aviso da unidade:</strong> <?= e($orientacoes) ?>
                        </div>
                    <?php endif; ?>

                    <form method="post" class="form-grid">
                        <input type="hidden" name="acao" value="registrar_retirada">

                        <div class="field">
                            <label for="quantidade">Quantidade necessária</label>
                            <select id="quantidade" name="quantidade">
                                <option value="1">1 unidade</option>
                                <option value="2">2 unidades</option>
                                <option value="3">3 unidades</option>
                                <option value="5">5 unidades</option>
                            </select>
                        </div>

                        <div class="field">
                            <label for="observacao">Observação discreta (opcional)</label>
                            <input type="text" id="observacao" name="observacao" maxlength="160" placeholder="Ex.: Alguma necessidade específica para a retirada">
                        </div>

                        <label class="check-line">
                            <input type="checkbox" required>
                            <span>Declaro que estou ciente dos critérios da tabela de exigências dos alunos acima.</span>
                        </label>

                        <div>
                            <button type="submit" class="btn-ribbon" <?= $estoqueQtd <= 0 ? 'disabled' : '' ?>>
                                <?= $estoqueQtd <= 0 ? 'Estoque temporariamente zerado' : 'Confirmar solicitação discreta' ?>
                            </button>
                        </div>
                    </form>
                </article>
            <?php endif; ?>

            <article class="coquette-panel">
                <svg class="corner-bow" aria-hidden="true"><use href="#coquette-bow"/></svg>
                <h2><?= $perfil === 'gestao' ? 'Retiradas recentes na unidade' : 'Suas solicitações recentes' ?></h2>
                <p class="panel-sub">
                    <?= $perfil === 'gestao'
                        ? 'Acompanhamento reservado das últimas solicitações registradas na instituição.'
                        : 'Histórico privado com código de protocolo para retirada presencial sem exposição.' ?>
                </p>

                <?php if (count($historico) === 0): ?>
                    <div class="empty-note">
                        Nenhuma retirada registrada até o momento.
                    </div>
                <?php else: ?>
                    <div class="records-list">
                        <?php foreach ($historico as $item): ?>
                            <?php
                            $regId = (int) ($item['id'] ?? 0);
                            $proto = $regId > 0 ? sprintf('#ABS-%04d', $regId) : '#ABS';
                            $qtdItem = (int) ($item['quantidade'] ?? 1);
                            $dataItem = (string) ($item['data_retirada'] ?? $item['criado_em'] ?? '');
                            $obsItem = trim((string) ($item['observacao'] ?? ''));
                            $nomeReg = trim((string) ($item['usuario_nome'] ?? ''));
                            ?>
                            <div class="record-item">
                                <div>
                                    <?php if ($perfil === 'gestao' && $nomeReg !== ''): ?>
                                        <strong><?= e($proto) ?> • <?= e($nomeReg) ?></strong>
                                    <?php else: ?>
                                        <strong>Protocolo <?= e($proto) ?></strong>
                                    <?php endif; ?>
                                    <div class="record-meta">
                                        <?= $dataItem !== '' ? e($dataItem) : 'Registro confirmado' ?>
                                        <?= $obsItem !== '' ? ' • ' . e($obsItem) : '' ?>
                                    </div>
                                </div>
                                <span class="qty-pill"><?= $qtdItem ?> un.</span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </article>
        </section>

        <footer class="footer-ribbon">
            <div><strong>Sigilo e acolhimento:</strong> acesso direto, gentil e sem constrangimentos.</div>
            <div>
                <strong>Instituição:</strong> <?= e($instituicaoNome) ?>
                <?= $atualizadoEm !== '' ? ' • Atualizado em ' . e($atualizadoEm) : '' ?>
            </div>
        </footer>
    </main>

    <script>
        const filtroExig = document.getElementById('filtro-exigencias');
        const linhasExig = Array.from(document.querySelectorAll('#tabela-exigencias .req-row'));

        if (filtroExig) {
            filtroExig.addEventListener('input', () => {
                const termo = filtroExig.value.trim().toLowerCase();
                linhasExig.forEach((tr) => {
                    const texto = tr.textContent.toLowerCase();
                    tr.hidden = termo !== '' && !texto.includes(termo);
                });
            });
        }
    </script>
</body>
</html>
