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
$sigla = (string) ($usuario['sigla'] ?? '');

$rotuloPerfil = $perfil === 'gestao' ? 'Gestão' : 'Educando';

$estoqueQtd = null;
$totalRetiradas = null;
try {
    if ($instituicaoId > 0) {
        $stEst = $pdo->prepare("SELECT quantidade_disponivel FROM estoque_absorventes WHERE instituicao_id = :inst LIMIT 1");
        $stEst->execute([':inst' => $instituicaoId]);
        $rowEst = $stEst->fetch();
        if ($rowEst !== false && isset($rowEst['quantidade_disponivel'])) {
            $estoqueQtd = (int) $rowEst['quantidade_disponivel'];
        }

        if ($perfil === 'gestao') {
            $stRet = $pdo->prepare("SELECT COUNT(*) AS total FROM retiradas_absorventes WHERE instituicao_id = :inst");
            $stRet->execute([':inst' => $instituicaoId]);
        } else {
            $stRet = $pdo->prepare("SELECT COUNT(*) AS total FROM retiradas_absorventes WHERE instituicao_id = :inst AND usuario_id = :uid");
            $stRet->execute([':inst' => $instituicaoId, ':uid' => $usuarioId]);
        }
        $rowRet = $stRet->fetch();
        if ($rowRet !== false && isset($rowRet['total'])) {
            $totalRetiradas = (int) $rowRet['total'];
        }
    }
} catch (Throwable $e) {
    // Fallback silencioso
}

