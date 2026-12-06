<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/auth.php';

$usuario = exigirLogin();
$pdo = getDB();

$perfil = (string) ($usuario['perfil'] ?? 'educando');
$nome = (string) ($usuario['nome'] ?? '');
$email = (string) ($usuario['email_institucional'] ?? '');
$instituicaoId = (int) ($usuario['instituicao_id'] ?? 0);
$usuarioId = (int) ($usuario['id'] ?? 0);
$instituicaoNome = (string) ($usuario['instituicao_nome'] ?? '');

$rotuloPerfil = $perfil === 'gestao' ? 'Gestão' : 'Educando';

$storageDir = __DIR__ . '/../../storage';
if (!is_dir($storageDir)) {
    @mkdir($storageDir, 0775, true);
}
$agendaFile = $storageDir . '/psicologia_agenda.json';

function lerAgendaPsico(string $file): array {
    if (!is_file($file)) {
        return [];
    }
    $data = json_decode((string) file_get_contents($file), true);
    return is_array($data) ? $data : [];
}

function salvarAgendaPsico(string $file, array $data): void {
    file_put_contents($file, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
}

function slotsIniciaisPadrao(): array {
    // Gera próximos 5 dias úteis a partir de amanhã ou data base limpa
    $base = new DateTimeImmutable('tomorrow');
    $dias = [];
    $cursor = $base;
    while (count($dias) < 4) {
        $dow = (int) $cursor->format('N');
        if ($dow >= 1 && $dow <= 5) {
            $dias[] = $cursor->format('Y-m-d');
        }
        $cursor = $cursor->modify('+1 day');
    }

    $horarios = ['08:30', '09:30', '10:30', '14:00', '15:00'];
    $slots = [];
    $idx = 1;
    foreach ($dias as $dIdx => $dataStr) {
        foreach ($horarios as $hIdx => $horaStr) {
            $slots[] = [
                'id' => 'SL-' . str_pad((string) $idx, 3, '0', STR_PAD_LEFT),
                'data' => $dataStr,
                'hora' => $horaStr,
                'local' => 'Sala de Acolhimento (A definir)',
                'orientacao' => 'Chegue com 5 minutos de antecedência; o atendimento é sigiloso.',
                'status' => 'disponivel', // disponivel | agendado
                'agendado_por_id' => null,
                'agendado_por_nome' => null,
                'nota_sigilosa' => '',
                'lembrete' => 'Dia anterior e mesmo dia',
                'lista_espera' => [],
            ];
            $idx++;
        }
    }
    return $slots;
}

$agendaAll = lerAgendaPsico($agendaFile);
$chaveInst = (string) $instituicaoId;
if (!isset($agendaAll[$chaveInst]) || !is_array($agendaAll[$chaveInst])) {
    $agendaAll[$chaveInst] = [
        'local_padrao' => 'A definir',
        'horario_padrao' => 'A definir',
        'orientacao_geral' => 'Espaço reservado de escuta e acolhimento. Você pode cancelar ou remarcar quando precisar.',
        'slots' => slotsIniciaisPadrao(),
    ];
    salvarAgendaPsico($agendaFile, $agendaAll);
}

$mensagem = '';
$tipoMensagem = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $acao = (string) ($_POST['acao'] ?? '');
    $slotsAtual = $agendaAll[$chaveInst]['slots'] ?? [];

    if ($acao === 'agendar_horario') {
        $slotId = trim((string) ($_POST['slot_id'] ?? ''));
        $notaSigilosa = trim((string) ($_POST['nota_sigilosa'] ?? ''));
        $lembrete = trim((string) ($_POST['lembrete'] ?? 'Dia anterior e mesmo dia'));
        $encontrado = false;

        foreach ($slotsAtual as &$sl) {
            if (($sl['id'] ?? '') === $slotId) {
                $encontrado = true;
                if (($sl['status'] ?? '') !== 'disponivel') {
                    $mensagem = 'Esse horário acabou de ser reservado. Você pode escolher outro ou entrar na fila de espera.';
                    $tipoMensagem = 'aviso';
                } else {
                    $sl['status'] = 'agendado';
                    $sl['agendado_por_id'] = $usuarioId;
                    $sl['agendado_por_nome'] = $nome;
                    $sl['nota_sigilosa'] = $notaSigilosa;
                    $sl['lembrete'] = $lembrete !== '' ? $lembrete : 'Dia anterior e mesmo dia';
                    $mensagem = 'Acolhimento reservado com tranquilidade (' . e((string) $sl['data']) . ' às ' . e((string) $sl['hora']) . ').';
                    $tipoMensagem = 'sucesso';
                }
                break;
            }
        }
        unset($sl);

        if (!$encontrado) {
            $mensagem = 'Horário não encontrado.';
            $tipoMensagem = 'aviso';
        } else {
            $agendaAll[$chaveInst]['slots'] = $slotsAtual;
            salvarAgendaPsico($agendaFile, $agendaAll);
        }
    } elseif ($acao === 'cancelar_agendamento') {
        $slotId = trim((string) ($_POST['slot_id'] ?? ''));
        foreach ($slotsAtual as &$sl) {
            if (($sl['id'] ?? '') === $slotId) {
                $donoId = (int) ($sl['agendado_por_id'] ?? 0);
                if ($perfil === 'gestao' || $donoId === $usuarioId) {
                    $sl['status'] = 'disponivel';
                    $sl['agendado_por_id'] = null;
                    $sl['agendado_por_nome'] = null;
                    $sl['nota_sigilosa'] = '';
                    $mensagem = 'Horário liberado novamente na agenda.';
                    $tipoMensagem = 'sucesso';
                }
                break;
            }
        }
        unset($sl);
        $agendaAll[$chaveInst]['slots'] = $slotsAtual;
        salvarAgendaPsico($agendaFile, $agendaAll);
    } elseif ($acao === 'entrar_espera') {
        $slotId = trim((string) ($_POST['slot_id'] ?? ''));
        $canal = trim((string) ($_POST['canal_aviso'] ?? 'Notificação no sistema e e-mail'));
        foreach ($slotsAtual as &$sl) {
            if (($sl['id'] ?? '') === $slotId) {
                $espera = is_array($sl['lista_espera'] ?? null) ? $sl['lista_espera'] : [];
                $jaNaFila = false;
                foreach ($espera as $itemEsp) {
                    if ((int) ($itemEsp['usuario_id'] ?? 0) === $usuarioId) {
                        $jaNaFila = true;
                        break;
                    }
                }
                if (!$jaNaFila) {
                    $espera[] = [
                        'usuario_id' => $usuarioId,
                        'nome' => $nome,
                        'canal' => $canal,
                    ];
                    $sl['lista_espera'] = $espera;
                }
                $mensagem = 'Você entrou na lista de espera silenciosa. Avisaremos se houver desistência.';
                $tipoMensagem = 'sucesso';
                break;
            }
        }
        unset($sl);
        $agendaAll[$chaveInst]['slots'] = $slotsAtual;
        salvarAgendaPsico($agendaFile, $agendaAll);
    } elseif ($acao === 'criar_horario_gestao' && $perfil === 'gestao') {
        $dataNova = trim((string) ($_POST['nova_data'] ?? ''));
        $horaNova = trim((string) ($_POST['nova_hora'] ?? ''));
        $localNovo = trim((string) ($_POST['novo_local'] ?? 'A definir'));
        $orientNova = trim((string) ($_POST['nova_orientacao'] ?? 'Atendimento reservado e sigiloso.'));

        if ($localNovo === '') {
            $localNovo = 'A definir';
        }
        if ($dataNova !== '' && $horaNova !== '') {
            $proxNum = count($slotsAtual) + 1;
            $slotsAtual[] = [
                'id' => 'SL-' . str_pad((string) $proxNum, 3, '0', STR_PAD_LEFT) . '-' . random_int(10, 99),
                'data' => $dataNova,
                'hora' => $horaNova,
                'local' => $localNovo,
                'orientacao' => $orientNova !== '' ? $orientNova : 'Atendimento reservado e sigiloso.',
                'status' => 'disponivel',
                'agendado_por_id' => null,
                'agendado_por_nome' => null,
                'nota_sigilosa' => '',
                'lembrete' => 'Dia anterior e mesmo dia',
                'lista_espera' => [],
            ];
            $agendaAll[$chaveInst]['slots'] = $slotsAtual;
            salvarAgendaPsico($agendaFile, $agendaAll);
            $mensagem = 'Novo horário adicionado à grade silenciosa.';
            $tipoMensagem = 'sucesso';
        }
    } elseif ($acao === 'config_geral_gestao' && $perfil === 'gestao') {
        $locPadrao = trim((string) ($_POST['local_padrao'] ?? 'A definir'));
        $horPadrao = trim((string) ($_POST['horario_padrao'] ?? 'A definir'));
        $oriGeral = trim((string) ($_POST['orientacao_geral'] ?? ''));

        $agendaAll[$chaveInst]['local_padrao'] = $locPadrao !== '' ? $locPadrao : 'A definir';
        $agendaAll[$chaveInst]['horario_padrao'] = $horPadrao !== '' ? $horPadrao : 'A definir';
        $agendaAll[$chaveInst]['orientacao_geral'] = $oriGeral;
        salvarAgendaPsico($agendaFile, $agendaAll);

        $mensagem = 'Informações gerais da unidade atualizadas.';
        $tipoMensagem = 'sucesso';
    }
}

