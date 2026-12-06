<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/auth.php';

if (usuarioAtual()) {
    header('Location: /dashboard.php');
    exit;
}

$pdo = getDB();
$instituicoes = $pdo->query("SELECT id, nome, sigla FROM instituicoes WHERE ativa = 1 ORDER BY nome ASC")->fetchAll();
$erro = '';
$emailPendente = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $instituicaoId = (int) ($_POST['instituicao_id'] ?? 0);
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $senha = (string) ($_POST['senha'] ?? '');

    if ($instituicaoId <= 0 || $email === '' || $senha === '') {
        $erro = 'Preencha a instituição, o e-mail educacional e a senha.';
    } else {
        $stmt = $pdo->prepare("
            SELECT u.id, u.instituicao_id, u.nome, u.email_institucional, u.senha_hash, u.perfil, u.ativo, u.email_verificado, i.nome AS instituicao_nome, i.sigla
            FROM usuarios u
            INNER JOIN instituicoes i ON i.id = u.instituicao_id
            WHERE LOWER(u.email_institucional) = :email AND u.instituicao_id = :inst_id
            LIMIT 1
        ");
        $stmt->execute([
            ':email' => $email,
            ':inst_id' => $instituicaoId,
        ]);
        $usuario = $stmt->fetch();

        if ($usuario && password_verify($senha, $usuario['senha_hash'])) {
            if ((int) $usuario['email_verificado'] !== 1 || (int) $usuario['ativo'] !== 1) {
                $emailPendente = $email;
                $erro = 'Sua conta ainda está bloqueada. Valide o código enviado para o seu e-mail antes de acessar.';
            } else {
                session_regenerate_id(true);
                $_SESSION['usuario'] = [
                    'id' => (int) $usuario['id'],
                    'instituicao_id' => (int) $usuario['instituicao_id'],
                    'nome' => $usuario['nome'],
                    'email' => $usuario['email_institucional'],
                    'perfil' => $usuario['perfil'],
                    'instituicao_nome' => $usuario['instituicao_nome'],
                    'sigla' => $usuario['sigla'],
                ];
                header('Location: /dashboard.php');
                exit;
            }
        } else {
            $erro = 'Credenciais inválidas para a instituição selecionada.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Empodera CRIA — Acesso</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Fraunces:ital,opsz,wght@0,9..144,600;0,9..144,700;1,9..144,500&family=JetBrains+Mono:wght@500&family=Plus+Jakarta+Sans:ital,wght@0,400;0,500;0,600;0,700;1,400;1,500&display=swap" rel="stylesheet">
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

        #campo-tech-coquette {
            position: fixed;
            inset: 0;
            width: 100%;
            height: 100%;
            pointer-events: none;
            z-index: 0;
        }

        .camada-orbitas {
            position: fixed;
            inset: 0;
            pointer-events: none;
            z-index: 1;
            overflow: hidden;
        }

        .satelite-pioneira {
            position: absolute;
            width: 106px;
            height: 106px;
            padding: 0;
            border-radius: 50%;
            border: 2.5px solid rgba(249, 168, 212, 0.92);
            background: #24083b;
            box-shadow: 0 12px 28px rgba(10, 1, 20, 0.62), 0 0 16px rgba(244, 114, 182, 0.24);
            overflow: hidden;
            cursor: pointer;
            pointer-events: auto;
            transition: border-color 0.18s ease, box-shadow 0.18s ease;
            will-change: transform;
        }

        .satelite-pioneira:hover,
        .satelite-pioneira:focus-visible {
            border-color: #ffffff;
            box-shadow: 0 16px 36px rgba(225, 29, 116, 0.68), 0 0 24px rgba(251, 207, 232, 0.55), 0 0 0 4px rgba(249, 168, 212, 0.42);
            outline: none;
            z-index: 6;
        }

        .satelite-pioneira img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            object-position: center top;
            display: block;
            pointer-events: none;
        }

        /* Faixa branca pura para preservar o fundo das logos, alinhada à esquerda */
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

        .centro-acesso {
            position: relative;
            z-index: 2;
            flex: 1;
            width: 100%;
            max-width: 480px;
            margin: 0 auto;
            padding: 32px 18px 44px;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            pointer-events: none;
        }

        .cabecalho-login {
            width: 100%;
            text-align: center;
            color: var(--texto-claro);
            margin-bottom: 18px;
            pointer-events: auto;
            animation: entradaSuave 0.36s cubic-bezier(0.22, 1, 0.36, 1) both;
        }

        .cabecalho-login h1 {
            margin: 0 0 6px;
            font-family: 'Fraunces', Georgia, serif;
            font-weight: 700;
            font-size: clamp(2.1rem, 4.8vw, 2.7rem);
            line-height: 1.08;
            letter-spacing: -0.02em;
            color: #ffffff;
            text-shadow: 0 0 24px rgba(244, 114, 182, 0.32);
        }

        .cabecalho-login h1 span {
            color: #f9a8d4;
            font-style: italic;
        }

        .cabecalho-login p {
            margin: 0;
            font-size: 0.96rem;
            font-style: italic;
            color: var(--rosa-claro);
        }

        .card-login {
            width: 100%;
            max-width: 430px;
            background: var(--card-bg);
            border-radius: 16px;
            padding: 28px 26px;
            border: 1.5px solid var(--rosa-borda);
            box-shadow: 0 22px 48px rgba(10, 1, 20, 0.55), 0 0 28px rgba(225, 29, 116, 0.14);
            pointer-events: auto;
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
            font-family: 'Plus Jakarta Sans', sans-serif;
            font-size: 0.96rem;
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

        button[type="submit"] {
            width: 100%;
            margin-top: 22px;
            padding: 12px 16px;
            border: 0;
            border-radius: 10px;
            background: var(--rosa);
            color: #ffffff;
            font-family: 'Plus Jakarta Sans', sans-serif;
            font-size: 0.98rem;
            font-weight: 700;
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

        .bloco-criar-conta {
            margin-top: 16px;
            padding-top: 14px;
            border-top: 1px solid #f2d5e8;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            flex-wrap: wrap;
            font-size: 0.88rem;
        }

        .btn-criar-conta {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 8px 14px;
            border-radius: 9px;
            background: #fce7f3;
            color: #9d174d;
            border: 1px solid #f472b6;
            font-weight: 700;
            text-decoration: none;
            transition: background-color 0.16s ease, color 0.16s ease;
        }

        .btn-criar-conta:hover {
            background: #fbcfe8;
            color: #831843;
        }

        .link-validar-codigo {
            color: #be125d;
            font-weight: 600;
            text-decoration: none;
            font-size: 0.86rem;
        }

        .link-validar-codigo:hover {
            text-decoration: underline;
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

        .erro a {
            color: #9d174d;
            font-weight: 700;
        }

        /* Tela completa ao abrir a foto da pioneira */
        .modal-pioneira {
            position: fixed;
            inset: 0;
            z-index: 30;
            display: none;
            overflow-y: auto;
            background: linear-gradient(155deg, #160324 0%, #2b0745 55%, #420b45 100%);
            color: var(--texto-claro);
            opacity: 0;
            transform: scale(0.98);
            transition: opacity 0.22s ease, transform 0.26s cubic-bezier(0.22, 1, 0.36, 1);
        }

        .modal-pioneira.aberta {
            display: block;
            opacity: 1;
            transform: scale(1);
        }

        .modal-pioneira-conteudo {
            min-height: 100vh;
            max-width: 880px;
            margin: 0 auto;
            padding: 32px 20px 48px;
            display: flex;
            flex-direction: column;
            justify-content: center;
            gap: 24px;
        }

        .modal-topo {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            border-bottom: 1px solid rgba(249, 168, 212, 0.25);
            padding-bottom: 14px;
            animation: entradaSuave 0.28s ease both;
        }

        .modal-meta {
            font-family: 'JetBrains Mono', monospace;
            font-size: 0.8rem;
            color: #f9a8d4;
        }

        .btn-voltar {
            background: var(--rosa);
            color: #ffffff;
            border: 0;
            border-radius: 8px;
            padding: 8px 16px;
            font-family: 'Plus Jakarta Sans', sans-serif;
            font-size: 0.88rem;
            font-weight: 700;
            cursor: pointer;
            transition: background-color 0.16s ease, box-shadow 0.16s ease;
        }

        .btn-voltar:hover {
            background: var(--rosa-hover);
            box-shadow: 0 0 16px rgba(249, 168, 212, 0.35);
        }

        .modal-grid {
            display: grid;
            grid-template-columns: 220px 1fr;
            gap: 28px;
            align-items: start;
        }

        .modal-retrato-box {
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 10px;
            animation: entradaSuave 0.32s ease both;
        }

        .modal-retrato {
            width: 196px;
            height: 196px;
            border-radius: 50%;
            object-fit: cover;
            object-position: center top;
            border: 3px solid #f9a8d4;
            box-shadow: 0 0 26px rgba(244, 114, 182, 0.28);
        }

        .modal-ano {
            font-family: 'JetBrains Mono', monospace;
            font-size: 0.78rem;
            color: var(--rosa-claro);
        }

        .modal-info {
            display: grid;
            gap: 14px;
        }

        .modal-info h2 {
            margin: 0;
            font-family: 'Fraunces', Georgia, serif;
            font-size: clamp(1.9rem, 4vw, 2.6rem);
            line-height: 1.1;
            color: #ffffff;
            animation: entradaSuave 0.32s ease both;
        }

        .topico-box {
            background: rgba(255, 255, 255, 0.05);
            border: 1px solid rgba(249, 168, 212, 0.22);
            border-radius: 12px;
            padding: 14px 16px;
            transition: border-color 0.18s ease, background-color 0.18s ease;
            animation: entradaSuave 0.36s ease both;
        }

        .topico-box:hover {
            background: rgba(255, 255, 255, 0.08);
            border-color: rgba(249, 168, 212, 0.42);
        }

        .topico-box h3 {
            margin: 0 0 6px;
            font-family: 'JetBrains Mono', monospace;
            font-size: 0.76rem;
            color: #f9a8d4;
            text-transform: uppercase;
            letter-spacing: 0.05em;
        }

        .topico-box p {
            margin: 0;
            font-size: 0.96rem;
            line-height: 1.55;
            color: var(--rosa-claro);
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
            .cabecalho-login,
            .card-login,
            .erro,
            .modal-topo,
            .modal-retrato-box,
            .modal-info h2,
            .topico-box {
                animation: none !important;
            }
            .modal-pioneira,
            .brilho-mouse,
            .satelite-pioneira,
            select,
            input,
            button[type="submit"],
            .btn-criar-conta,
            .btn-voltar,
            .topico-box {
                transition: none !important;
            }
        }

        @media (max-width: 740px) {
            .modal-grid {
                grid-template-columns: 1fr;
                justify-items: center;
            }
            .modal-retrato {
                width: 156px;
                height: 156px;
            }
        }

        @media (max-width: 640px) {
            .satelite-pioneira {
                width: 82px;
                height: 82px;
            }
        }
    </style>
</head>
<body>
    <div class="via-lactea" aria-hidden="true"></div>
    <div class="brilho-mouse" aria-hidden="true"></div>
    <canvas id="campo-tech-coquette" aria-hidden="true"></canvas>

    <div class="camada-orbitas" id="camada-orbitas" aria-label="Pioneiras em órbita"></div>

    <section class="modal-pioneira" id="modal-pioneira" role="dialog" aria-modal="true" aria-labelledby="pioneira-titulo">
        <div class="modal-pioneira-conteudo">
            <div class="modal-topo">
                <span class="modal-meta" id="pioneira-area"></span>
                <button type="button" class="btn-voltar" id="pioneira-fechar">Fechar</button>
            </div>

            <div class="modal-grid">
                <div class="modal-retrato-box">
                    <img class="modal-retrato" id="pioneira-foto" src="" alt="">
                    <span class="modal-ano" id="pioneira-periodo"></span>
                </div>

                <div class="modal-info">
                    <h2 id="pioneira-titulo"></h2>

                    <div class="topico-box">
                        <h3>Criações e contribuições</h3>
                        <p id="pioneira-criacoes"></p>
                    </div>

                    <div class="topico-box">
                        <h3>Importância histórica</h3>
                        <p id="pioneira-importancia"></p>
                    </div>

                    <div class="topico-box">
                        <h3>Impacto atual</h3>
                        <p id="pioneira-atual"></p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <header class="topo-logos" aria-label="Logos institucionais">
        <img src="/assets/img/ete.png" alt="ETE Maria Eduarda Ramos de Barros">
        <img src="/assets/img/empodera.png" alt="Espaço Empodera CRIA">
        <img src="/assets/img/cria.png" alt="CRIA - Espaço de Inovação e Criação">
        <img src="/assets/img/facepe.png" alt="FACEPE">
    </header>

    <main class="centro-acesso">
        <section class="cabecalho-login">
            <h1>Empodera <span>CRIA</span></h1>
            <p>Acesse com seu email educacional.</p>
        </section>

        <section class="card-login">
            <?php if ($erro !== ''): ?>
                <div class="erro">
                    <?= e($erro) ?>
                    <?php if ($emailPendente !== ''): ?>
                        <a href="/verificar.php?email=<?= urlencode($emailPendente) ?>">Validar código agora</a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <form method="POST">
                <label for="instituicao_id">Instituição</label>
                <select id="instituicao_id" name="instituicao_id" required>
                    <?php foreach ($instituicoes as $inst): ?>
                        <option value="<?= (int) $inst['id'] ?>"><?= e($inst['nome']) ?> (<?= e($inst['sigla']) ?>)</option>
                    <?php endforeach; ?>
                </select>

                <label for="email">E-mail educacional</label>
                <input id="email" type="email" name="email" placeholder="seu.email@aluno.educacao.pe.gov.br" required>

                <label for="senha">Senha</label>
                <input id="senha" type="password" name="senha" required>

                <button type="submit">Entrar</button>
            </form>

            <div class="bloco-criar-conta">
                <a href="/cadastro.php" class="btn-criar-conta">Criar conta</a>
                <a href="/verificar.php" class="link-validar-codigo">Validar código</a>
            </div>
        </section>
    </main>

    <script>
        const PIONEIRAS = [
            {
                arquivo: 'ada lovelace.jpg',
                nome: 'Ada Lovelace',
                periodo: '1815 – 1852',
                area: 'ALGORITMOS & LÓGICA',
                criacoes: 'Escreveu o primeiro algoritmo destinado à Máquina Analítica de Charles Babbage para calcular números de Bernoulli.',
                importancia: 'Antecipou que máquinas programáveis poderiam operar sobre símbolos e lógica, indo além da aritmética simples.',
                atual: 'Fundamento de qualquer sequência lógica e programa executado por computadores hoje.'
            },
            {
                arquivo: 'grace hopper.jpg',
                nome: 'Grace Hopper',
                periodo: '1906 – 1992',
                area: 'COMPILADORES & LINGUAGENS',
                criacoes: 'Criou o primeiro compilador (A-0) e impulsionou linguagens de programação mais próximas do idioma humano, como o COBOL.',
                importancia: 'Aproximou a programação de mais pessoas ao reduzir a dependência direta de instruções de máquina de baixo nível.',
                atual: 'Presente em todo compilador, interpretador e linguagem de alto nível atual.'
            },
            {
                arquivo: 'hedy lamarr.jpg',
                nome: 'Hedy Lamarr',
                periodo: '1914 – 2000',
                area: 'COMUNICAÇÃO & ESPECTRO',
                criacoes: 'Co-desenvolveu um sistema de salto de frequência para transmissões de rádio resistentes a bloqueios e escutas.',
                importancia: 'Estabeleceu princípios de espalhamento espectral relevantes para a segurança e estabilidade de sinais.',
                atual: 'Base conceitual que conversa com tecnologias modernas de comunicação sem fio.'
            },
            {
                arquivo: 'radia perlman.jpg',
                nome: 'Radia Perlman',
                periodo: 'n. 1951',
                area: 'REDES DE COMPUTADORES',
                criacoes: 'Desenvolveu o protocolo Spanning Tree (STP) e contribuiu para algoritmos de roteamento e segurança de redes.',
                importancia: 'Evitou loops destrutivos em redes interligadas e garantiu caminhos estáveis para o tráfego de dados.',
                atual: 'Essencial para o funcionamento confiável de redes locais, institucionais e da internet.'
            },
            {
                arquivo: 'jaqueline goes.jpg',
                nome: 'Jaqueline Góes de Jesus',
                periodo: 'n. 1989',
                area: 'GENÔMICA & CIÊNCIA',
                criacoes: 'Participou do sequenciamento rápido do genoma do SARS-CoV-2 no Brasil e de pesquisas de vigilância genômica.',
                importancia: 'Demonstrou o valor da ciência rápida e baseada em dados genéticos para respostas em saúde pública.',
                atual: 'Referência científica brasileira em genômica e liderança feminina na pesquisa.'
            },
            {
                arquivo: 'margaret hamilton.jpg',
                nome: 'Margaret Hamilton',
                periodo: 'n. 1936',
                area: 'ENGENHARIA DE SOFTWARE',
                criacoes: 'Liderou o software de voo do programa Apollo no MIT, estruturando prioridades de tarefas e recuperação de falhas.',
                importancia: 'Ajudou a firmar a engenharia de software como disciplina rigorosa em sistemas críticos.',
                atual: 'Diretamente ligada a boas práticas de resiliência, testes e tratamento de falhas em sistemas.'
            },
            {
                arquivo: 'daniella castro.jpg',
                nome: 'Daniella Castro',
                periodo: 'SÉCULO XXI',
                area: 'COMUNIDADE & INCLUSÃO',
                criacoes: 'Atua em iniciativas e espaços voltados à participação, formação e autonomia de mulheres na tecnologia.',
                importancia: 'Fortalece redes de apoio e presença feminina em ambientes de inovação.',
                atual: 'Conecta-se à construção de espaços formativos mais abertos e representativos.'
            },
            {
                arquivo: 'sonia guimaraes.jpg',
                nome: 'Sônia Guimarães',
                periodo: 'n. 1957',
                area: 'FÍSICA & CIÊNCIA DE MATERIAIS',
                criacoes: 'Pesquisadora em física e ciência dos materiais; primeira mulher negra brasileira a obter doutorado em física.',
                importancia: 'Abriu espaço e representatividade em áreas científicas historicamente pouco diversas.',
                atual: 'Inspiração para estudantes que constroem trajetória em ciências exatas e tecnologia.'
            },
            {
                arquivo: 'frances allen.jpg',
                nome: 'Frances Allen',
                periodo: '1932 – 2020',
                area: 'OTIMIZAÇÃO & ALTO DESEMPENHO',
                criacoes: 'Pioneira em otimização automática de compiladores e computação paralela; primeira mulher premiada com o Turing.',
                importancia: 'Aumentou a eficiência de programas ao traduzir código para arquiteturas de alto desempenho.',
                atual: 'Presente na performance de compiladores, servidores e computação moderna.'
            },
            {
                arquivo: 'carol shaw.jpg',
                nome: 'Carol Shaw',
                periodo: 'n. 1955',
                area: 'JOGOS & INTERATIVIDADE',
                criacoes: 'Uma das primeiras mulheres a atuar profissionalmente como designer e programadora de jogos, criadora de River Raid.',
                importancia: 'Mostrou autoria feminina no desenvolvimento de software interativo e jogos eletrônicos.',
                atual: 'Referência para quem cria jogos, mecânicas e experiências digitais interativas.'
            },
            {
                arquivo: 'mary kenneth keller.jpg',
                nome: 'Mary Kenneth Keller',
                periodo: '1913 – 1985',
                area: 'COMPUTAÇÃO & EDUCAÇÃO',
                criacoes: 'Uma das primeiras pessoas doutoradas em Ciência da Computação nos EUA e fundadora de departamento acadêmico na área.',
                importancia: 'Defendeu a computação como campo formativo e criativo acessível a novos públicos.',
                atual: 'Reforça o valor educacional da computação na formação de jovens.'
            },
            {
                arquivo: 'dorothy vaughan.jpg',
                nome: 'Dorothy Vaughan',
                periodo: '1910 – 2008',
                area: 'CÁLCULO & TRANSIÇÃO DIGITAL',
                criacoes: 'Liderou equipes de cálculo na NASA e dominou programação em FORTRAN durante a transição para computadores eletrônicos.',
                importancia: 'Garantiu adaptação técnica coletiva e liderança em um momento decisivo da computação.',
                atual: 'Exemplo de aprendizado contínuo e liderança diante de mudanças tecnológicas.'
            },
            {
                arquivo: 'katherine johnson.jpg',
                nome: 'Katherine Johnson',
                periodo: '1918 – 2020',
                area: 'MATEMÁTICA & ORBITAL',
                criacoes: 'Calculou e verificou trajetórias espaciais para missões tripuladas da NASA, incluindo Mercury e Apollo.',
                importancia: 'Sua precisão matemática foi decisiva para o sucesso e a segurança de voos espaciais.',
                atual: 'Símbolo de rigor técnico, verificação e excelência em cálculos.'
            },
            {
                arquivo: 'camilla achutti.jpg',
                nome: 'Camilla Achutti',
                periodo: 'SÉCULO XXI',
                area: 'COMPUTAÇÃO & COMUNIDADES',
                criacoes: 'Cientista da computação brasileira e criadora de iniciativas voltadas a mulheres na tecnologia.',
                importancia: 'Ampliou espaços de troca, visibilidade e mentoria feminina na área de computação.',
                atual: 'Fortalece a presença de mulheres construindo e liderando tecnologia.'
            }
        ];

        const camadaOrbitas = document.getElementById('camada-orbitas');
        const modal = document.getElementById('modal-pioneira');
        const pFoto = document.getElementById('pioneira-foto');
        const pArea = document.getElementById('pioneira-area');
        const pPeriodo = document.getElementById('pioneira-periodo');
        const pTitulo = document.getElementById('pioneira-titulo');
        const pCriacoes = document.getElementById('pioneira-criacoes');
        const pImportancia = document.getElementById('pioneira-importancia');
        const pAtual = document.getElementById('pioneira-atual');
        const pFechar = document.getElementById('pioneira-fechar');
        const movimentoReduzido = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

        let pausado = false;

        function abrirModal(p) {
            pausado = true;
            pFoto.src = '/assets/img/pioneiras/' + encodeURIComponent(p.arquivo);
            pFoto.alt = p.nome;
            pArea.textContent = p.area;
            pPeriodo.textContent = p.periodo;
            pTitulo.textContent = p.nome;
            pCriacoes.textContent = p.criacoes;
            pImportancia.textContent = p.importancia;
            pAtual.textContent = p.atual;

            const animaveis = modal.querySelectorAll('.modal-topo, .modal-retrato-box, .modal-info h2, .topico-box');
            for (const el of animaveis) {
                el.style.animation = 'none';
                void el.offsetWidth;
                el.style.animation = '';
            }

            modal.classList.remove('aberta');
            void modal.offsetWidth;
            modal.classList.add('aberta');
            modal.scrollTop = 0;
        }

        function fecharModal() {
            modal.classList.remove('aberta');
            pausado = false;
        }

        pFechar.addEventListener('click', fecharModal);
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && modal.classList.contains('aberta')) {
                fecharModal();
            }
        });

        // 14 pioneiras em órbitas elípticas contínuas ao redor da tela
        const satelites = PIONEIRAS.map((p, i) => {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'satelite-pioneira';
            btn.setAttribute('aria-label', 'Ver detalhes de ' + p.nome);

            const img = document.createElement('img');
            img.src = '/assets/img/pioneiras/' + encodeURIComponent(p.arquivo);
            img.alt = p.nome;
            btn.appendChild(img);

            btn.addEventListener('click', (ev) => {
                ev.stopPropagation();
                abrirModal(p);
            });

            camadaOrbitas.appendChild(btn);

            const anel = i % 3;
            return {
                el: btn,
                cxRatio: [0.22, 0.78, 0.5, 0.16, 0.84, 0.34, 0.66, 0.2, 0.8, 0.5, 0.28, 0.72, 0.42, 0.58][i],
                cyRatio: [0.33, 0.37, 0.25, 0.66, 0.68, 0.78, 0.76, 0.49, 0.53, 0.83, 0.23, 0.23, 0.62, 0.62][i],
                rxRatio: [0.14, 0.15, 0.22, 0.11, 0.11, 0.16, 0.16, 0.09, 0.09, 0.24, 0.12, 0.12, 0.15, 0.15][i],
                ryRatio: [0.11, 0.12, 0.09, 0.14, 0.14, 0.1, 0.1, 0.15, 0.15, 0.08, 0.1, 0.1, 0.12, 0.12][i],
                angulo: (i / PIONEIRAS.length) * Math.PI * 2,
                velocidade: (anel === 1 ? -1 : 1) * (0.0042 + (i % 4) * 0.0009)
            };
        });

        const canvas = document.getElementById('campo-tech-coquette');
        const ctx = canvas.getContext('2d');
        const ponteiro = { x: window.innerWidth * 0.5, y: window.innerHeight * 0.5, ativo: false };

        // Glifos tecnológicos e femininos coquette (sem laços)
        const GLIFOS = ['♀', '1', '0', '◈', '✦', '⊕', '⌘', '♀', '✧', '01'];
        const ESPACO_LINHA = 19;

        let largura = 0;
        let altura = 0;
        let particulasTech = [];
        let poeiraViaLactea = [];
        let colunasFluxo = [];

        function configurarCanvas() {
            const dpr = Math.min(window.devicePixelRatio || 1, 2);
            largura = window.innerWidth;
            altura = window.innerHeight;
            canvas.width = Math.floor(largura * dpr);
            canvas.height = Math.floor(altura * dpr);
            ctx.setTransform(dpr, 0, 0, dpr, 0, 0);

            const qtdPoeira = Math.min(340, Math.max(150, Math.floor((largura * altura) / 4500)));
            const ang = (-26 * Math.PI) / 180;
            const cosA = Math.cos(ang);
            const sinA = Math.sin(ang);
            const cx = largura * 0.5;
            const cy = altura * 0.52;
            const semiEixoX = Math.max(largura, altura) * 0.72;
            const semiEixoY = Math.min(largura, altura) * 0.21;
            const coresEstrelas = ['#ffffff', '#fff5fc', '#fbcfe8', '#f9a8d4', '#e9d5ff'];

            poeiraViaLactea = Array.from({ length: qtdPoeira }, (_, idx) => {
                const u = ((Math.random() + Math.random() - 1) * 0.75) * semiEixoX;
                const v = ((Math.random() + Math.random() + Math.random() - 1.5) * 0.62) * semiEixoY;
                const x = cx + u * cosA - v * sinA;
                const y = cy + u * sinA + v * cosA;
                const distPlano = Math.abs(v) / (semiEixoY * 1.15);
                const concentracao = 1 - Math.min(1, distPlano);
                const nucleo = Math.exp(-((u / (semiEixoX * 0.34)) ** 2 + (v / (semiEixoY * 0.45)) ** 2));
                const ehEstrelaMaior = concentracao > 0.78 && Math.random() < 0.14;

                return {
                    x,
                    y,
                    raio: ehEstrelaMaior
                        ? 1.5 + Math.random() * 0.9
                        : 0.45 + Math.random() * (0.85 + concentracao * 0.75),
                    baseAlpha: Math.min(0.88, 0.12 + concentracao * 0.42 + nucleo * 0.26),
                    cor: coresEstrelas[idx % coresEstrelas.length],
                    brilhoCruz: ehEstrelaMaior,
                    fase: Math.random() * Math.PI * 2,
                    velFase: 0.012 + Math.random() * 0.028
                };
            });

            const qtdNos = Math.min(64, Math.max(30, Math.floor((largura * altura) / 22000)));
            const estilos = ['venus', 'ponto', 'anel', 'estrela'];
            particulasTech = Array.from({ length: qtdNos }, (_, i) => ({
                x: Math.random() * largura,
                y: Math.random() * altura,
                vx: (Math.random() - 0.5) * 0.85,
                vy: (Math.random() - 0.5) * 0.85,
                raio: 2.2 + Math.random() * 2.4,
                angulo: (Math.random() - 0.5) * 0.5,
                velAng: (Math.random() - 0.5) * 0.015,
                fase: Math.random() * Math.PI * 2,
                estilo: estilos[i % estilos.length]
            }));

            const numColunas = Math.max(10, Math.floor(largura / 26));
            colunasFluxo = Array.from({ length: numColunas }, (_, idx) => {
                const x = ((idx + 0.5) / numColunas) * largura + (Math.random() - 0.5) * 8;
                const tamanho = 7 + Math.floor(Math.random() * 11);
                return {
                    x,
                    y: Math.random() * altura,
                    vel: 1.8 + Math.random() * 2.8,
                    tamanho,
                    tick: 0,
                    intervalo: 3 + Math.floor(Math.random() * 6),
                    simbolos: Array.from({ length: tamanho }, () =>
                        GLIFOS[Math.floor(Math.random() * GLIFOS.length)]
                    )
                };
            });
        }

        function desenharPoeiraViaLactea() {
            ctx.save();
            for (const est of poeiraViaLactea) {
                if (!pausado && !movimentoReduzido) {
                    est.fase += est.velFase;
                }
                let impulsoMouse = 0;
                if (ponteiro.ativo) {
                    const d = Math.hypot(est.x - ponteiro.x, est.y - ponteiro.y);
                    if (d < 130) {
                        impulsoMouse = (1 - d / 130) * 0.35;
                    }
                }
                const piscar = 0.65 + 0.35 * Math.sin(est.fase);
                const alphaFinal = Math.max(0.06, Math.min(0.95, est.baseAlpha * piscar + impulsoMouse));
                ctx.globalAlpha = alphaFinal;
                ctx.fillStyle = est.cor;
                ctx.beginPath();
                ctx.arc(est.x, est.y, est.raio, 0, Math.PI * 2);
                ctx.fill();

                if (est.brilhoCruz && piscar > 0.78) {
                    ctx.strokeStyle = '#fff5fc';
                    ctx.lineWidth = 0.75;
                    ctx.beginPath();
                    ctx.moveTo(est.x - est.raio * 2.4, est.y);
                    ctx.lineTo(est.x + est.raio * 2.4, est.y);
                    ctx.moveTo(est.x, est.y - est.raio * 2.4);
                    ctx.lineTo(est.x, est.y + est.raio * 2.4);
                    ctx.stroke();
                }
            }
            ctx.restore();
        }

        function desenharBrilhinhoEstrela(x, y, raio, alpha, rotacao) {
            ctx.save();
            ctx.translate(x, y);
            ctx.rotate(rotacao);
            ctx.globalAlpha = Math.max(0.15, Math.min(1, alpha));
            ctx.strokeStyle = '#fbcfe8';
            ctx.lineWidth = 1.1;
            ctx.beginPath();
            ctx.moveTo(-raio * 1.9, 0);
            ctx.lineTo(raio * 1.9, 0);
            ctx.moveTo(0, -raio * 1.9);
            ctx.lineTo(0, raio * 1.9);
            ctx.stroke();

            ctx.fillStyle = '#ffffff';
            ctx.beginPath();
            ctx.arc(0, 0, Math.max(1.1, raio * 0.52), 0, Math.PI * 2);
            ctx.fill();
            ctx.restore();
        }

        function desenharFluxoTechCoquette() {
            ctx.save();
            ctx.font = '500 13px "JetBrains Mono", monospace';
            ctx.textAlign = 'center';
            ctx.textBaseline = 'middle';

            for (const col of colunasFluxo) {
                const distMouseX = ponteiro.ativo ? Math.abs(col.x - ponteiro.x) : 9999;
                const pertoMouse = ponteiro.ativo && distMouseX < 115;
                const reforcoMouse = pertoMouse ? 1 + (1 - distMouseX / 115) * 0.65 : 1;

                if (!pausado && !movimentoReduzido) {
                    col.y += col.vel + (pertoMouse ? 1.2 : 0);
                    col.tick += 1;

                    if (col.tick % col.intervalo === 0) {
                        const pos = Math.floor(Math.random() * col.simbolos.length);
                        col.simbolos[pos] = GLIFOS[Math.floor(Math.random() * GLIFOS.length)];
                    }

                    if (col.y - col.tamanho * ESPACO_LINHA > altura + 24) {
                        col.y = -24;
                        col.vel = 1.8 + Math.random() * 2.8;
                    }
                }

                for (let k = 0; k < col.tamanho; k++) {
                    const py = col.y - k * ESPACO_LINHA;
                    if (py < -ESPACO_LINHA || py > altura + ESPACO_LINHA) continue;

                    const intensidade = 1 - k / col.tamanho;
                    if (k === 0) {
                        ctx.fillStyle = pertoMouse
                            ? 'rgba(255, 255, 255, 0.96)'
                            : 'rgba(255, 245, 252, 0.82)';
                    } else {
                        const alpha = Math.min(0.75, intensidade * 0.38 * reforcoMouse).toFixed(3);
                        ctx.fillStyle = k % 2 === 0
                            ? `rgba(244, 114, 182, ${alpha})`
                            : `rgba(232, 121, 249, ${alpha})`;
                    }
                    ctx.fillText(col.simbolos[k % col.simbolos.length], col.x, py);
                }
            }

            ctx.restore();
        }

        function desenharSimboloVenus(x, y, r, ang) {
            ctx.save();
            ctx.translate(x, y);
            ctx.rotate(ang);
            ctx.strokeStyle = 'rgba(249, 168, 212, 0.84)';
            ctx.lineWidth = 1.3;
            ctx.lineCap = 'round';
            ctx.beginPath();
            ctx.arc(0, -r * 0.6, r * 0.9, 0, Math.PI * 2);
            ctx.moveTo(0, r * 0.3);
            ctx.lineTo(0, r * 2.0);
            ctx.moveTo(-r * 0.75, r * 1.3);
            ctx.lineTo(r * 0.75, r * 1.3);
            ctx.stroke();
            ctx.restore();
        }

        function atualizarOrbitas() {
            const w = window.innerWidth;
            const h = window.innerHeight;
            const tam = w <= 640 ? 82 : 106;

            for (const s of satelites) {
                if (!pausado && !movimentoReduzido) {
                    s.angulo += s.velocidade;
                }

                const cx = s.cxRatio * w;
                const cy = s.cyRatio * h;
                const rx = s.rxRatio * w;
                const ry = s.ryRatio * h;

                const px = cx + Math.cos(s.angulo) * rx - tam / 2;
                const py = cy + Math.sin(s.angulo) * ry - tam / 2;

                s.el.style.transform = `translate3d(${px.toFixed(1)}px, ${py.toFixed(1)}px, 0)`;
            }
        }

        function animar() {
            ctx.clearRect(0, 0, largura, altura);

            desenharPoeiraViaLactea();
            desenharFluxoTechCoquette();
            atualizarOrbitas();

            for (const p of particulasTech) {
                let extraBrilho = 0;

                if (!pausado && !movimentoReduzido) {
                    p.fase += 0.045;
                    p.x += p.vx;
                    p.y += p.vy;
                    p.angulo += p.velAng;

                    if (p.x < -20) p.x = largura + 15;
                    if (p.x > largura + 20) p.x = -15;
                    if (p.y < -20) p.y = altura + 15;
                    if (p.y > altura + 20) p.y = -15;

                    if (ponteiro.ativo) {
                        const dx = p.x - ponteiro.x;
                        const dy = p.y - ponteiro.y;
                        const d = Math.hypot(dx, dy);
                        if (d > 1 && d < 150) {
                            const forca = 1 - d / 150;
                            p.x += (dx / d) * (0.95 * forca + 0.25);
                            p.y += (dy / d) * (0.95 * forca + 0.25);
                            extraBrilho = forca * 0.35;
                        }
                    }
                }

                const cintilacao = Math.pow(0.5 + 0.5 * Math.sin(p.fase), 2);
                const brilho = 0.45 + cintilacao * 0.5 + extraBrilho;
                ctx.globalAlpha = Math.max(0.22, Math.min(1, brilho));

                if (p.estilo === 'venus') {
                    desenharSimboloVenus(p.x, p.y, p.raio, p.angulo);
                } else if (p.estilo === 'anel') {
                    ctx.strokeStyle = '#f472b6';
                    ctx.lineWidth = 1.2;
                    ctx.beginPath();
                    ctx.arc(p.x, p.y, p.raio * 1.4, 0, Math.PI * 2);
                    ctx.stroke();
                } else if (p.estilo === 'estrela') {
                    ctx.fillStyle = '#fbcfe8';
                    ctx.beginPath();
                    ctx.arc(p.x, p.y, p.raio * 0.85, 0, Math.PI * 2);
                    ctx.fill();
                    if (cintilacao > 0.65 || extraBrilho > 0.08) {
                        desenharBrilhinhoEstrela(
                            p.x,
                            p.y,
                            p.raio * (0.9 + cintilacao * 0.35),
                            (cintilacao + extraBrilho) * 0.85,
                            p.angulo * 2
                        );
                    }
                } else {
                    ctx.fillStyle = '#e879f9';
                    ctx.beginPath();
                    ctx.arc(p.x, p.y, p.raio, 0, Math.PI * 2);
                    ctx.fill();
                }
                ctx.globalAlpha = 1;
            }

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
