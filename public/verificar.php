<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/verificacao.php';

if (usuarioAtual()) {
    header('Location: /dashboard.php');
    exit;
}

$pdo = getDB();
$email = strtolower(trim((string) ($_POST['email'] ?? $_GET['email'] ?? '')));
$enviado = isset($_GET['enviado']);
$erro = '';
$sucesso = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $acao = (string) ($_POST['acao'] ?? 'validar');

    if ($email === '' || resolverPerfilPorDominio($email) === null) {
        $erro = 'Informe um e-mail @aluno.educacao.pe.gov.br ou @adm.educacao.pe.gov.br válido.';
    } elseif ($acao === 'reenviar') {
        $stmt = $pdo->prepare("
            SELECT u.id, u.nome, u.email_verificado, i.nome AS instituicao_nome, i.sigla
            FROM usuarios u
            INNER JOIN instituicoes i ON i.id = u.instituicao_id
            WHERE LOWER(u.email_institucional) = :email
            LIMIT 1
        ");
        $stmt->execute([':email' => $email]);
        $user = $stmt->fetch();

        if (!$user) {
            $erro = 'E-mail não encontrado. Faça o cadastro primeiro.';
        } elseif ((int) $user['email_verificado'] === 1) {
            $sucesso = 'Este e-mail já está verificado. Você já pode entrar.';
        } else {
            $perfil = resolverPerfilPorDominio($email) ?? 'educando';
            $codigo = gerarCodigoPorPerfil($perfil);
            $codigoHash = password_hash($codigo, PASSWORD_DEFAULT);
            $expiraEm = (new DateTimeImmutable('+15 minutes'))->format('Y-m-d H:i:s');

            $stmtUpd = $pdo->prepare("
                UPDATE usuarios
                SET perfil = :perfil,
                    codigo_verificacao_hash = :cod_hash,
                    codigo_tipo = :cod_tipo,
                    codigo_expira_em = :expira_em
                WHERE id = :id
            ");
            $stmtUpd->execute([
                ':perfil' => $perfil,
                ':cod_hash' => $codigoHash,
                ':cod_tipo' => $perfil,
                ':expira_em' => $expiraEm,
                ':id' => (int) $user['id'],
            ]);

            enviarEmailVerificacao(
                $email,
                (string) $user['nome'],
                $perfil,
                $codigo,
                (string) $user['instituicao_nome'],
                (string) $user['sigla']
            );
            $sucesso = 'Novo código enviado para o e-mail informado (válido por 15 minutos).';
        }
    } else {
        $codigoDigitado = strtoupper(trim((string) ($_POST['codigo'] ?? '')));

        if ($codigoDigitado === '') {
            $erro = 'Digite o código enviado para o seu e-mail.';
        } else {
            $stmt = $pdo->prepare("
                SELECT id, email_verificado, codigo_verificacao_hash, codigo_expira_em
                FROM usuarios
                WHERE LOWER(email_institucional) = :email
                LIMIT 1
            ");
            $stmt->execute([':email' => $email]);
            $user = $stmt->fetch();

            if (!$user) {
                $erro = 'E-mail não encontrado. Faça o cadastro primeiro.';
            } elseif ((int) $user['email_verificado'] === 1) {
                $sucesso = 'Conta já verificada e liberada. Faça login na tela inicial.';
            } else {
                $expira = (string) ($user['codigo_expira_em'] ?? '');
                $hashSalvo = (string) ($user['codigo_verificacao_hash'] ?? '');
                $naoExpirado = $expira !== '' && strtotime($expira) >= time();

                if ($hashSalvo === '' || !$naoExpirado) {
                    $erro = 'Código expirado ou inexistente. Clique em "Reenviar código".';
                } elseif (!password_verify($codigoDigitado, $hashSalvo)) {
                    $erro = 'Código inválido. Confira o código enviado para o seu e-mail.';
                } else {
                    $stmtAtivar = $pdo->prepare("
                        UPDATE usuarios
                        SET ativo = 1,
                            email_verificado = 1,
                            codigo_verificacao_hash = NULL,
                            codigo_tipo = NULL,
                            codigo_expira_em = NULL
                        WHERE id = :id
                    ");
                    $stmtAtivar->execute([':id' => (int) $user['id']]);
                    $sucesso = 'E-mail validado e acesso liberado! Agora você já pode entrar na tela de login.';
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Empodera CRIA — Validar Conta</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Fraunces:ital,opsz,wght@0,9..144,600;0,9..144,700;1,9..144,600;1,9..144,700&family=JetBrains+Mono:wght@600&family=Plus+Jakarta+Sans:ital,wght@0,400;0,500;0,600;0,700;1,400;1,500&display=swap" rel="stylesheet">
    <style>
        :root {
            --fundo-base: #170428;
            --fundo-meio: #2b0747;
            --rosa: #e11d74;
            --rosa-hover: #be125d;
            --rosa-borda: #f5bfe0;
            --rosa-claro: #fce7f3;
            --card-bg: #fffcff;
            --campo-bg: #faf2f8;
            --texto-escuro: #24083b;
            --texto-claro: #fdf4ff;
            --mouse-x: 50%;
            --mouse-y: 50%;
            --mouse-ativo: 0;
        }

        *, *::before, *::after { box-sizing: border-box; }

        body {
            margin: 0;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, sans-serif;
            color: var(--texto-escuro);
            background: linear-gradient(150deg, var(--fundo-base) 0%, var(--fundo-meio) 55%, #420a4f 100%);
            position: relative;
            overflow-x: hidden;
        }

        /* Faixa diagonal estilo Via Láctea com núcleo, braços e faixa de poeira */
        .via-lactea {
            position: fixed;
            inset: -25%;
            pointer-events: none;
            z-index: 0;
            background:
                radial-gradient(ellipse 34% 9% at 52% 50%, rgba(255, 245, 252, 0.24) 0%, rgba(249, 168, 212, 0.16) 45%, transparent 75%),
                radial-gradient(ellipse 74% 24% at 50% 50%, rgba(244, 114, 182, 0.16) 0%, rgba(192, 132, 252, 0.10) 48%, transparent 78%),
                radial-gradient(ellipse 56% 5% at 50% 50.5%, rgba(15, 2, 26, 0.42) 0%, rgba(23, 4, 40, 0.22) 55%, transparent 80%),
                radial-gradient(ellipse 42% 14% at 30% 60%, rgba(232, 121, 249, 0.12) 0%, transparent 72%),
                radial-gradient(ellipse 44% 15% at 72% 40%, rgba(251, 207, 232, 0.13) 0%, transparent 74%);
            transform: rotate(-26deg);
            filter: blur(14px);
        }

        /* Luz suave que acompanha o ponteiro do mouse */
        .brilho-mouse {
            position: fixed;
            inset: 0;
            pointer-events: none;
            z-index: 0;
            opacity: calc(var(--mouse-ativo) * 0.9);
            transition: opacity 0.25s ease;
            background:
                radial-gradient(
                    360px circle at var(--mouse-x) var(--mouse-y),
                    rgba(249, 168, 212, 0.22),
                    rgba(225, 29, 116, 0.11) 42%,
                    transparent 72%
                );
        }

        #campo-cosmico {
            position: fixed;
            inset: 0;
            width: 100%;
            height: 100%;
            pointer-events: none;
            z-index: 0;
        }

        .topo-logos {
            position: relative;
            z-index: 3;
            width: 100%;
            background: #ffffff;
            border-bottom: 3px solid var(--rosa);
            padding: 12px 16px;
            display: flex;
            align-items: center;
            justify-content: flex-start;
            gap: 24px;
            flex-wrap: wrap;
        }

        .topo-logos img {
            height: calc(54px + 1rem);
            width: auto;
            max-width: calc(190px + 1rem);
            object-fit: contain;
            display: block;
            background: #ffffff;
        }

        .centro-validar {
            position: relative;
            z-index: 2;
            flex: 1;
            width: 100%;
            max-width: 500px;
            margin: 0 auto;
            padding: 30px 18px 44px;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
        }

        .cabecalho-validar {
            width: 100%;
            text-align: center;
            color: var(--texto-claro);
            margin-bottom: 18px;
            animation: entradaSuave 0.36s cubic-bezier(0.22, 1, 0.36, 1) both;
        }

        .cabecalho-validar h1 {
            margin: 0 0 6px;
            font-family: 'Fraunces', Georgia, serif;
            font-weight: 700;
            font-style: italic;
            font-size: clamp(2rem, 4.5vw, 2.55rem);
            line-height: 1.08;
            letter-spacing: -0.02em;
            color: #ffffff;
            text-shadow: 0 0 24px rgba(244, 114, 182, 0.35);
        }

        .cabecalho-validar h1 span {
            color: #f9a8d4;
        }

        .cabecalho-validar .sub {
            margin: 0;
            font-size: 0.92rem;
            line-height: 1.5;
            color: var(--rosa-claro);
        }

        .card-validar {
            width: 100%;
            max-width: 440px;
            background: var(--card-bg);
            border: 1.5px solid var(--rosa-borda);
            border-radius: 16px;
            padding: 28px 26px;
            box-shadow: 0 22px 48px rgba(10, 1, 20, 0.55), 0 0 28px rgba(225, 29, 116, 0.14);
            animation: entradaCard 0.44s cubic-bezier(0.22, 1, 0.36, 1) 0.08s both;
        }

        label {
            display: block;
            font-weight: 600;
            font-size: 0.88rem;
            margin: 14px 0 6px;
            color: var(--texto-escuro);
        }

        label:first-of-type {
            margin-top: 0;
        }

        input {
            width: 100%;
            padding: 11px 13px;
            border-radius: 10px;
            border: 1.5px solid #e5b8d8;
            background: var(--campo-bg);
            color: var(--texto-escuro);
            font-family: inherit;
            font-size: 0.95rem;
            transition: border-color 0.16s ease, background-color 0.16s ease, box-shadow 0.16s ease;
        }

        input:hover {
            border-color: var(--rosa);
        }

        input:focus {
            outline: none;
            background: #ffffff;
            border-color: var(--rosa);
            box-shadow: 0 0 0 3px rgba(225, 29, 116, 0.18), 0 0 14px rgba(244, 114, 182, 0.22);
        }

        input#codigo {
            font-family: 'JetBrains Mono', monospace;
            text-transform: uppercase;
            letter-spacing: 2px;
        }

        button[type="submit"] {
            width: 100%;
            margin-top: 20px;
            padding: 12px 16px;
            border: 0;
            border-radius: 10px;
            background: var(--rosa);
            color: #ffffff;
            font-family: inherit;
            font-weight: 700;
            font-size: 0.96rem;
            cursor: pointer;
            box-shadow: 0 8px 20px rgba(225, 29, 116, 0.32);
            transition: background-color 0.16s ease, box-shadow 0.18s ease, transform 0.14s ease;
        }

        button[type="submit"]:hover {
            background: var(--rosa-hover);
            box-shadow: 0 10px 26px rgba(225, 29, 116, 0.48), 0 0 18px rgba(249, 168, 212, 0.35);
            transform: translateY(-1px);
        }

        button[type="submit"]:active {
            transform: translateY(0);
        }

        button.btn-sec {
            background: #fce7f3;
            color: #9d174d;
            border: 1px solid #f472b6;
            box-shadow: none;
            margin-top: 10px;
        }

        button.btn-sec:hover {
            background: #fbcfe8;
            box-shadow: none;
        }

        .erro {
            background: #fff1f7;
            color: #9d174d;
            border: 1px solid #f472b6;
            border-left: 4px solid var(--rosa);
            padding: 10px 12px;
            border-radius: 8px;
            margin-bottom: 14px;
            font-size: 0.88rem;
            font-weight: 500;
            animation: entradaSuave 0.25s ease both;
        }

        .sucesso {
            background: #fdf4ff;
            color: #4a044e;
            border: 1px solid #e879f9;
            border-left: 4px solid #c026d3;
            padding: 10px 12px;
            border-radius: 8px;
            margin-bottom: 14px;
            font-size: 0.88rem;
            font-weight: 500;
            animation: entradaSuave 0.25s ease both;
        }

        .links {
            margin-top: 16px;
            padding-top: 14px;
            border-top: 1px solid #f2d5e8;
            display: flex;
            justify-content: space-between;
            gap: 12px;
            font-size: 0.88rem;
        }

        .links a {
            color: var(--rosa-hover);
            font-weight: 600;
            text-decoration: none;
        }

        .links a:hover {
            text-decoration: underline;
        }

        @keyframes entradaSuave {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }

        @keyframes entradaCard {
            from { opacity: 0; transform: translateY(14px) scale(0.985); }
            to { opacity: 1; transform: translateY(0) scale(1); }
        }

        @media (prefers-reduced-motion: reduce) {
            .cabecalho-validar,
            .card-validar,
            .erro,
            .sucesso {
                animation: none !important;
            }
            .brilho-mouse,
            input,
            button[type="submit"] {
                transition: none !important;
            }
        }
    </style>
</head>
<body>
    <div class="via-lactea" aria-hidden="true"></div>
    <div class="brilho-mouse" aria-hidden="true"></div>
    <canvas id="campo-cosmico" aria-hidden="true"></canvas>

    <header class="topo-logos" aria-label="Logos institucionais">
        <img src="/assets/img/ete.png" alt="ETE Maria Eduarda Ramos de Barros">
        <img src="/assets/img/empodera.png" alt="Espaço Empodera CRIA">
        <img src="/assets/img/cria.png" alt="CRIA - Espaço de Inovação e Criação">
        <img src="/assets/img/facepe.png" alt="FACEPE">
    </header>

    <main class="centro-validar">
        <section class="cabecalho-validar">
            <h1>Validar <span>conta</span></h1>
            <p class="sub">Digite o código enviado no seu e-mail educacional para liberar o acesso.</p>
        </section>

        <section class="card-validar">
            <?php if ($enviado && $erro === '' && $sucesso === ''): ?>
                <div class="sucesso">Código enviado para o seu e-mail. Verifique sua caixa de entrada ou spam.</div>
            <?php endif; ?>
            <?php if ($erro !== ''): ?>
                <div class="erro"><?= e($erro) ?></div>
            <?php endif; ?>
            <?php if ($sucesso !== ''): ?>
                <div class="sucesso"><?= e($sucesso) ?></div>
            <?php endif; ?>

            <form method="POST">
                <label for="email">E-mail educacional</label>
                <input id="email" type="email" name="email" value="<?= e($email) ?>" required>

                <label for="codigo">Código de verificação</label>
                <input id="codigo" type="text" name="codigo" placeholder="Ex.: 123456 ou GEST-A1B2C3">

                <button type="submit" name="acao" value="validar">Liberar acesso</button>
                <button type="submit" name="acao" value="reenviar" class="btn-sec" formnovalidate>Reenviar código</button>
            </form>

            <div class="links">
                <a href="/cadastro.php<?= $email !== '' ? '?email=' . urlencode($email) : '' ?>">Novo cadastro</a>
                <a href="/index.php">Ir para o login</a>
            </div>
        </section>
    </main>

    <script>
        const movimentoReduzido = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        const canvas = document.getElementById('campo-cosmico');
        const ctx = canvas.getContext('2d');
        const ponteiro = { x: window.innerWidth * 0.5, y: window.innerHeight * 0.5, ativo: false };

        let largura = 0;
        let altura = 0;
        let poeiraCosmica = [];
        let brilhosSuaves = [];
        let simbolosFemininos = [];

        function configurarCanvas() {
            const dpr = Math.min(window.devicePixelRatio || 1, 2);
            largura = window.innerWidth;
            altura = window.innerHeight;
            canvas.width = Math.floor(largura * dpr);
            canvas.height = Math.floor(altura * dpr);
            ctx.setTransform(dpr, 0, 0, dpr, 0, 0);

            const coresPoeira = ['#ffffff', '#fff5fc', '#fbcfe8', '#f9a8d4', '#e9d5ff'];
            const qtdPoeira = Math.min(260, Math.max(110, Math.floor((largura * altura) / 5800)));
            poeiraCosmica = Array.from({ length: qtdPoeira }, (_, idx) => ({
                x: Math.random() * largura,
                y: Math.random() * altura,
                vx: (Math.random() - 0.5) * 0.24,
                vy: (Math.random() - 0.5) * 0.24,
                raio: 0.6 + Math.random() * 1.45,
                baseAlpha: 0.16 + Math.random() * 0.52,
                cor: coresPoeira[idx % coresPoeira.length],
                fase: Math.random() * Math.PI * 2,
                velFase: 0.015 + Math.random() * 0.025
            }));

            const qtdBrilhos = Math.min(28, Math.max(12, Math.floor((largura * altura) / 48000)));
            brilhosSuaves = Array.from({ length: qtdBrilhos }, () => ({
                x: Math.random() * largura,
                y: Math.random() * altura,
                vx: (Math.random() - 0.5) * 0.2,
                vy: (Math.random() - 0.5) * 0.2,
                raio: 2.2 + Math.random() * 2.6,
                rotacao: Math.random() * Math.PI,
                velRot: (Math.random() - 0.5) * 0.012,
                fase: Math.random() * Math.PI * 2
            }));

            const qtdSimbolos = Math.min(24, Math.max(10, Math.floor((largura * altura) / 55000)));
            simbolosFemininos = Array.from({ length: qtdSimbolos }, () => ({
                x: Math.random() * largura,
                y: Math.random() * altura,
                vx: (Math.random() - 0.5) * 0.26,
                vy: (Math.random() - 0.5) * 0.26,
                raio: 4.5 + Math.random() * 2.5,
                angulo: (Math.random() - 0.5) * 0.45,
                velAng: (Math.random() - 0.5) * 0.008,
                fase: Math.random() * Math.PI * 2
            }));
        }

        function desenharBrilhoEstrela(x, y, raio, alpha, rotacao) {
            ctx.save();
            ctx.translate(x, y);
            ctx.rotate(rotacao);
            ctx.globalAlpha = Math.max(0.1, Math.min(0.9, alpha));
            ctx.strokeStyle = '#fbcfe8';
            ctx.lineWidth = 1.05;
            ctx.beginPath();
            ctx.moveTo(-raio * 2, 0);
            ctx.lineTo(raio * 2, 0);
            ctx.moveTo(0, -raio * 2);
            ctx.lineTo(0, raio * 2);
            ctx.stroke();

            ctx.fillStyle = '#ffffff';
            ctx.beginPath();
            ctx.arc(0, 0, Math.max(1.1, raio * 0.48), 0, Math.PI * 2);
            ctx.fill();
            ctx.restore();
        }

        function desenharSimboloFeminino(x, y, r, ang, alpha) {
            ctx.save();
            ctx.translate(x, y);
            ctx.rotate(ang);
            ctx.globalAlpha = Math.max(0.15, Math.min(0.85, alpha));
            ctx.strokeStyle = 'rgba(249, 168, 212, 0.92)';
            ctx.lineWidth = 1.35;
            ctx.lineCap = 'round';
            ctx.beginPath();
            ctx.arc(0, -r * 0.55, r * 0.82, 0, Math.PI * 2);
            ctx.moveTo(0, r * 0.27);
            ctx.lineTo(0, r * 1.85);
            ctx.moveTo(-r * 0.68, r * 1.18);
            ctx.lineTo(r * 0.68, r * 1.18);
            ctx.stroke();
            ctx.restore();
        }

        function moverComRepulsao(item, velocidadeBase) {
            if (movimentoReduzido) return 0;

            item.x += item.vx;
            item.y += item.vy;
            item.fase += velocidadeBase;

            if (item.x < -24) item.x = largura + 20;
            if (item.x > largura + 24) item.x = -20;
            if (item.y < -24) item.y = altura + 20;
            if (item.y > altura + 24) item.y = -20;

            let impulso = 0;
            if (ponteiro.ativo) {
                const dx = item.x - ponteiro.x;
                const dy = item.y - ponteiro.y;
                const d = Math.hypot(dx, dy);
                if (d > 1 && d < 145) {
                    const forca = 1 - d / 145;
                    item.x += (dx / d) * (0.75 * forca + 0.18);
                    item.y += (dy / d) * (0.75 * forca + 0.18);
                    impulso = forca * 0.32;
                }
            }
            return impulso;
        }

        function animar() {
            ctx.clearRect(0, 0, largura, altura);

            for (const est of poeiraCosmica) {
                const impulso = moverComRepulsao(est, est.velFase);
                const cintila = 0.65 + 0.35 * Math.sin(est.fase);
                ctx.globalAlpha = Math.max(0.08, Math.min(0.92, est.baseAlpha * cintila + impulso));
                ctx.fillStyle = est.cor;
                ctx.beginPath();
                ctx.arc(est.x, est.y, est.raio, 0, Math.PI * 2);
                ctx.fill();
            }

            for (const b of brilhosSuaves) {
                const impulso = moverComRepulsao(b, 0.025);
                if (!movimentoReduzido) b.rotacao += b.velRot;
                const onda = 0.5 + 0.5 * Math.sin(b.fase);
                desenharBrilhoEstrela(b.x, b.y, b.raio * (0.8 + onda * 0.25), 0.22 + onda * 0.45 + impulso, b.rotacao);
            }

            for (const s of simbolosFemininos) {
                const impulso = moverComRepulsao(s, 0.022);
                if (!movimentoReduzido) s.angulo += s.velAng;
                const onda = 0.5 + 0.5 * Math.sin(s.fase);
                desenharSimboloFeminino(s.x, s.y, s.raio, s.angulo, 0.28 + onda * 0.42 + impulso);
            }

            ctx.globalAlpha = 1;
            requestAnimationFrame(animar);
        }

        window.addEventListener('resize', configurarCanvas, { passive: true });
        document.addEventListener('pointermove', (e) => {
            ponteiro.x = e.clientX;
            ponteiro.y = e.clientY;
            ponteiro.ativo = true;
            document.documentElement.style.setProperty('--mouse-x', `${e.clientX}px`);
            document.documentElement.style.setProperty('--mouse-y', `${e.clientY}px`);
            document.documentElement.style.setProperty('--mouse-ativo', '1');
        }, { passive: true });

        document.addEventListener('pointerleave', () => {
            ponteiro.ativo = false;
            document.documentElement.style.setProperty('--mouse-ativo', '0');
        }, { passive: true });

        configurarCanvas();
        animar();
    </script>
</body>
</html>