$avisosFile = __DIR__ . '/../storage/absorventes_avisos.json';
$avisosData = is_file($avisosFile) ? (json_decode((string) file_get_contents($avisosFile), true) ?: []) : [];
$avisoInst = $avisosData[(string) $instituicaoId] ?? [];
$proximaData = trim((string) ($avisoInst['proxima_data'] ?? ''));
$localRetirada = trim((string) ($avisoInst['local_retirada'] ?? ''));
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Empodera CRIA — Painel</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,600;0,700;1,600;1,700&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --bg-cream: #fff9fb;
            --bg-white: #ffffff;
            --bg-blush: #fdf0f5;
            --bg-lilac: #f7f2fb;
            --ink-plum: #3b1245;
            --ink-body: #5b4563;
            --ink-soft: #876f91;
            --lace-border: #f1c6d9;
            --lace-strong: #e39bbd;
            --ribbon-pink: #d63384;
            --ribbon-deep: #ad1f66;
            --velvet-purple: #6b21a8;
            --shadow-coquette: 0 8px 26px rgba(214, 51, 132, 0.07), 0 2px 6px rgba(59, 18, 69, 0.04);
            --shadow-hover: 0 14px 34px rgba(214, 51, 132, 0.14), 0 4px 12px rgba(107, 33, 168, 0.08);
        }

        *, *::before, *::after { box-sizing: border-box; }

        @keyframes floatIn {
            from { opacity: 0; transform: translateY(12px); }
            to { opacity: 1; transform: translateY(0); }
        }

        @keyframes ribbonSway {
            0%, 100% { transform: rotate(0deg); }
            35% { transform: rotate(-5deg); }
            70% { transform: rotate(4deg); }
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
                radial-gradient(circle at 18px 18px, rgba(227, 155, 189, 0.16) 1.2px, transparent 1.3px),
                radial-gradient(circle at 92% 6%, rgba(244, 114, 182, 0.10), transparent 36%),
                radial-gradient(circle at 8% 18%, rgba(168, 85, 247, 0.08), transparent 38%);
            background-size: 36px 36px, 100% 100%, 100% 100%;
            -webkit-font-smoothing: antialiased;
        }

        :focus-visible {
            outline: 2px solid var(--ribbon-pink);
            outline-offset: 2px;
        }

        /* Cabeçalho alinhado à esquerda com logos maiores */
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
            padding: 12px 24px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 18px;
            flex-wrap: wrap;
        }

        .brand-left {
            display: flex;
            align-items: center;
            gap: 16px;
            flex-wrap: wrap;
        }

        .logos-group {
            display: flex;
            align-items: center;
            gap: 14px;
            padding-right: 4px;
        }

        .logos-group img:hover {
            transform: scale(1.06);
        }

        @media (max-width: 720px) {
        }

        .brand-identity {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
            font-size: 0.96rem;
        }

        .brand-identity strong {
            font-family: 'Cormorant Garamond', Georgia, serif;
            font-size: 1.32rem;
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
            padding: 3px 11px;
            border-radius: 999px;
        }

        .user-right {
            display: flex;
            align-items: center;
            gap: 12px;
            font-size: 0.86rem;
            color: var(--ink-body);
        }

        .user-email { color: var(--ink-soft); }

        @media (max-width: 860px) {
            .user-email { display: none; }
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

        /* Área principal */
        .container {
            max-width: 1160px;
            margin: 0 auto;
            padding: 32px 24px 64px;
            display: grid;
            gap: 24px;
        }

        /* Cartão de boas-vindas Coquette */
        .welcome-frame {
            background: var(--bg-white);
            border: 1.5px solid var(--lace-border);
            border-radius: 24px;
            padding: 28px 30px;
            box-shadow: var(--shadow-coquette);
            display: grid;
            grid-template-columns: minmax(0, 1.45fr) minmax(0, 1fr);
            gap: 24px;
            align-items: center;
            position: relative;
            animation: floatIn 0.45s ease both;
        }

        .welcome-frame::after {
            content: "";
            position: absolute;
            inset: 6px;
            border: 1px solid rgba(227, 155, 189, 0.35);
            border-radius: 19px;
            pointer-events: none;
        }

        @media (max-width: 860px) {
            .welcome-frame { grid-template-columns: 1fr; }
        }

        .bow-tag {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            font-size: 0.78rem;
            font-weight: 700;
            color: var(--velvet-purple);
            background: var(--bg-lilac);
            border: 1px solid #e2d1f4;
            padding: 4px 12px;
            border-radius: 999px;
            margin-bottom: 10px;
        }

        .bow-icon {
            width: 18px;
            height: 14px;
            color: var(--ribbon-pink);
            flex-shrink: 0;
            transition: transform 0.25s ease;
        }

        .welcome-frame:hover .bow-icon {
            animation: ribbonSway 0.7s ease;
        }

        .welcome-frame h1 {
            margin: 0 0 6px;
            font-family: 'Cormorant Garamond', Georgia, serif;
            font-size: clamp(1.95rem, 3.4vw, 2.55rem);
            font-weight: 700;
            color: var(--ink-plum);
            line-height: 1.08;
        }

        .welcome-frame h1 em {
            font-style: italic;
            color: var(--ribbon-pink);
        }

        .welcome-frame p {
            margin: 0;
            font-size: 0.94rem;
            color: var(--ink-body);
            line-height: 1.55;
        }

        .note-card {
            background: linear-gradient(145deg, var(--bg-blush) 0%, var(--bg-lilac) 100%);
            border: 1px solid var(--lace-border);
            border-radius: 18px;
            padding: 18px 20px;
            position: relative;
            z-index: 1;
        }

        .note-card-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            margin-bottom: 6px;
        }

        .note-card small {
            font-size: 0.74rem;
            font-weight: 700;
            letter-spacing: 0.03em;
            color: var(--ribbon-pink);
        }

        .note-card strong {
            display: block;
            font-family: 'Cormorant Garamond', Georgia, serif;
            font-size: 1.25rem;
            font-weight: 700;
            color: var(--ink-plum);
            margin-bottom: 4px;
        }

        .note-card span {
            font-size: 0.85rem;
            color: var(--ink-body);
            line-height: 1.45;
        }

        /* Barra de busca delicada */
        .toolbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: wrap;
            animation: floatIn 0.5s ease 0.06s both;
        }

        .search-wrap {
            position: relative;
            flex: 1 1 280px;
            max-width: 420px;
        }

        .search-wrap input {
            width: 100%;
            padding: 10px 16px;
            border-radius: 999px;
            border: 1.5px solid var(--lace-border);
            background: var(--bg-white);
            color: var(--ink-plum);
            font-family: inherit;
            font-size: 0.89rem;
            transition: border-color 0.18s ease, box-shadow 0.18s ease;
        }

        .search-wrap input:focus {
            outline: none;
            border-color: var(--ribbon-pink);
            box-shadow: 0 0 0 3px rgba(214, 51, 132, 0.12);
        }

        .btn-toggle {
            padding: 9px 16px;
            border-radius: 999px;
            border: 1.5px solid var(--lace-border);
            background: var(--bg-white);
            color: var(--ink-plum);
            font-family: inherit;
            font-size: 0.84rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.16s ease;
        }

        .btn-toggle:hover {
            border-color: var(--ribbon-pink);
            background: var(--bg-blush);
        }

        .btn-toggle[aria-pressed="true"] {
            background: var(--velvet-purple);
            border-color: var(--velvet-purple);
            color: #ffffff;
        }

        /* Cartões dos módulos com ícones temáticos */
        .modules-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 22px;
        }

        @media (max-width: 920px) {
            .modules-grid { grid-template-columns: 1fr; }
        }

        .coquette-card {
            background: var(--bg-white);
            border: 1.5px solid var(--lace-border);
            border-radius: 22px;
            padding: 24px;
            box-shadow: var(--shadow-coquette);
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            gap: 20px;
            position: relative;
            transition: transform 0.24s cubic-bezier(0.22, 1, 0.36, 1), border-color 0.2s ease, box-shadow 0.24s ease;
            animation: floatIn 0.55s ease both;
        }

        .coquette-card::before {
            content: "";
            position: absolute;
            inset: 6px;
            border: 1px solid rgba(241, 198, 217, 0.42);
            border-radius: 17px;
            pointer-events: none;
            transition: border-color 0.2s ease;
        }

        .coquette-card:nth-child(1) { animation-delay: 0.08s; }
        .coquette-card:nth-child(2) { animation-delay: 0.15s; }
        .coquette-card:nth-child(3) { animation-delay: 0.22s; }

        .coquette-card:hover,
        .coquette-card.is-active {
            transform: translateY(-4px);
            border-color: var(--ribbon-pink);
            box-shadow: var(--shadow-hover);
        }

        .coquette-card:hover::before,
        .coquette-card.is-active::before {
            border-color: rgba(214, 51, 132, 0.28);
        }

        .coquette-card:hover .module-emblem {
            animation: iconPop 0.45s ease forwards;
        }

        .coquette-card[hidden] { display: none; }

        .card-top {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            margin-bottom: 10px;
            position: relative;
            z-index: 1;
        }

        .chapter-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 4px 11px;
            border-radius: 999px;
            font-size: 0.76rem;
            font-weight: 700;
            color: var(--ribbon-pink);
            background: var(--bg-blush);
            border: 1px solid var(--lace-border);
        }

        .module-emblem {
            width: 34px;
            height: 34px;
            border-radius: 12px;
            background: linear-gradient(145deg, var(--bg-blush) 0%, var(--bg-lilac) 100%);
            border: 1px solid var(--lace-border);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            color: var(--ribbon-pink);
            flex-shrink: 0;
        }

        .module-emblem svg {
            width: 21px;
            height: 21px;
            display: block;
        }

        .card-bow {
            width: 22px;
            height: 16px;
            color: var(--ribbon-pink);
            opacity: 0.85;
        }

        .coquette-card h2 {
            margin: 0 0 8px;
            font-family: 'Cormorant Garamond', Georgia, serif;
            font-size: 1.48rem;
            font-weight: 700;
            color: var(--ink-plum);
            line-height: 1.18;
            position: relative;
            z-index: 1;
        }

        .coquette-card p {
            margin: 0;
            font-size: 0.9rem;
            color: var(--ink-body);
            line-height: 1.55;
            position: relative;
            z-index: 1;
        }

        .card-extra {
            margin-top: 14px;
            padding: 10px 13px;
            border-radius: 12px;
            background: var(--bg-blush);
            border: 1px solid var(--lace-border);
            font-size: 0.82rem;
            color: var(--ink-plum);
            display: none;
            position: relative;
            z-index: 1;
        }

        .container.show-details .card-extra {
            display: block;
        }

        .card-actions {
            display: flex;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
            position: relative;
            z-index: 1;
        }

        .btn-ribbon {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            padding: 10px 18px;
            border-radius: 999px;
            background: linear-gradient(135deg, var(--ribbon-pink) 0%, #9333ea 100%);
            color: #ffffff;
            text-decoration: none;
            font-size: 0.87rem;
            font-weight: 700;
            box-shadow: 0 4px 12px rgba(214, 51, 132, 0.22);
            transition: transform 0.16s ease, filter 0.16s ease;
        }

        .btn-ribbon:hover {
            filter: brightness(1.06);
            transform: translateY(-1px);
        }

        .btn-lace {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 10px 16px;
            border-radius: 999px;
            border: 1.5px solid #d8b4fe;
            background: var(--bg-lilac);
            color: var(--velvet-purple);
            text-decoration: none;
            font-size: 0.87rem;
            font-weight: 700;
            transition: background-color 0.16s ease, border-color 0.16s ease;
        }

        .btn-lace:hover {
            background: #ede9fe;
            border-color: var(--velvet-purple);
        }

        .empty-state {
            grid-column: 1 / -1;
            padding: 28px;
            border-radius: 20px;
            background: var(--bg-white);
            border: 1.5px solid var(--lace-border);
            text-align: center;
            color: var(--ink-body);
            font-size: 0.92rem;
        }

        /* Rodapé delicado */
        .footer-ribbon {
            background: var(--bg-white);
            border: 1.5px solid var(--lace-border);
            border-radius: 18px;
            padding: 16px 22px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            flex-wrap: wrap;
            font-size: 0.85rem;
            color: var(--ink-body);
            animation: floatIn 0.6s ease 0.25s both;
        }

        .footer-ribbon strong {
            color: var(--ink-plum);
        }
        .brand-identity strong { display: inline-block; margin-left: 14px; }
    
        .brand-left {
            display: flex;
            align-items: center;
            gap: 12px;
            min-width: 0;
        }
        .logos-group {
            display: flex;
            align-items: center;
            gap: 25px;
            flex-shrink: 0;
        }
        .logos-group img {
            height: 54px;
            width: auto;
            max-width: none;
            object-fit: contain;
            transform: none;
            transition: transform 0.2s ease;
        }
        .logos-group img[src*="/assets/img/ete.png"],
        .logos-group img[src*="/assets/img/empodera.png"] {
            height: 76px;
        }
        .logos-group img:hover {
            transform: scale(1.08);
        }
        .brand-identity {
            display: flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 6px;
            margin-left: 14px;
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

            <symbol id="icon-psicologia" viewBox="0 0 24 24">
                <path d="M12 20.5 C12 20.5 4.5 15.6 4.5 9.6 C4.5 6.8 6.7 4.8 9.2 4.8 C10.7 4.8 11.6 5.5 12 6.4 C12.4 5.5 13.3 4.8 14.8 4.8 C17.3 4.8 19.5 6.8 19.5 9.6 C19.5 15.6 12 20.5 12 20.5 Z" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/>
                <path d="M9.5 11.2 C10.2 12.1 11.1 12.5 12 12.5 C12.9 12.5 13.8 12.1 14.5 11.2" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/>
            </symbol>

            <symbol id="icon-economia" viewBox="0 0 24 24">
                <path d="M7.5 6.5 A7.5 7.5 0 0 1 18.8 9.2" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/>
                <polyline points="19.2 5.8 19.1 9.5 15.5 9.2" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/>
                <path d="M16.5 17.5 A7.5 7.5 0 0 1 5.2 14.8" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/>
                <polyline points="4.8 18.2 4.9 14.5 8.5 14.8" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/>
                <path d="M12 15 V10.5 M12 12 C12 10.3 13.5 9.2 15 9.5 C14.8 11.2 13.6 12.2 12 12 Z M12 13 C12 11.5 10.6 10.5 9.2 10.8 C9.4 12.3 10.5 13.2 12 13 Z" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
            </symbol>
        </defs>
    </svg>

    <header class="topbar">
        <div class="topbar-inner">
            <div class="brand-left">
                <div class="logos-group" aria-label="Logos institucionais">
                    <img src="/assets/img/ete.png" alt="ETE Maria Eduarda Ramos de Barros">
                    <img src="/assets/img/empodera.png" alt="Empodera CRIA">
                    <img src="/assets/img/cria.png" alt="CRIA">
                    <img src="/assets/img/facepe.png" alt="FACEPE">
                </div>
                <div class="brand-identity">
                    <strong>Empodera CRIA</strong>
                    <span>— <?= e($instituicaoNome) ?></span>
                    <span class="coquette-pill">♀ <?= e($rotuloPerfil) ?></span>
                </div>
            </div>

            <div class="user-right">
                <span><?= e($nome) ?></span>
                <?php if ($email !== ''): ?>
                    <span class="user-email">(<?= e($email) ?>)</span>
                <?php endif; ?>
                <a href="/logout.php" class="btn-sair">Sair</a>
            </div>
        </div>
    </header>

    <main id="dashboard-root" class="container">
        <section class="welcome-frame" aria-label="Boas-vindas">
            <div>
                <div class="bow-tag">
                    <svg class="bow-icon" aria-hidden="true"><use href="#coquette-bow"/></svg>
                    <span><?= e($sigla !== '' ? $sigla : $instituicaoNome) ?></span>
                </div>
                <h1>Olá, <em><?= e($nome) ?></em>!</h1>
                <p>Acesse com privacidade os serviços de assistência social, psicologia escolar e economia circular da sua instituição.</p>
            </div>

            <div class="note-card" aria-live="polite">
                <div class="note-card-head">
                    <small id="spot-tag">ESPAÇO ACOLHEDOR</small>
                    <svg class="card-bow" aria-hidden="true"><use href="#coquette-bow"/></svg>
                </div>
                <strong id="spot-title">Escolha um serviço abaixo</strong>
                <span id="spot-desc">Passe o cursor sobre os cartões ou use as teclas 1, 2 e 3 para navegar com delicadeza e rapidez.</span>
            </div>
        </section>

        <div class="toolbar">
            <div class="search-wrap">
                <input type="search" id="filtro-servicos" placeholder="Buscar serviço (absorventes, acolhimento, troca)..." aria-label="Buscar serviço">
            </div>
            <button type="button" class="btn-toggle" id="btn-detalhes" aria-pressed="false">Mostrar detalhes nos cartões</button>
        </div>

        <section class="modules-grid" aria-label="Módulos disponíveis">
            <article
                class="coquette-card"
                data-href="/absorventes.php"
                data-search="assistencia social absorvente retirada estoque"
                data-tag="01 • ASSISTÊNCIA SOCIAL"
                data-title="Espaço de Absorventes"
                data-desc="Solicitação discreta, consulta de estoque disponível e local de retirada na escola."
            >
                <div>
                    <div class="card-top">
                        <span class="chapter-badge">01 • Cuidado</span>
                        <span class="module-emblem" aria-hidden="true">
                            <svg><use href="#icon-absorvente"/></svg>
                        </span>
                    </div>
                    <h2>Assistência Social</h2>
                    <p>Consulte discretamente a disponibilidade, datas, horários e locais de retirada de absorventes.</p>
                    <div class="card-extra">
                        <?php if ($estoqueQtd !== null): ?>
                            Estoque na unidade: <strong><?= $estoqueQtd ?> un.</strong>
                            <?php if ($proximaData !== ''): ?> • Próxima data: <strong><?= e($proximaData) ?></strong><?php endif; ?>
                        <?php else: ?>
                            Retirada sigilosa sem exposição em sala de aula.
                        <?php endif; ?>
                    </div>
                </div>
                <div class="card-actions">
                    <a href="/absorventes.php" class="btn-ribbon">Consultar retirada</a>
                </div>
            </article>

            <article
                class="coquette-card"
                data-href="/modulos/psicologia.php"
                data-search="psicologia escolar clinico sensor porta livre ocupado"
                data-tag="02 • PSICOLOGIA ESCOLAR"
                data-title="Psicologia Escolar"
                data-desc="Diferenças entre psicólogo escolar e clínico, sem agendamento clínico, e status em tempo real da porta da sala."
            >
                <div>
                    <div class="card-top">
                        <span class="chapter-badge">02 • Psicologia</span>
                        <span class="module-emblem" aria-hidden="true">
                            <svg><use href="#icon-psicologia"/></svg>
                        </span>
                    </div>
                    <h2>Psicologia Escolar</h2>
                    <p>Entenda a atuação escolar e clínica, sem agendamento de consultório, e veja se a porta da sala está livre ou ocupada.</p>
                    <div class="card-extra">
                        Monitoramento da porta via sensor e esclarecimento institucional sobre psicologia escolar.
                    </div>
                </div>
                <div class="card-actions">
                    <a href="/modulos/psicologia.php" class="btn-ribbon">Ver psicologia e porta</a>
                </div>
            </article>

            <article
                class="coquette-card"
                data-href="/modulos/economia_circular.php"
                data-search="economia circular marketplace troca venda doacao"
                data-tag="03 • COMUNIDADE"
                data-title="Economia Circular"
                data-desc="Publique itens para troca, venda ou doação e acompanhe o catálogo da unidade."
            >
                <div>
                    <div class="card-top">
                        <span class="chapter-badge">03 • Partilha</span>
                        <span class="module-emblem" aria-hidden="true">
                            <svg><use href="#icon-economia"/></svg>
                        </span>
                    </div>
                    <h2>Economia Circular</h2>
                    <p>Publique itens para troca, venda ou doação, filtre o catálogo e acompanhe o status dos seus anúncios.</p>
                    <div class="card-extra">
                        Trocas e doações sustentáveis dentro da comunidade escolar.
                    </div>
                </div>
                <div class="card-actions">
                    <a href="/modulos/economia_circular.php" class="btn-ribbon">Abrir marketplace</a>
                </div>
            </article>

            <div class="empty-state" id="vazio-servicos" hidden>
                Nenhum serviço encontrado para a busca informada.
            </div>
        </section>

        <footer class="footer-ribbon">
            <div><strong>Privacidade garantida:</strong> solicitações e agendamentos sem exposição em sala de aula.</div>
            <div>
                <?php if ($localRetirada !== ''): ?>
                    <strong>Ponto discreto:</strong> <?= e($localRetirada) ?>
                <?php elseif ($totalRetiradas !== null): ?>
                    <strong>Registros:</strong> <?= $totalRetiradas ?> retirada(s)
                <?php else: ?>
                    <strong>Instituição:</strong> <?= e($instituicaoNome) ?>
                <?php endif; ?>
            </div>
        </footer>
    </main>

    <script>
        const root = document.getElementById('dashboard-root');
        const inputBusca = document.getElementById('filtro-servicos');
        const cards = Array.from(document.querySelectorAll('.coquette-card'));
        const estadoVazio = document.getElementById('vazio-servicos');
        const btnDetalhes = document.getElementById('btn-detalhes');
        const spotTag = document.getElementById('spot-tag');
        const spotTitle = document.getElementById('spot-title');
        const spotDesc = document.getElementById('spot-desc');

        function atualizarDestaque(card) {
            cards.forEach((c) => c.classList.toggle('is-active', c === card));
            if (card && spotTag && spotTitle && spotDesc) {
                spotTag.textContent = card.dataset.tag || 'MÓDULO';
                spotTitle.textContent = card.dataset.title || '';
                spotDesc.textContent = card.dataset.desc || '';
            }
        }

        cards.forEach((card) => {
            card.addEventListener('mouseenter', () => atualizarDestaque(card));
            card.addEventListener('focusin', () => atualizarDestaque(card));
        });

        if (inputBusca) {
            inputBusca.addEventListener('input', () => {
                const termo = inputBusca.value.trim().toLowerCase();
                let ativos = 0;

                cards.forEach((card) => {
                    const conteudo = (card.textContent + ' ' + (card.dataset.search || '')).toLowerCase();
                    const visivel = termo === '' || conteudo.includes(termo);
                    card.hidden = !visivel;
                    if (visivel) ativos++;
                });

                if (estadoVazio) estadoVazio.hidden = ativos > 0;
            });
        }

        if (btnDetalhes && root) {
            btnDetalhes.addEventListener('click', () => {
                const ativo = btnDetalhes.getAttribute('aria-pressed') === 'true';
                btnDetalhes.setAttribute('aria-pressed', ativo ? 'false' : 'true');
                root.classList.toggle('show-details', !ativo);
            });
        }

        document.addEventListener('keydown', (e) => {
            const tag = (document.activeElement && document.activeElement.tagName) || '';
            const digitando = tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT';

            if (!digitando && e.key === '/') {
                e.preventDefault();
                if (inputBusca) inputBusca.focus();
                return;
            }

            if (!digitando && ['1', '2', '3'].includes(e.key)) {
                const idx = parseInt(e.key, 10) - 1;
                const alvo = cards[idx];
                if (alvo && alvo.dataset.href) {
                    atualizarDestaque(alvo);
                    window.location.href = alvo.dataset.href;
                }
            }
        });
    </script>
</body>
</html>