$dadosInst = $agendaAll[$chaveInst];
$localPadrao = (string) ($dadosInst['local_padrao'] ?? 'A definir');
$horarioPadrao = (string) ($dadosInst['horario_padrao'] ?? 'A definir');
$orientacaoGeral = (string) ($dadosInst['orientacao_geral'] ?? '');
$slots = is_array($dadosInst['slots'] ?? null) ? $dadosInst['slots'] : [];

usort($slots, static function (array $a, array $b): int {
    return strcmp(($a['data'] ?? '') . ' ' . ($a['hora'] ?? ''), ($b['data'] ?? '') . ' ' . ($b['hora'] ?? ''));
});

$disponiveisCount = 0;
$meusAgendamentos = [];
$todosAgendados = [];
$porData = [];

foreach ($slots as $s) {
    $st = (string) ($s['status'] ?? 'disponivel');
    $dStr = (string) ($s['data'] ?? '');
    if ($st === 'disponivel') {
        $disponiveisCount++;
    } else {
        $todosAgendados[] = $s;
        if ((int) ($s['agendado_por_id'] ?? 0) === $usuarioId) {
            $meusAgendamentos[] = $s;
        }
    }
    if ($dStr !== '') {
        $porData[$dStr][] = $s;
    }
}

function formatarDataBr(string $isoDate): string {
    $dt = DateTimeImmutable::createFromFormat('Y-m-d', $isoDate);
    if ($dt === false) {
        return $isoDate;
    }
    $diasPt = [
        1 => 'Seg',
        2 => 'Ter',
        3 => 'Qua',
        4 => 'Qui',
        5 => 'Sex',
        6 => 'Sáb',
        7 => 'Dom',
    ];
    $w = (int) $dt->format('N');
    return ($diasPt[$w] ?? '') . ', ' . $dt->format('d/m');
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Acolhimento Psicológico — Empodera CRIA</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,600;0,700;1,600&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        /* Paleta azul pastel silenciosa: baixa saturação, alto respiro, sem ruído visual */
        :root {
            --sky-mist: #f4f8fc;
            --sky-surface: #ffffff;
            --sky-soft: #e8f1fa;
            --sky-wash: #eef4fb;
            --periwinkle-tint: #eceff9;
            --ink-deep: #233548;
            --ink-calm: #465d75;
            --ink-muted: #6e859c;
            --border-quiet: #d6e4f2;
            --border-accent: #b7cee6;
            --accent-blue: #4f7fa8;
            --accent-deep: #396286;
            --accent-sage: #5c838a;
            --shadow-quiet: 0 8px 24px rgba(57, 98, 134, 0.05), 0 2px 6px rgba(35, 53, 72, 0.03);
        }

        *, *::before, *::after { box-sizing: border-box; }

        @keyframes quietFade {
            from { opacity: 0; transform: translateY(6px); }
            to { opacity: 1; transform: translateY(0); }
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
            color: var(--ink-deep);
            background-color: var(--sky-mist);
            background-image:
                radial-gradient(circle at 12% 10%, rgba(183, 206, 230, 0.28), transparent 40%),
                radial-gradient(circle at 88% 18%, rgba(214, 228, 242, 0.35), transparent 42%);
            -webkit-font-smoothing: antialiased;
        }

        :focus-visible {
            outline: 2px solid var(--accent-blue);
            outline-offset: 2px;
        }

        /* Cabeçalho silencioso sem logos */
        .topbar {
            width: 100%;
            background: rgba(255, 255, 255, 0.92);
            backdrop-filter: blur(6px);
            border-bottom: 1px solid var(--border-quiet);
            position: sticky;
            top: 0;
            z-index: 20;
        }

        .topbar-inner {
            width: 100%;
            padding: 13px 24px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            flex-wrap: wrap;
        }

        .brand-quiet {
            display: flex;
            align-items: center;
            justify-content: flex-start;
            margin-right: auto;
            gap: 10px;
            flex-wrap: wrap;
            font-size: 0.94rem;
        }

        .brand-quiet strong {
            font-family: 'Cormorant Garamond', Georgia, serif;
            font-size: 1.38rem;
            font-weight: 700;
            color: var(--ink-deep);
        }

        .brand-quiet span {
            color: var(--ink-calm);
        }

        .role-chip {
            font-size: 0.75rem;
            font-weight: 600;
            color: var(--accent-deep);
            background: var(--sky-soft);
            border: 1px solid var(--border-accent);
            padding: 3px 11px;
            border-radius: 999px;
        }

        .nav-right {
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 0.85rem;
            color: var(--ink-calm);
        }

        .nav-email { color: var(--ink-muted); }

        @media (max-width: 900px) {
            .nav-email { display: none; }
        }

        .btn-ghost {
            text-decoration: none;
            font-weight: 600;
            color: var(--accent-deep);
            background: var(--sky-wash);
            border: 1px solid var(--border-accent);
            padding: 7px 14px;
            border-radius: 999px;
            transition: background-color 0.16s ease, border-color 0.16s ease;
        }

        .btn-ghost:hover {
            background: var(--sky-soft);
            border-color: var(--accent-blue);
        }

        .btn-exit {
            text-decoration: none;
            font-weight: 600;
            color: var(--ink-calm);
            background: var(--sky-surface);
            border: 1px solid var(--border-quiet);
            padding: 7px 14px;
            border-radius: 999px;
            transition: background-color 0.16s ease;
        }

        .btn-exit:hover {
            background: var(--sky-mist);
        }

        .container {
            max-width: 1140px;
            margin: 0 auto;
            padding: 28px 24px 60px;
            display: grid;
            gap: 22px;
        }

        .notice {
            padding: 13px 18px;
            border-radius: 14px;
            font-size: 0.89rem;
            font-weight: 500;
            animation: quietFade 0.25s ease both;
        }

        .notice-ok {
            background: var(--sky-soft);
            border: 1px solid var(--border-accent);
            color: var(--ink-deep);
        }

        .notice-warn {
            background: var(--periwinkle-tint);
            border: 1px solid #c5cee8;
            color: var(--ink-deep);
        }

        /* Hero silencioso */
        .calm-hero {
            background: var(--sky-surface);
            border: 1px solid var(--border-quiet);
            border-radius: 22px;
            padding: 26px 28px;
            box-shadow: var(--shadow-quiet);
            display: grid;
            grid-template-columns: minmax(0, 1.4fr) minmax(0, 1fr);
            gap: 22px;
            align-items: center;
            animation: quietFade 0.3s ease both;
        }

        @media (max-width: 860px) {
            .calm-hero { grid-template-columns: 1fr; }
        }

        .calm-tag {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            font-size: 0.76rem;
            font-weight: 600;
            color: var(--accent-deep);
            background: var(--sky-soft);
            border: 1px solid var(--border-quiet);
            padding: 4px 12px;
            border-radius: 999px;
            margin-bottom: 10px;
        }

        .calm-hero h1 {
            margin: 0 0 8px;
            font-family: 'Cormorant Garamond', Georgia, serif;
            font-size: clamp(1.9rem, 3.2vw, 2.4rem);
            font-weight: 700;
            color: var(--ink-deep);
            line-height: 1.12;
        }

        .calm-hero h1 em {
            font-style: italic;
            color: var(--accent-blue);
        }

        .calm-hero p {
            margin: 0;
            font-size: 0.92rem;
            color: var(--ink-calm);
            line-height: 1.58;
        }

        .info-panel {
            background: linear-gradient(160deg, var(--sky-wash) 0%, var(--periwinkle-tint) 100%);
            border: 1px solid var(--border-quiet);
            border-radius: 16px;
            padding: 18px;
            display: grid;
            gap: 10px;
        }

        .info-panel small {
            font-size: 0.72rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: var(--accent-deep);
        }

        .info-line {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            padding: 7px 11px;
            border-radius: 10px;
            background: rgba(255, 255, 255, 0.78);
            border: 1px solid var(--border-quiet);
            font-size: 0.84rem;
        }

        .info-line span { color: var(--ink-calm); }
        .info-line strong { color: var(--ink-deep); }

        .tag-tbd {
            font-size: 0.75rem;
            font-weight: 600;
            color: var(--accent-deep);
            background: var(--sky-soft);
            border: 1px solid var(--border-accent);
            padding: 2px 9px;
            border-radius: 999px;
        }

        /* Indicadores calmos */
        .stats-strip {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 14px;
            animation: quietFade 0.35s ease both;
        }

        @media (max-width: 780px) {
            .stats-strip { grid-template-columns: 1fr; }
        }

        .stat-box {
            background: var(--sky-surface);
            border: 1px solid var(--border-quiet);
            border-radius: 18px;
            padding: 15px 18px;
            box-shadow: var(--shadow-quiet);
        }

        .stat-box small {
            display: block;
            font-size: 0.74rem;
            font-weight: 600;
            color: var(--ink-muted);
            margin-bottom: 3px;
        }

        .stat-box strong {
            font-family: 'Cormorant Garamond', Georgia, serif;
            font-size: 1.45rem;
            font-weight: 700;
            color: var(--ink-deep);
        }

        /* Painéis principais */
        .calm-card {
            background: var(--sky-surface);
            border: 1px solid var(--border-quiet);
            border-radius: 20px;
            padding: 24px;
            box-shadow: var(--shadow-quiet);
            animation: quietFade 0.4s ease both;
        }

        .calm-card h2 {
            margin: 0 0 5px;
            font-family: 'Cormorant Garamond', Georgia, serif;
            font-size: 1.52rem;
            font-weight: 700;
            color: var(--ink-deep);
        }

        .card-sub {
            margin: 0 0 18px;
            font-size: 0.87rem;
            color: var(--ink-calm);
            line-height: 1.5;
        }

        /* Calendário + Lista lado a lado */
        .view-grid {
            display: grid;
            grid-template-columns: minmax(0, 1.05fr) minmax(0, 1.25fr);
            gap: 20px;
            align-items: start;
        }

        @media (max-width: 900px) {
            .view-grid { grid-template-columns: 1fr; }
        }

        .calendar-days {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 10px;
        }

        .day-tile {
            border: 1px solid var(--border-quiet);
            background: var(--sky-mist);
            border-radius: 14px;
            padding: 12px 14px;
            text-align: left;
            cursor: pointer;
            font-family: inherit;
            color: var(--ink-deep);
            transition: border-color 0.16s ease, background-color 0.16s ease;
        }

        .day-tile:hover {
            border-color: var(--accent-blue);
            background: var(--sky-wash);
        }

        .day-tile.is-active {
            background: var(--sky-soft);
            border-color: var(--accent-blue);
            box-shadow: inset 0 0 0 1px var(--accent-blue);
        }

        .day-tile strong {
            display: block;
            font-size: 0.9rem;
            margin-bottom: 2px;
        }

        .day-tile span {
            font-size: 0.77rem;
            color: var(--ink-calm);
        }

        /* Lista de horários */
        .slot-list {
            display: grid;
            gap: 10px;
        }

        .slot-item {
            border: 1px solid var(--border-quiet);
            background: var(--sky-mist);
            border-radius: 14px;
            padding: 13px 16px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 14px;
            flex-wrap: wrap;
        }

        .slot-item[data-hidden="1"] {
            display: none;
        }

        .slot-time {
            font-weight: 700;
            color: var(--ink-deep);
            font-size: 0.92rem;
        }

        .slot-meta {
            font-size: 0.8rem;
            color: var(--ink-calm);
            margin-top: 2px;
        }

        .btn-select {
            padding: 7px 14px;
            border-radius: 999px;
            border: 1px solid var(--accent-blue);
            background: var(--sky-surface);
            color: var(--accent-deep);
            font-family: inherit;
            font-size: 0.81rem;
            font-weight: 600;
            cursor: pointer;
            transition: background-color 0.16s ease, color 0.16s ease;
        }

        .btn-select:hover {
            background: var(--accent-blue);
            color: #ffffff;
        }

        .btn-wait {
            padding: 7px 13px;
            border-radius: 999px;
            border: 1px solid var(--border-accent);
            background: var(--periwinkle-tint);
            color: var(--ink-calm);
            font-family: inherit;
            font-size: 0.79rem;
            font-weight: 600;
            cursor: pointer;
        }

        .btn-cancel-sm {
            padding: 6px 12px;
            border-radius: 999px;
            border: 1px solid #c5cee8;
            background: var(--sky-surface);
            color: var(--ink-calm);
            font-family: inherit;
            font-size: 0.78rem;
            font-weight: 600;
            cursor: pointer;
        }

        /* Formulário e Meus Agendamentos */
        .bottom-grid {
            display: grid;
            grid-template-columns: minmax(0, 1.15fr) minmax(0, 1fr);
            gap: 20px;
            align-items: start;
        }

        @media (max-width: 900px) {
            .bottom-grid { grid-template-columns: 1fr; }
        }

        .form-stack {
            display: grid;
            gap: 13px;
        }

        .two-col {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 12px;
        }

        @media (max-width: 580px) {
            .two-col { grid-template-columns: 1fr; }
        }

        .field {
            display: grid;
            gap: 5px;
        }

        .field label {
            font-size: 0.82rem;
            font-weight: 600;
            color: var(--ink-deep);
        }

        input, select, textarea {
            width: 100%;
            padding: 10px 13px;
            border-radius: 12px;
            border: 1px solid var(--border-accent);
            background: var(--sky-mist);
            color: var(--ink-deep);
            font-family: inherit;
            font-size: 0.88rem;
        }

        input:focus, select:focus, textarea:focus {
            outline: none;
            background: var(--sky-surface);
            border-color: var(--accent-blue);
        }

        .btn-calm-primary {
            padding: 10px 20px;
            border-radius: 999px;
            border: 0;
            background: var(--accent-blue);
            color: #ffffff;
            font-family: inherit;
            font-size: 0.88rem;
            font-weight: 600;
            cursor: pointer;
            transition: background-color 0.16s ease;
        }

        .btn-calm-primary:hover {
            background: var(--accent-deep);
        }

        .booked-card {
            border: 1px solid var(--border-quiet);
            background: var(--sky-wash);
            border-radius: 14px;
            padding: 13px 15px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: wrap;
            margin-bottom: 10px;
        }

        .empty-quiet {
            padding: 18px;
            border-radius: 14px;
            background: var(--sky-mist);
            border: 1px solid var(--border-quiet);
            text-align: center;
            font-size: 0.86rem;
            color: var(--ink-calm);
        }

        .calm-footer {
            background: var(--sky-surface);
            border: 1px solid var(--border-quiet);
            border-radius: 16px;
            padding: 14px 20px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 14px;
            flex-wrap: wrap;
            font-size: 0.83rem;
            color: var(--ink-calm);
        }
    </style>
</head>
<body>
    <header class="topbar">
        <div class="topbar-inner">
            <div class="brand-quiet">
                <strong>Empodera CRIA</strong>
                <span>— <?= e($instituicaoNome) ?></span>
                <span class="role-chip"><?= e($rotuloPerfil) ?></span>
            </div>

            <div class="nav-right">
                <span><?= e($nome) ?></span>
                <?php if ($email !== ''): ?>
                    <span class="nav-email">(<?= e($email) ?>)</span>
                <?php endif; ?>
                <a href="/dashboard.php" class="btn-ghost">Painel inicial</a>
                <a href="/logout.php" class="btn-exit">Sair</a>
            </div>
        </div>
    </header>

    <main class="container">
        <?php if ($mensagem !== ''): ?>
            <div class="notice <?= $tipoMensagem === 'sucesso' ? 'notice-ok' : 'notice-warn' ?>" role="status">
                <?= $mensagem ?>
            </div>
        <?php endif; ?>

        <section class="calm-hero" aria-label="Acolhimento Psicológico">
            <div>
                <div class="calm-tag">02 • Espaço de Escuta e Acolhimento</div>
                <h1>Agendamento <em>Psicológico</em></h1>
                <p>Consulte os horários disponíveis em formato de calendário ou lista, visualize local e orientações antes de confirmar, e gerencie seus atendimentos com sigilo.</p>
            </div>

            <div class="info-panel">
                <small>Informações da unidade</small>
                <div class="info-line">
                    <span>Disponibilidade padrão</span>
                    <?php if (mb_strtolower($horarioPadrao) === 'a definir'): ?>
                        <span class="tag-tbd">A definir</span>
                    <?php else: ?>
                        <strong><?= e($horarioPadrao) ?></strong>
                    <?php endif; ?>
                </div>
                <div class="info-line">
                    <span>Local na escola</span>
                    <?php if (mb_strtolower($localPadrao) === 'a definir'): ?>
                        <span class="tag-tbd">A definir</span>
                    <?php else: ?>
                        <strong><?= e($localPadrao) ?></strong>
                    <?php endif; ?>
                </div>
                <?php if ($orientacaoGeral !== ''): ?>
                    <div class="slot-meta" style="margin:0; padding: 2px 4px;"><?= e($orientacaoGeral) ?></div>
                <?php endif; ?>
            </div>
        </section>

        <section class="stats-strip" aria-label="Resumo da agenda">
            <div class="stat-box">
                <small>Horários livres</small>
                <strong><?= $disponiveisCount ?> slot(s)</strong>
            </div>
            <div class="stat-box">
                <small><?= $perfil === 'gestao' ? 'Reservas na unidade' : 'Seus agendamentos' ?></small>
                <strong><?= $perfil === 'gestao' ? count($todosAgendados) : count($meusAgendamentos) ?></strong>
            </div>
            <div class="stat-box">
                <small>Sigilo da sessão</small>
                <strong>Protegido</strong>
            </div>
        </section>

        <!-- Calendário e Lista de horários -->
        <section class="calm-card" aria-label="Calendário e lista de horários">
            <h2>Calendário e Lista de Horários</h2>
            <p class="card-sub">Selecione um dia no calendário ou veja todos os horários listados ao lado. O motivo do atendimento não é exibido publicamente.</p>

            <div class="view-grid">
                <div>
                    <div class="calendar-days" id="calendario-dias">
                        <button type="button" class="day-tile is-active" data-dia="">
                            <strong>Todos os dias</strong>
                            <span><?= count($slots) ?> horário(s) no total</span>
                        </button>
                        <?php foreach ($porData as $dIso => $listaDia): ?>
                            <?php
                            $livresDia = 0;
                            foreach ($listaDia as $ld) {
                                if (($ld['status'] ?? '') === 'disponivel') {
                                    $livresDia++;
                                }
                            }
                            ?>
                            <button type="button" class="day-tile" data-dia="<?= e($dIso) ?>">
                                <strong><?= e(formatarDataBr($dIso)) ?></strong>
                                <span><?= $livresDia ?> livre(s) de <?= count($listaDia) ?></span>
                            </button>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="slot-list" id="lista-horarios">
                    <?php foreach ($slots as $sl): ?>
                        <?php
                        $sId = (string) ($sl['id'] ?? '');
                        $sData = (string) ($sl['data'] ?? '');
                        $sHora = (string) ($sl['hora'] ?? '');
                        $sLocal = (string) ($sl['local'] ?? $localPadrao);
                        $sOri = (string) ($sl['orientacao'] ?? '');
                        $sStatus = (string) ($sl['status'] ?? 'disponivel');
                        $esperaQtd = is_array($sl['lista_espera'] ?? null) ? count($sl['lista_espera']) : 0;
                        ?>
                        <div class="slot-item" data-dia="<?= e($sData) ?>" data-hidden="0">
                            <div>
                                <div class="slot-time">
                                    <?= e(formatarDataBr($sData)) ?> • <?= e($sHora) ?>
                                </div>
                                <div class="slot-meta">
                                    Local: <?= e($sLocal) ?>
                                    <?= $sOri !== '' ? ' • ' . e($sOri) : '' ?>
                                </div>
                            </div>

                            <?php if ($sStatus === 'disponivel'): ?>
                                <button
                                    type="button"
                                    class="btn-select"
                                    data-escolher-slot="<?= e($sId) ?>"
                                    data-resumo="<?= e(formatarDataBr($sData) . ' às ' . $sHora . ' (' . $sLocal . ')') ?>"
                                >
                                    Escolher horário
                                </button>
                            <?php else: ?>
                                <form method="post" style="margin:0; display:flex; align-items:center; gap:8px;">
                                    <input type="hidden" name="acao" value="entrar_espera">
                                    <input type="hidden" name="slot_id" value="<?= e($sId) ?>">
                                    <input type="hidden" name="canal_aviso" value="Notificação no sistema e e-mail">
                                    <span class="tag-tbd">Reservado</span>
                                    <button type="submit" class="btn-wait">
                                        Lista de espera<?= $esperaQtd > 0 ? ' (' . $esperaQtd . ')' : '' ?>
                                    </button>
                                </form>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>

        <!-- Confirmação de agendamento + Meus agendamentos ou Gestão -->
        <section class="bottom-grid">
            <?php if ($perfil === 'gestao'): ?>
                <article class="calm-card">
                    <h2>Publicar Horário e Ajustar Unidade</h2>
                    <p class="card-sub">Cadastre novos horários na grade e defina informações gerais da unidade (padrão "A definir").</p>

                    <form method="post" class="form-stack">
                        <input type="hidden" name="acao" value="criar_horario_gestao">
                        <div class="two-col">
                            <div class="field">
                                <label for="nova_data">Data</label>
                                <input type="date" id="nova_data" name="nova_data" value="<?= e(date('Y-m-d', strtotime('+1 day'))) ?>" required>
                            </div>
                            <div class="field">
                                <label for="nova_hora">Horário</label>
                                <input type="time" id="nova_hora" name="nova_hora" value="09:00" required>
                            </div>
                        </div>
                        <div class="two-col">
                            <div class="field">
                                <label for="novo_local">Local do atendimento</label>
                                <input type="text" id="novo_local" name="novo_local" value="<?= e($localPadrao) ?>" placeholder="A definir">
                            </div>
                            <div class="field">
                                <label for="nova_orientacao">Orientação prévia</label>
                                <input type="text" id="nova_orientacao" name="nova_orientacao" value="Atendimento sigiloso e acolhedor.">
                            </div>
                        </div>
                        <div>
                            <button type="submit" class="btn-calm-primary">Adicionar horário</button>
                        </div>
                    </form>

                    <hr style="border:0; border-top:1px solid var(--border-quiet); margin: 20px 0;">

                    <form method="post" class="form-stack">
                        <input type="hidden" name="acao" value="config_geral_gestao">
                        <div class="two-col">
                            <div class="field">
                                <label for="horario_padrao">Disponibilidade padrão</label>
                                <input type="text" id="horario_padrao" name="horario_padrao" value="<?= e($horarioPadrao) ?>">
                            </div>
                            <div class="field">
                                <label for="local_padrao">Local padrão na escola</label>
                                <input type="text" id="local_padrao" name="local_padrao" value="<?= e($localPadrao) ?>">
                            </div>
                        </div>
                        <div class="field">
                            <label for="orientacao_geral">Mensagem de acolhimento</label>
                            <textarea id="orientacao_geral" name="orientacao_geral" rows="2"><?= e($orientacaoGeral) ?></textarea>
                        </div>
                        <div>
                            <button type="submit" class="btn-calm-primary">Salvar informações gerais</button>
                        </div>
                    </form>
                </article>
            <?php else: ?>
                <article class="calm-card" id="painel-confirmacao">
                    <h2>Confirmar Agendamento</h2>
                    <p class="card-sub">Escolha um horário livre acima e, se desejar, registre uma observação privada (não exibida para colegas).</p>

                    <form method="post" class="form-stack">
                        <input type="hidden" name="acao" value="agendar_horario">

                        <div class="field">
                            <label for="slot_id">Horário selecionado</label>
                            <select id="slot_id" name="slot_id" required>
                                <?php foreach ($slots as $sl): ?>
                                    <?php if (($sl['status'] ?? '') === 'disponivel'): ?>
                                        <option value="<?= e((string) ($sl['id'] ?? '')) ?>">
                                            <?= e(formatarDataBr((string) ($sl['data'] ?? '')) . ' às ' . (string) ($sl['hora'] ?? '')) ?>
                                        </option>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="field">
                            <label for="lembrete">Lembrete discreto</label>
                            <select id="lembrete" name="lembrete">
                                <option value="Dia anterior e mesmo dia">Dia anterior e mesmo dia</option>
                                <option value="No dia anterior">No dia anterior</option>
                                <option value="No mesmo dia">No mesmo dia</option>
                                <option value="Sem lembrete">Sem lembrete</option>
                            </select>
                        </div>

                        <div class="field">
                            <label for="nota_sigilosa">Anotação particular opcional (sigilosa)</label>
                            <textarea id="nota_sigilosa" name="nota_sigilosa" rows="2" maxlength="220" placeholder="Opcional. Se preferir, deixe em branco."></textarea>
                        </div>

                        <div>
                            <button type="submit" class="btn-calm-primary">Confirmar agendamento</button>
                        </div>
                    </form>
                </article>
            <?php endif; ?>

            <article class="calm-card">
                <h2><?= $perfil === 'gestao' ? 'Atendimentos Reservados' : 'Seus Agendamentos Ativos' ?></h2>
                <p class="card-sub">
                    <?= $perfil === 'gestao'
                        ? 'Visualização interna de horários reservados na unidade.'
                        : 'Você pode cancelar ou remarcar a qualquer momento sem constrangimento.' ?>
                </p>

                <?php $listaExibida = $perfil === 'gestao' ? $todosAgendados : $meusAgendamentos; ?>
                <?php if (count($listaExibida) === 0): ?>
                    <div class="empty-quiet">
                        Nenhum agendamento ativo no momento.
                    </div>
                <?php else: ?>
                    <?php foreach ($listaExibida as $ag): ?>
                        <div class="booked-card">
                            <div>
                                <div class="slot-time">
                                    <?= e(formatarDataBr((string) ($ag['data'] ?? ''))) ?> • <?= e((string) ($ag['hora'] ?? '')) ?>
                                </div>
                                <div class="slot-meta">
                                    <?php if ($perfil === 'gestao'): ?>
                                        Estudante: <?= e((string) ($ag['agendado_por_nome'] ?? 'Estudante')) ?> •
                                    <?php endif; ?>
                                    Lembrete: <?= e((string) ($ag['lembrete'] ?? 'Dia anterior e mesmo dia')) ?>
                                </div>
                            </div>

                            <form method="post" style="margin:0;">
                                <input type="hidden" name="acao" value="cancelar_agendamento">
                                <input type="hidden" name="slot_id" value="<?= e((string) ($ag['id'] ?? '')) ?>">
                                <button type="submit" class="btn-cancel-sm">Cancelar horário</button>
                            </form>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </article>
        </section>

        <footer class="calm-footer">
            <div><strong>Sigilo e cuidado:</strong> acesso reservado e sem exposição na escola.</div>
            <div><strong>Instituição:</strong> <?= e($instituicaoNome) ?></div>
        </footer>
    </main>

    <script>
        const botoesDia = Array.from(document.querySelectorAll('#calendario-dias .day-tile'));
        const itensSlot = Array.from(document.querySelectorAll('#lista-horarios .slot-item'));
        const selectSlot = document.getElementById('slot_id');

        botoesDia.forEach((btn) => {
            btn.addEventListener('click', () => {
                botoesDia.forEach((b) => b.classList.remove('is-active'));
                btn.classList.add('is-active');
                const diaSelecionado = btn.getAttribute('data-dia') || '';

                itensSlot.forEach((item) => {
                    const itemDia = item.getAttribute('data-dia') || '';
                    item.setAttribute('data-hidden', diaSelecionado === '' || itemDia === diaSelecionado ? '0' : '1');
                });
            });
        });

        document.querySelectorAll('[data-escolher-slot]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const idSlot = btn.getAttribute('data-escolher-slot') || '';
                if (selectSlot && idSlot !== '') {
                    selectSlot.value = idSlot;
                    selectSlot.focus();
                }
            });
        });
    </script>
</body>
</html>
