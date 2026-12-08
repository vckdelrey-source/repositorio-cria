<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/auth.php';

$usuario = exigirLogin();
$pdo = getDB();

$perfil = (string) ($usuario['perfil'] ?? 'educando');
$nome = (string) ($usuario['nome'] ?? '');
$email = (string) ($usuario['email_institucional'] ?? '');
$instituicaoNome = (string) ($usuario['instituicao_nome'] ?? '');

$rotuloPerfil = $perfil === 'gestao' ? 'Gestão' : 'Educando';

$statusPorta = 'livre';
$origemSensor = 'padrao';
$atualizadoEm = '';

try {
    $stmt = $pdo->query("SELECT status_porta, origem, DATE_FORMAT(atualizado_em, '%d/%m/%Y %H:%i:%s') AS atualizado_em FROM status_sala_psicologia WHERE id = 1");
    $row = $stmt->fetch();
    if ($row !== false) {
        $statusPorta = ((string) ($row['status_porta'] ?? 'livre')) === 'ocupado' ? 'ocupado' : 'livre';
        $origemSensor = (string) ($row['origem'] ?? 'sensor_porta');
        $atualizadoEm = (string) ($row['atualizado_em'] ?? '');
    }
} catch (Throwable $e) {
    // Mantém leitura via JavaScript no endpoint /api/sensor_porta.php
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Psicologia Escolar — Empodera CRIA</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,600;0,700;1,600;1,700&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --bg-ice: #f4f9ff;
            --bg-white: #ffffff;
            --bg-sky: #e6f2ff;
            --bg-frost: #dbeafe;
            --bg-periwinkle: #eef4ff;
            --ink-navy: #102a54;
            --ink-body: #2c4770;
            --ink-soft: #5c769c;
            --lace-border: #bdd7f5;
            --lace-strong: #7fb2eb;
            --azure-main: #1d63dc;
            --azure-deep: #144399;
            --sapphire-soft: #2b4c7e;
            --shadow-blue: 0 10px 30px rgba(29, 99, 220, 0.08), 0 2px 8px rgba(16, 42, 84, 0.04);
            --livre-bg: #dcfce7;
            --livre-text: #166534;
            --livre-border: #86efac;
            --ocupado-bg: #fee2e2;
            --ocupado-text: #991b1b;
            --ocupado-border: #fca5a5;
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

                @keyframes blinkGreen {
            0%, 100% {
                background: #4ade80;
                box-shadow: 0 0 8px rgba(74, 222, 128, 0.9);
            }
            50% {
                background: #15803d;
                box-shadow: 0 0 6px rgba(21, 128, 61, 0.85);
            }
        }

        @keyframes blinkRed {
            0%, 100% {
                background: #f87171;
                box-shadow: 0 0 8px rgba(248, 113, 113, 0.9);
            }
            50% {
                background: #b91c1c;
                box-shadow: 0 0 8px rgba(185, 28, 28, 0.95);
            }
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
            color: var(--ink-navy);
            background-color: var(--bg-ice);
            background-image:
                radial-gradient(circle at 20px 20px, rgba(127, 178, 235, 0.22) 1.3px, transparent 1.4px),
                radial-gradient(circle at 90% 4%, rgba(59, 130, 246, 0.12), transparent 36%),
                radial-gradient(circle at 8% 22%, rgba(96, 165, 250, 0.12), transparent 38%),
                radial-gradient(circle at 50% 96%, rgba(147, 197, 253, 0.14), transparent 42%);
            background-size: 38px 38px, 100% 100%, 100% 100%, 100% 100%;
            -webkit-font-smoothing: antialiased;
        }

        :focus-visible {
            outline: 2px solid var(--azure-main);
            outline-offset: 2px;
        }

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
            color: var(--azure-main);
            flex-shrink: 0;
        }

        .brand-identity strong {
            font-family: 'Cormorant Garamond', Georgia, serif;
            font-size: 1.42rem;
            font-weight: 700;
            color: var(--ink-navy);
        }

        .brand-identity span {
            color: var(--ink-body);
            font-weight: 500;
        }

        .blue-pill {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            font-size: 0.75rem;
            font-weight: 700;
            color: var(--azure-main);
            background: var(--bg-sky);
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
            color: var(--sapphire-soft);
            font-weight: 700;
            text-decoration: none;
            padding: 7px 15px;
            border-radius: 999px;
            border: 1.5px solid #93c5fd;
            background: var(--bg-periwinkle);
            transition: all 0.18s ease;
        }

        .btn-nav:hover {
            background: var(--bg-frost);
            border-color: var(--sapphire-soft);
        }

        .btn-sair {
            color: var(--azure-main);
            font-weight: 700;
            text-decoration: none;
            padding: 7px 15px;
            border-radius: 999px;
            border: 1.5px solid var(--lace-strong);
            background: var(--bg-white);
            transition: all 0.18s ease;
        }

        .btn-sair:hover {
            background: var(--azure-main);
            border-color: var(--azure-main);
            color: #ffffff;
        }

        .container {
            max-width: 1160px;
            margin: 0 auto;
            padding: 30px 24px 64px;
            display: grid;
            gap: 24px;
        }

        .blue-divider {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 12px;
            color: var(--lace-strong);
            margin: -4px 0;
        }

        .blue-divider::before,
        .blue-divider::after {
            content: "";
            height: 1px;
            flex: 1;
            max-width: 240px;
            background: linear-gradient(90deg, transparent, var(--lace-strong), transparent);
        }

        .blue-divider svg {
            width: 24px;
            height: 17px;
            color: var(--azure-main);
        }

        .hero-card {
            background: var(--bg-white);
            border: 1.5px solid var(--lace-border);
            border-radius: 26px;
            padding: 30px 32px;
            box-shadow: var(--shadow-blue);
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
            border: 1px solid rgba(127, 178, 235, 0.45);
            border-radius: 20px;
            pointer-events: none;
        }

        .corner-bow {
            position: absolute;
            top: 14px;
            right: 18px;
            width: 26px;
            height: 18px;
            color: var(--azure-main);
            opacity: 0.78;
            z-index: 2;
        }

        .hero-card:hover .corner-bow,
        .blue-panel:hover .corner-bow {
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
            color: var(--azure-main);
            background: var(--bg-sky);
            border: 1px solid var(--lace-strong);
            padding: 4px 13px;
            border-radius: 999px;
            margin-bottom: 10px;
        }

        .psi-symbol {
            font-family: 'Cormorant Garamond', Georgia, serif;
            font-size: 1.15rem;
            font-weight: 700;
            line-height: 1;
        }

        .hero-card h1 {
            margin: 0 0 8px;
            font-family: 'Cormorant Garamond', Georgia, serif;
            font-size: clamp(2rem, 3.4vw, 2.6rem);
            font-weight: 700;
            color: var(--ink-navy);
            line-height: 1.08;
        }

        .hero-card h1 em {
            font-style: italic;
            color: var(--azure-main);
        }

        .hero-card p {
            margin: 0;
            font-size: 0.94rem;
            color: var(--ink-body);
            line-height: 1.58;
        }

        .status-box {
            background: linear-gradient(145deg, var(--bg-sky) 0%, var(--bg-periwinkle) 100%);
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
            color: var(--sapphire-soft);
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
            color: var(--azure-main);
            box-shadow: 0 3px 10px rgba(29, 99, 220, 0.12);
        }

        .hero-card:hover .emblem-circle {
            animation: iconPop 0.45s ease forwards;
        }

        .door-status-row {
            display: flex;
            align-items: center;
            gap: 16px;
        }

        .door-mini-stage {
            width: 64px;
            height: 86px;
            perspective: 420px;
            flex-shrink: 0;
        }

        .door-mini-frame {
            width: 100%;
            height: 100%;
            border: 3.5px solid var(--ink-navy);
            border-bottom: none;
            border-radius: 8px 8px 0 0;
            background: #1e293b;
            position: relative;
            overflow: hidden;
        }

        .door-mini-light {
            position: absolute;
            inset: 0;
            background: linear-gradient(180deg, #dcfce7 0%, #4ade80 100%);
            opacity: 0.95;
            transition: opacity 0.4s ease;
        }

        .is-ocupado .door-mini-light {
            background: linear-gradient(180deg, #475569 0%, #1e293b 100%);
            opacity: 1;
        }

        .door-mini-leaf {
            position: absolute;
            inset: 0;
            background: linear-gradient(160deg, #93c5fd 0%, #60a5fa 100%);
            transform-origin: left center;
            transform: rotateY(-42deg);
            transition: transform 0.6s cubic-bezier(0.22, 1, 0.36, 1), background 0.35s ease;
            border-right: 2px solid #22c55e;
            display: flex;
            align-items: center;
            justify-content: flex-end;
            padding-right: 6px;
        }

        .is-ocupado .door-mini-leaf {
            transform: rotateY(0deg);
            background: linear-gradient(160deg, #60a5fa 0%, #3b82f6 100%);
            border-right: 2px solid #ef4444;
        }

        .door-mini-knob {
            width: 6px;
            height: 6px;
            border-radius: 50%;
            background: #ffffff;
        }

                .sensor-led-dot {
            position: absolute;
            top: 8px;
            left: 8px;
            width: 12px;
            height: 12px;
            border-radius: 50%;
            background: #4ade80;
            border: 2px solid #ffffff;
            animation: blinkGreen 1.2s ease-in-out infinite;
            z-index: 2;
        }

        .is-ocupado .sensor-led-dot {
            background: #f87171;
            border: 2px solid #ffffff;
            animation: blinkRed 1.2s ease-in-out infinite;
        }

        .status-badge {
            display: inline-flex;
            align-items: center;
            padding: 5px 13px;
            border-radius: 999px;
            font-size: 0.92rem;
            font-weight: 700;
            margin-bottom: 6px;
        }

        .status-badge.livre {
            background: var(--livre-bg);
            color: var(--livre-text);
            border: 1px solid var(--livre-border);
        }

        .status-badge.ocupado {
            background: var(--ocupado-bg);
            color: var(--ocupado-text);
            border: 1px solid var(--ocupado-border);
        }

        .status-meta {
            font-size: 0.8rem;
            color: var(--ink-soft);
        }

        .sensor-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
        }

        .btn-azure {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            padding: 9px 18px;
            border: 0;
            border-radius: 999px;
            background: linear-gradient(135deg, var(--azure-main) 0%, #2563eb 100%);
            color: #ffffff;
            font-family: inherit;
            font-size: 0.85rem;
            font-weight: 700;
            cursor: pointer;
            box-shadow: 0 4px 12px rgba(29, 99, 220, 0.22);
            transition: transform 0.16s ease, filter 0.16s ease;
        }

        .btn-azure:hover {
            filter: brightness(1.06);
            transform: translateY(-1px);
        }

        .btn-soft {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 8px 14px;
            border-radius: 999px;
            border: 1px solid var(--lace-strong);
            background: var(--bg-white);
            color: var(--ink-navy);
            font-family: inherit;
            font-size: 0.8rem;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.16s ease;
        }

        .btn-soft:hover {
            background: var(--bg-sky);
        }

        .blue-panel {
            background: var(--bg-white);
            border: 1.5px solid var(--lace-border);
            border-radius: 24px;
            padding: 26px 28px;
            box-shadow: var(--shadow-blue);
            position: relative;
            animation: floatIn 0.52s ease 0.06s both;
        }

        .blue-panel::before {
            content: "";
            position: absolute;
            inset: 7px;
            border: 1px solid rgba(189, 215, 245, 0.55);
            border-radius: 18px;
            pointer-events: none;
        }

        .blue-panel h2 {
            margin: 0 0 6px;
            font-family: 'Cormorant Garamond', Georgia, serif;
            font-size: 1.62rem;
            font-weight: 700;
            color: var(--ink-navy);
            position: relative;
            z-index: 1;
        }

        .panel-sub {
            margin: 0 0 20px;
            font-size: 0.88rem;
            color: var(--ink-body);
            line-height: 1.5;
            position: relative;
            z-index: 1;
        }

        .compare-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 18px;
            position: relative;
            z-index: 1;
        }

        @media (max-width: 760px) {
            .compare-grid { grid-template-columns: 1fr; }
        }

        .compare-card {
            background: linear-gradient(145deg, var(--bg-ice) 0%, var(--bg-periwinkle) 100%);
            border: 1.5px solid var(--lace-border);
            border-radius: 20px;
            padding: 20px 22px;
        }

        .compare-card h3 {
            margin: 0 0 10px;
            font-family: 'Cormorant Garamond', Georgia, serif;
            font-size: 1.38rem;
            font-weight: 700;
            color: var(--ink-navy);
        }

        .compare-card ul {
            margin: 0;
            padding-left: 18px;
            color: var(--ink-body);
            font-size: 0.9rem;
            line-height: 1.62;
        }

        .compare-card li + li {
            margin-top: 6px;
        }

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
            color: var(--ink-navy);
        }
    </style>
</head>
<body>
    <svg width="0" height="0" style="position:absolute" aria-hidden="true">
        <defs>
            <symbol id="blue-bow" viewBox="0 0 32 22">
                <path d="M16 11 C11 4, 3 3, 3 9 C3 14, 10 14, 16 11 Z" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                <path d="M16 11 C21 4, 29 3, 29 9 C29 14, 22 14, 16 11 Z" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                <path d="M14 12 L10 20 M18 12 L22 20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/>
                <circle cx="16" cy="11" r="2.2" fill="currentColor"/>
            </symbol>
        </defs>
    </svg>

    <header class="topbar">
        <div class="topbar-inner">
            <div class="brand-identity">
                <svg class="brand-bow" aria-hidden="true"><use href="#blue-bow"/></svg>
                <strong>Empodera CRIA</strong>
                <span>— <?= e($instituicaoNome) ?></span>
                <span class="blue-pill"><span class="psi-symbol">Ψ</span> <?= e($rotuloPerfil) ?></span>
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
        <section id="heroDoorCard" class="hero-card <?= $statusPorta === 'ocupado' ? 'is-ocupado' : '' ?>" aria-label="Psicologia Escolar">
            <svg class="corner-bow" aria-hidden="true"><use href="#blue-bow"/></svg>

            <div>
                <div class="hero-badge">
                    <span class="psi-symbol" aria-hidden="true">Ψ</span>
                    <span>Psicologia Escolar</span>
                </div>
                <h1>Sala da <em>Psicologia</em></h1>
                <p>Acompanhamento do estado da porta via sensor e distinção objetiva entre a atuação do psicólogo escolar e do psicólogo clínico, sem agendamento clínico na unidade.</p>
            </div>

            <div class="status-box">
                <div class="status-top">
                    <small>Sensor da Porta</small>
                    <span class="emblem-circle" aria-hidden="true">
                        <span class="psi-symbol">Ψ</span>
                    </span>
                </div>

                <div class="door-status-row">
                    <div class="door-mini-stage" aria-hidden="true">
                        <div class="door-mini-frame">
                            <div class="door-mini-light"></div>
                            <div class="sensor-led-dot"></div>
                            <div class="door-mini-leaf">
                                <div class="door-mini-knob"></div>
                            </div>
                        </div>
                    </div>

                    <div>
                        <div id="statusBadge" class="status-badge <?= $statusPorta === 'ocupado' ? 'ocupado' : 'livre' ?>">
                            <?= $statusPorta === 'ocupado' ? 'Ocupado — Porta fechada' : 'Livre — Porta aberta' ?>
                        </div>
                        <div id="statusMeta" class="status-meta">
                            <?= $atualizadoEm !== '' ? 'Leitura em tempo real, última atualização: ' . e($atualizadoEm) : 'Leitura em tempo real, última atualização: sincronizando...' ?>
                        </div>
                    </div>
                </div>

                <div class="sensor-actions">
                    <button type="button" class="btn-azure" onclick="consultarSensor(true)">Verificar porta</button>
                    <button type="button" class="btn-soft" onclick="simularSensor('livre')">Livre</button>
                    <button type="button" class="btn-soft" onclick="simularSensor('ocupado')">Ocupado</button>
                </div>
            </div>
        </section>

        <div class="blue-divider" aria-hidden="true">
            <svg><use href="#blue-bow"/></svg>
        </div>

        <section class="blue-panel" aria-label="Psicólogo Escolar e Psicólogo Clínico">
            <svg class="corner-bow" aria-hidden="true"><use href="#blue-bow"/></svg>
            <h2>Psicólogo Escolar vs. Psicólogo Clínico</h2>
            <p class="panel-sub">Por se tratar de atuação no contexto escolar, esta área não realiza agendamentos clínicos de consultório.</p>

            <div class="compare-grid">
                <article class="compare-card">
                    <h3>Psicólogo Escolar</h3>
                    <ul>
                        <li>Atua no espaço educativo com foco preventivo, institucional e coletivo.</li>
                        <li>Acompanha dinâmicas da comunidade escolar e processos de aprendizagem e convivência.</li>
                        <li>Articula com a equipe da escola e com a rede de serviços quando necessário.</li>
                        <li>Não atua mediante agendamento clínico contínuo nos moldes de consultório.</li>
                    </ul>
                </article>

                <article class="compare-card">
                    <h3>Psicólogo Clínico</h3>
                    <ul>
                        <li>Atua com foco terapêutico individual e acompanhamento contínuo.</li>
                        <li>Realiza avaliação clínica, diagnóstico psicológico e psicoterapia.</li>
                        <li>Exerce a prática em consultórios, clínicas ou serviços de saúde especializados.</li>
                        <li>Costuma atender por sessões periódicas previamente agendadas.</li>
                    </ul>
                </article>
            </div>
        </section>

        <footer class="footer-ribbon">
            <div><strong>Psicologia Escolar:</strong> consulta do status da porta e informações institucionais.</div>
            <div><strong>Instituição:</strong> <?= e($instituicaoNome) ?></div>
        </footer>
    </main>

    <script>
                function formatarHoraAtual() {
            const d = new Date();
            const pad = (n) => String(n).padStart(2, "0");
            return `${pad(d.getDate())}/${pad(d.getMonth() + 1)}/${d.getFullYear()} ${pad(d.getHours())}:${pad(d.getMinutes())}:${pad(d.getSeconds())}`;
        }

        async function consultarSensor(atualizarHorarioBotao = false) {
            const badge = document.getElementById("statusBadge");
            const meta = document.getElementById("statusMeta");
            const card = document.getElementById("heroDoorCard");

            try {
                const res = await fetch("/api/sensor_porta.php");
                const data = await res.json();

                if (data.status_porta === "ocupado") {
                    card.classList.add("is-ocupado");
                    badge.className = "status-badge ocupado";
                    badge.textContent = "Ocupado — Porta fechada";
                } else {
                    card.classList.remove("is-ocupado");
                    badge.className = "status-badge livre";
                    badge.textContent = "Livre — Porta aberta";
                }

                const horaExibida = atualizarHorarioBotao ? formatarHoraAtual() : (data.atualizado_em || formatarHoraAtual());
                meta.textContent = `Leitura em tempo real, última atualização: ${horaExibida}`;
            } catch (err) {
                badge.className = "status-badge ocupado";
                badge.textContent = "Indisponível — Erro no sensor";
                meta.textContent = `Leitura em tempo real, última atualização: ${formatarHoraAtual()}`;
            }
        }

        async function simularSensor(estado) {
            await fetch(`/api/sensor_porta.php?token=cria_porta_2026&estado=${estado}&origem=painel_web`);
            consultarSensor(true);
        }

        consultarSensor(false);
        setInterval(() => consultarSensor(false), 5000);
    </script>
</body>
</html>
