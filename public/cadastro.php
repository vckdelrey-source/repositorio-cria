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
$instituicoes = $pdo->query("SELECT id, nome, sigla FROM instituicoes WHERE ativa = 1 ORDER BY nome ASC")->fetchAll();
$erro = '';
$nome = '';
$email = '';
$instituicaoId = (int) ($instituicoes[0]['id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $instituicaoId = (int) ($_POST['instituicao_id'] ?? 0);
    $nome = trim((string) ($_POST['nome'] ?? ''));
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $senha = (string) ($_POST['senha'] ?? '');

    $perfil = resolverPerfilPorDominio($email);

    if ($instituicaoId <= 0 || $nome === '' || $email === '' || $senha === '') {
        $erro = 'Preencha a instituição, o nome completo, o e-mail educacional e a senha.';
    } elseif ($perfil === null) {
        $erro = 'Use um e-mail válido terminando em @aluno.educacao.pe.gov.br (estudante) ou @adm.educacao.pe.gov.br (gestão).';
    } elseif (strlen($senha) < 6) {
        $erro = 'A senha deve ter pelo menos 6 caracteres.';
    } else {
        $stmtInst = $pdo->prepare("SELECT id, nome, sigla FROM instituicoes WHERE id = :id AND ativa = 1 LIMIT 1");
        $stmtInst->execute([':id' => $instituicaoId]);
        $inst = $stmtInst->fetch();

        if (!$inst) {
            $erro = 'Instituição inválida ou inativa.';
        } else {
            $codigo = gerarCodigoPorPerfil($perfil);
            $codigoHash = password_hash($codigo, PASSWORD_DEFAULT);
            $expiraEm = (new DateTimeImmutable('+15 minutes'))->format('Y-m-d H:i:s');
            $senhaHash = password_hash($senha, PASSWORD_DEFAULT);

            $stmtExiste = $pdo->prepare("SELECT id, email_verificado FROM usuarios WHERE LOWER(email_institucional) = :email LIMIT 1");
            $stmtExiste->execute([':email' => $email]);
            $existente = $stmtExiste->fetch();

            if ($existente && (int) $existente['email_verificado'] === 1) {
                $erro = 'Este e-mail já está cadastrado e verificado. Faça login na tela inicial.';
            } elseif ($existente) {
                $stmtUpd = $pdo->prepare("
                    UPDATE usuarios
                    SET instituicao_id = :inst_id,
                        nome = :nome,
                        senha_hash = :senha_hash,
                        perfil = :perfil,
                        ativo = 0,
                        email_verificado = 0,
                        codigo_verificacao_hash = :cod_hash,
                        codigo_tipo = :cod_tipo,
                        codigo_expira_em = :expira_em
                    WHERE id = :id
                ");
                $stmtUpd->execute([
                    ':inst_id' => $instituicaoId,
                    ':nome' => $nome,
                    ':senha_hash' => $senhaHash,
                    ':perfil' => $perfil,
                    ':cod_hash' => $codigoHash,
                    ':cod_tipo' => $perfil,
                    ':expira_em' => $expiraEm,
                    ':id' => (int) $existente['id'],
                ]);
                enviarEmailVerificacao($email, $nome, $perfil, $codigo, (string) $inst['nome'], (string) $inst['sigla']);
                header('Location: /verificar.php?email=' . urlencode($email) . '&enviado=1');
                exit;
            } else {
                $stmtIns = $pdo->prepare("
                    INSERT INTO usuarios (
                        instituicao_id, nome, email_institucional, senha_hash, perfil,
                        ativo, email_verificado, codigo_verificacao_hash, codigo_tipo, codigo_expira_em
                    ) VALUES (
                        :inst_id, :nome, :email, :senha_hash, :perfil,
                        0, 0, :cod_hash, :cod_tipo, :expira_em
                    )
                ");
                $stmtIns->execute([
                    ':inst_id' => $instituicaoId,
                    ':nome' => $nome,
                    ':email' => $email,
                    ':senha_hash' => $senhaHash,
                    ':perfil' => $perfil,
                    ':cod_hash' => $codigoHash,
                    ':cod_tipo' => $perfil,
                    ':expira_em' => $expiraEm,
                ]);
                enviarEmailVerificacao($email, $nome, $perfil, $codigo, (string) $inst['nome'], (string) $inst['sigla']);
                header('Location: /verificar.php?email=' . urlencode($email) . '&enviado=1');
                exit;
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
    <title>Empodera CRIA — Criar Conta</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Fraunces:ital,opsz,wght@0,9..144,600;0,9..144,700;1,9..144,600;1,9..144,700&family=JetBrains+Mono:wght@500;600&family=Plus+Jakarta+Sans:ital,wght@0,400;0,500;0,600;0,700;1,400;1,500&display=swap" rel="stylesheet">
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

        /* Luz suave que acompanha o ponteiro do mouse */
        .brilho-mouse {
            position: fixed;
            inset: 0;
            pointer-events: none;
            z-index: 0;
            opacity: calc(var(--mouse-ativo) * 0.92);
            transition: opacity 0.25s ease;
            background:
                radial-gradient(
                    380px circle at var(--mouse-x) var(--mouse-y),
                    rgba(249, 168, 212, 0.24),
                    rgba(225, 29, 116, 0.12) 44%,
                    transparent 74%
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

        .palco-cadastro {
            position: relative;
            z-index: 2;
            flex: 1;
            width: 100%;
            max-width: 920px;
            margin: 0 auto;
            padding: 34px 20px 48px;
            display: grid;
            grid-template-columns: 1fr 430px;
            gap: 32px;
            align-items: center;
        }

        .painel-apresentacao {
            color: var(--texto-claro);
            display: flex;
            flex-direction: column;
            align-items: flex-start;
            animation: entradaSuave 0.36s cubic-bezier(0.22, 1, 0.36, 1) both;
        }

        /* "Criar conta" em itálico e 0.5cm acima da mensagem explicativa */
        .painel-apresentacao h1 {
            margin: 0 0 0.5cm;
            font-family: 'Fraunces', Georgia, serif;
            font-weight: 700;
            font-style: italic;
            font-size: clamp(2.15rem, 4.4vw, 2.75rem);
            line-height: 1.06;
            letter-spacing: -0.02em;
            color: #ffffff;
            text-shadow: 0 0 26px rgba(244, 114, 182, 0.36);
        }

        .painel-apresentacao h1 span {
            color: #f9a8d4;
        }

        .painel-apresentacao .sub {
            margin: 0 0 20px;
            font-size: 0.96rem;
            line-height: 1.58;
            color: var(--rosa-claro);
            max-width: 420px;
        }

        .painel-apresentacao .sub strong {
            color: #ffffff;
            font-weight: 600;
        }

        .etapas-fluxo {
            width: 100%;
            max-width: 420px;
            display: grid;
            gap: 10px;
        }

        .etapa-chip {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 10px 14px;
            border-radius: 12px;
            background: rgba(255, 255, 255, 0.06);
            border: 1px solid rgba(249, 168, 212, 0.24);
            backdrop-filter: blur(6px);
            font-size: 0.86rem;
            color: var(--rosa-claro);
            transition: transform 0.18s ease, border-color 0.18s ease, background-color 0.18s ease;
        }

        .etapa-chip:hover {
            transform: translateX(4px);
            border-color: rgba(249, 168, 212, 0.52);
            background: rgba(255, 255, 255, 0.1);
        }

        .etapa-num {
            font-family: 'JetBrains Mono', monospace;
            font-size: 0.76rem;
            font-weight: 600;
            padding: 4px 8px;
            border-radius: 7px;
            background: rgba(225, 29, 116, 0.28);
            border: 1px solid rgba(249, 168, 212, 0.45);
            color: #ffffff;
            flex-shrink: 0;
        }

        .card-cadastro {
            width: 100%;
            background: var(--card-bg);
            border: 1.5px solid var(--rosa-borda);
            border-radius: 18px;
            padding: 28px 26px;
            box-shadow: 0 24px 54px rgba(10, 1, 20, 0.58), 0 0 30px rgba(225, 29, 116, 0.16);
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

        select,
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

        select:hover,
        input:hover {
            border-color: var(--rosa);
        }

        select:focus,
        input:focus {
            outline: none;
            background: #ffffff;
            border-color: var(--rosa);
            box-shadow: 0 0 0 3px rgba(225, 29, 116, 0.18), 0 0 14px rgba(244, 114, 182, 0.22);
        }

        .status-dominio {
            margin-top: 7px;
            min-height: 20px;
            font-size: 0.8rem;
            font-weight: 600;
            color: #831843;
            display: flex;
            align-items: center;
            gap: 6px;
            transition: color 0.18s ease;
        }

        .status-dominio.estudante { color: #9d174d; }
        .status-dominio.gestao { color: #6b21a8; }
        .status-dominio.alerta { color: #be125d; }

        .medidor-senha {
            margin-top: 8px;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .barra-senha {
            flex: 1;
            height: 5px;
            border-radius: 999px;
            background: #f3d5e8;
            overflow: hidden;
        }

        .barra-senha-preenchimento {
            height: 100%;
            width: 0%;
            background: var(--rosa);
            transition: width 0.22s ease, background-color 0.22s ease;
        }

        .texto-senha {
            font-size: 0.76rem;
            font-weight: 600;
            color: #701a75;
            white-space: nowrap;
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

        @media (max-width: 820px) {
            .palco-cadastro {
                grid-template-columns: 1fr;
                max-width: 460px;
                gap: 22px;
            }
            .painel-apresentacao {
                align-items: center;
                text-align: center;
            }
            .etapas-fluxo {
                text-align: left;
            }
        }

        @media (prefers-reduced-motion: reduce) {
            .painel-apresentacao,
            .card-cadastro,
            .erro {
                animation: none !important;
            }
            .brilho-mouse,
            .etapa-chip,
            .barra-senha-preenchimento,
            select,
            input,
            button[type="submit"] {
                transition: none !important;
            }
        }
    </style>
</head>
<body>
    <div class="brilho-mouse" aria-hidden="true"></div>
    <canvas id="campo-cosmico" aria-hidden="true"></canvas>

    <header class="topo-logos" aria-label="Logos institucionais">
        <img src="/assets/img/ete.png" alt="ETE Maria Eduarda Ramos de Barros">
        <img src="/assets/img/empodera.png" alt="Espaço Empodera CRIA">
        <img src="/assets/img/cria.png" alt="CRIA - Espaço de Inovação e Criação">
        <img src="/assets/img/facepe.png" alt="FACEPE">
    </header>

    <main class="palco-cadastro">
        <section class="painel-apresentacao">
            <h1>Criar <span>conta</span></h1>
            <p class="sub">Use <strong>@aluno.educacao.pe.gov.br</strong> ou <strong>@adm.educacao.pe.gov.br</strong>. A conta nasce bloqueada até confirmar o código enviado por e-mail.</p>

            <div class="etapas-fluxo" aria-label="Etapas de ativação">
                <div class="etapa-chip">
                    <span class="etapa-num">01</span>
                    <span>Cadastro com validação automática de domínio</span>
                </div>
                <div class="etapa-chip">
                    <span class="etapa-num">02</span>
                    <span>Código de 6 dígitos (estudante) ou convite GEST-... (gestão)</span>
                </div>
                <div class="etapa-chip">
                    <span class="etapa-num">03</span>
                    <span>Acesso liberado após confirmar o código em 15 minutos</span>
                </div>
            </div>
        </section>

        <section class="card-cadastro">
            <?php if ($erro !== ''): ?>
                <div class="erro"><?= e($erro) ?></div>
            <?php endif; ?>

            <form method="POST" id="form-cadastro">
                <label for="instituicao_id">Instituição</label>
                <select id="instituicao_id" name="instituicao_id" required>
                    <?php foreach ($instituicoes as $inst): ?>
                        <option value="<?= (int) $inst['id'] ?>" <?= (int) $inst['id'] === $instituicaoId ? 'selected' : '' ?>>
                            <?= e($inst['nome']) ?> (<?= e($inst['sigla']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>

                <label for="nome">Nome completo</label>
                <input id="nome" type="text" name="nome" value="<?= e($nome) ?>" required>

                <label for="email">E-mail educacional</label>
                <input id="email" type="email" name="email" value="<?= e($email) ?>" placeholder="nome@aluno.educacao.pe.gov.br ou @adm.educacao.pe.gov.br" required>
                <div class="status-dominio" id="status-dominio" aria-live="polite"></div>

                <label for="senha">Senha (mínimo 6 caracteres)</label>
                <input id="senha" type="password" name="senha" required>
                <div class="medidor-senha" aria-hidden="true">
                    <div class="barra-senha">
                        <div class="barra-senha-preenchimento" id="barra-senha"></div>
                    </div>
                    <span class="texto-senha" id="texto-senha">Mín. 6 caracteres</span>
                </div>

                <button type="submit" id="btn-submit">Cadastrar e enviar código</button>
            </form>

            <div class="links">
                <a href="/verificar.php<?= $email !== '' ? '?email=' . urlencode($email) : '' ?>">Já tenho código</a>
                <a href="/index.php">Voltar ao login</a>
            </div>
        </section>
    </main>

    <script>
        const inputEmail = document.getElementById('email');
        const statusDominio = document.getElementById('status-dominio');
        const inputSenha = document.getElementById('senha');
        const barraSenha = document.getElementById('barra-senha');
        const textoSenha = document.getElementById('texto-senha');
        const formCadastro = document.getElementById('form-cadastro');
        const btnSubmit = document.getElementById('btn-submit');

        function atualizarStatusDominio() {
            const val = inputEmail.value.trim().toLowerCase();
            statusDominio.className = 'status-dominio';
            if (!val) {
                statusDominio.textContent = '';
                return;
            }
            if (val.endsWith('@aluno.educacao.pe.gov.br')) {
                statusDominio.classList.add('estudante');
                statusDominio.textContent = '✦ Perfil Estudante detectado • Código numérico de 6 dígitos';
            } else if (val.endsWith('@adm.educacao.pe.gov.br')) {
                statusDominio.classList.add('gestao');
                statusDominio.textContent = '◈ Perfil Gestão detectado • Convite formal + código GEST-...';
            } else if (val.includes('@')) {
                statusDominio.classList.add('alerta');
                statusDominio.textContent = 'Use @aluno.educacao.pe.gov.br ou @adm.educacao.pe.gov.br';
            } else {
                statusDominio.textContent = 'Digite seu e-mail educacional completo';
            }
        }

        function atualizarMedidorSenha() {
            const len = inputSenha.value.length;
            if (len === 0) {
                barraSenha.style.width = '0%';
                barraSenha.style.backgroundColor = '#e11d74';
                textoSenha.textContent = 'Mín. 6 caracteres';
            } else if (len < 6) {
                barraSenha.style.width = '35%';
                barraSenha.style.backgroundColor = '#e11d74';
                textoSenha.textContent = `Faltam ${6 - len}`;
            } else if (len < 10) {
                barraSenha.style.width = '70%';
                barraSenha.style.backgroundColor = '#c026d3';
                textoSenha.textContent = 'Boa';
            } else {
                barraSenha.style.width = '100%';
                barraSenha.style.backgroundColor = '#9333ea';
                textoSenha.textContent = 'Forte';
            }
        }

        inputEmail.addEventListener('input', atualizarStatusDominio);
        inputSenha.addEventListener('input', atualizarMedidorSenha);
        atualizarStatusDominio();
        atualizarMedidorSenha();

        formCadastro.addEventListener('submit', () => {
            btnSubmit.textContent = 'Enviando código...';
            btnSubmit.style.opacity = '0.88';
        });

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
            const qtdPoeira = Math.min(240, Math.max(100, Math.floor((largura * altura) / 6200)));
            poeiraCosmica = Array.from({ length: qtdPoeira }, (_, idx) => ({
                x: Math.random() * largura,
                y: Math.random() * altura,
                vx: (Math.random() - 0.5) * 0.25,
                vy: (Math.random() - 0.5) * 0.25,
                raio: 0.6 + Math.random() * 1.45,
                baseAlpha: 0.16 + Math.random() * 0.52,
                cor: coresPoeira[idx % coresPoeira.length],
                fase: Math.random() * Math.PI * 2,
                velFase: 0.015 + Math.random() * 0.025
            }));

            const qtdBrilhos = Math.min(30, Math.max(12, Math.floor((largura * altura) / 46000)));
            brilhosSuaves = Array.from({ length: qtdBrilhos }, () => ({
                x: Math.random() * largura,
                y: Math.random() * altura,
                vx: (Math.random() - 0.5) * 0.22,
                vy: (Math.random() - 0.5) * 0.22,
                raio: 2.2 + Math.random() * 2.6,
                rotacao: Math.random() * Math.PI,
                velRot: (Math.random() - 0.5) * 0.012,
                fase: Math.random() * Math.PI * 2
            }));

            const qtdSimbolos = Math.min(26, Math.max(12, Math.floor((largura * altura) / 50000)));
            simbolosFemininos = Array.from({ length: qtdSimbolos }, () => ({
                x: Math.random() * largura,
                y: Math.random() * altura,
                vx: (Math.random() - 0.5) * 0.28,
                vy: (Math.random() - 0.5) * 0.28,
                raio: 4.5 + Math.random() * 2.6,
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
                    item.x += (dx / d) * (0.78 * forca + 0.18);
                    item.y += (dy / d) * (0.78 * forca + 0.18);
                    impulso = forca * 0.34;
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
