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
$mercadoFile = $storageDir . '/economia_circular_itens.json';

function lerMercadoJson(string $file): array {
    if (!is_file($file)) {
        return [];
    }
    $data = json_decode((string) file_get_contents($file), true);
    return is_array($data) ? $data : [];
}

function salvarMercadoJson(string $file, array $data): void {
    file_put_contents($file, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
}

function itensPadraoEconomia(string $instNome, int $instId): array {
    return [
        [
            'id' => 'EC-001',
            'titulo' => 'Teclado Bluetooth Compacto Rosa Pastel',
            'categoria' => 'Eletrônicos',
            'preco' => 65.00,
            'preco_original' => 85.00,
            'estado' => 'Muito bom',
            'descricao' => 'Teclado sem fio com conexão estável e teclas macias. Pouco uso, acompanha cabo USB-C.',
            'defeito_descricao' => 'Pequeno risco superficial na borda inferior direita.',
            'defeito_impacto' => 'Apenas estético; não afeta digitação nem conexão.',
            'tempo_uso' => '6 meses',
            'reparos' => 'Sem reparos ou trocas de peça.',
            'vendedor_id' => 9001,
            'vendedor_nome' => 'Estudante da Unidade',
            'instituicao_id' => $instId,
            'instituicao_nome' => $instNome,
            'avaliacao_vendedor' => '4.9 ★ (12 negociações)',
            'status' => 'ativo', // ativo | pausado | vendido
            'favoritos_ids' => [],
            'mensagens' => [],
            'pos_compra' => [],
        ],
        [
            'id' => 'EC-002',
            'titulo' => 'Conjunto de Cadernos Universitários & Fichário',
            'categoria' => 'Material Escolar',
            'preco' => 28.00,
            'preco_original' => 28.00,
            'estado' => 'Novo',
            'descricao' => 'Cadernos sem uso, folhas intactas e capa dura em tons claros.',
            'defeito_descricao' => 'Nenhum defeito identificado.',
            'defeito_impacto' => 'Sem impacto no uso.',
            'tempo_uso' => 'Sem uso (novo)',
            'reparos' => 'Nenhum.',
            'vendedor_id' => 9002,
            'vendedor_nome' => 'Colega da Turma',
            'instituicao_id' => $instId,
            'instituicao_nome' => $instNome,
            'avaliacao_vendedor' => '4.8 ★ (8 negociações)',
            'status' => 'ativo',
            'favoritos_ids' => [],
            'mensagens' => [],
            'pos_compra' => [],
        ],
        [
            'id' => 'EC-003',
            'titulo' => 'Bola de Vôlei para Treino Leve',
            'categoria' => 'Esportes',
            'preco' => 35.00,
            'preco_original' => 50.00,
            'estado' => 'Bom',
            'descricao' => 'Mantém boa pressão e costura firme. Indicada para treinos recreativos.',
            'defeito_descricao' => 'Leve desgaste na pintura externa por uso em quadra.',
            'defeito_impacto' => 'Redução de preço aplicada; uso normal mantido.',
            'tempo_uso' => '10 meses',
            'reparos' => 'Sem reparos.',
            'vendedor_id' => 9003,
            'vendedor_nome' => 'Estudante Verificado',
            'instituicao_id' => $instId,
            'instituicao_nome' => $instNome,
            'avaliacao_vendedor' => '4.7 ★ (6 negociações)',
            'status' => 'ativo',
            'favoritos_ids' => [],
            'mensagens' => [],
            'pos_compra' => [],
        ],
    ];
}

$mercadoAll = lerMercadoJson($mercadoFile);
$chaveInst = (string) $instituicaoId;
if (!isset($mercadoAll[$chaveInst]) || !is_array($mercadoAll[$chaveInst])) {
    $mercadoAll[$chaveInst] = itensPadraoEconomia($instituicaoNome, $instituicaoId);
    salvarMercadoJson($mercadoFile, $mercadoAll);
}

$mensagem = '';
$tipoMensagem = 'ok';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $acao = (string) ($_POST['acao'] ?? '');
    $itensAtual = $mercadoAll[$chaveInst] ?? [];

    if ($acao === 'publicar_anuncio') {
        $titulo = trim((string) ($_POST['titulo'] ?? ''));
        $categoria = trim((string) ($_POST['categoria'] ?? 'Geral'));
        $preco = max(0.0, (float) ($_POST['preco'] ?? 0));
        $precoOrig = max($preco, (float) ($_POST['preco_original'] ?? $preco));
        $estado = trim((string) ($_POST['estado'] ?? 'Bom'));
        $descricao = trim((string) ($_POST['descricao'] ?? ''));
        $defDesc = trim((string) ($_POST['defeito_descricao'] ?? 'Sem defeitos relatados.'));
        $defImp = trim((string) ($_POST['defeito_impacto'] ?? 'Sem impacto no uso.'));
        $tempoUso = trim((string) ($_POST['tempo_uso'] ?? 'Não informado'));
        $reparos = trim((string) ($_POST['reparos'] ?? 'Sem registros de reparo.'));

        if ($titulo !== '' && $descricao !== '') {
            $itensAtual[] = [
                'id' => 'EC-' . str_pad((string) (count($itensAtual) + 1), 3, '0', STR_PAD_LEFT) . '-' . random_int(10, 99),
                'titulo' => $titulo,
                'categoria' => $categoria !== '' ? $categoria : 'Geral',
                'preco' => $preco,
                'preco_original' => $precoOrig,
                'estado' => in_array($estado, ['Novo', 'Muito bom', 'Bom', 'Regular'], true) ? $estado : 'Bom',
                'descricao' => $descricao,
                'defeito_descricao' => $defDesc !== '' ? $defDesc : 'Sem defeitos relatados.',
                'defeito_impacto' => $defImp !== '' ? $defImp : 'Sem impacto no uso.',
                'tempo_uso' => $tempoUso !== '' ? $tempoUso : 'Não informado',
                'reparos' => $reparos !== '' ? $reparos : 'Sem registros de reparo.',
                'vendedor_id' => $usuarioId,
                'vendedor_nome' => $nome !== '' ? $nome : 'Estudante',
                'instituicao_id' => $instituicaoId,
                'instituicao_nome' => $instituicaoNome,
                'avaliacao_vendedor' => '5.0 ★ (Institucional)',
                'status' => 'ativo',
                'favoritos_ids' => [],
                'mensagens' => [],
                'pos_compra' => [],
            ];
            $mercadoAll[$chaveInst] = $itensAtual;
            salvarMercadoJson($mercadoFile, $mercadoAll);
            $mensagem = 'Anúncio publicado na economia circular com classificação, conservação e transparência de uso.';
        }
    } elseif ($acao === 'alterar_status_anuncio') {
        $itemId = trim((string) ($_POST['item_id'] ?? ''));
        $novoStatus = trim((string) ($_POST['novo_status'] ?? 'ativo'));
        foreach ($itensAtual as &$it) {
            if (($it['id'] ?? '') === $itemId && ($perfil === 'gestao' || (int) ($it['vendedor_id'] ?? 0) === $usuarioId)) {
                if (in_array($novoStatus, ['ativo', 'pausado', 'vendido'], true)) {
                    $it['status'] = $novoStatus;
                    $mensagem = 'Status do anúncio atualizado para "' . $novoStatus . '".';
                }
                break;
            }
        }
        unset($it);
        $mercadoAll[$chaveInst] = $itensAtual;
        salvarMercadoJson($mercadoFile, $mercadoAll);
    } elseif ($acao === 'excluir_anuncio') {
        $itemId = trim((string) ($_POST['item_id'] ?? ''));
        $novaLista = [];
        foreach ($itensAtual as $it) {
            $podeExcluir = ($perfil === 'gestao' || (int) ($it['vendedor_id'] ?? 0) === $usuarioId);
            if (($it['id'] ?? '') === $itemId && $podeExcluir) {
                $mensagem = 'Anúncio removido da listagem.';
                continue;
            }
            $novaLista[] = $it;
        }
        $mercadoAll[$chaveInst] = $novaLista;
        salvarMercadoJson($mercadoFile, $mercadoAll);
    } elseif ($acao === 'toggle_favorito') {
        $itemId = trim((string) ($_POST['item_id'] ?? ''));
        foreach ($itensAtual as &$it) {
            if (($it['id'] ?? '') === $itemId) {
                $favs = is_array($it['favoritos_ids'] ?? null) ? $it['favoritos_ids'] : [];
                if (in_array($usuarioId, $favs, true)) {
                    $favs = array_values(array_diff($favs, [$usuarioId]));
                    $mensagem = 'Item removido dos seus salvos/favoritos.';
                } else {
                    $favs[] = $usuarioId;
                    $mensagem = 'Item salvo nos seus favoritos.';
                }
                $it['favoritos_ids'] = $favs;
                break;
            }
        }
        unset($it);
        $mercadoAll[$chaveInst] = $itensAtual;
        salvarMercadoJson($mercadoFile, $mercadoAll);
    } elseif ($acao === 'enviar_mensagem_proposta') {
        $itemId = trim((string) ($_POST['item_id'] ?? ''));
        $tipoContato = trim((string) ($_POST['tipo_contato'] ?? 'Mensagem'));
        $valorProposta = trim((string) ($_POST['valor_proposta'] ?? ''));
        $textoMsg = trim((string) ($_POST['texto_msg'] ?? ''));

        foreach ($itensAtual as &$it) {
            if (($it['id'] ?? '') === $itemId && $textoMsg !== '') {
                $msgs = is_array($it['mensagens'] ?? null) ? $it['mensagens'] : [];
                $msgs[] = [
                    'autor' => $nome,
                    'tipo' => $tipoContato,
                    'proposta' => $valorProposta,
                    'texto' => $textoMsg,
                    'data' => date('d/m/Y H:i'),
                ];
                $it['mensagens'] = $msgs;
                $mensagem = $tipoContato === 'Proposta'
                    ? 'Proposta de preço enviada ao vendedor.'
                    : 'Mensagem enviada ao vendedor.';
                break;
            }
        }
        unset($it);
        $mercadoAll[$chaveInst] = $itensAtual;
        salvarMercadoJson($mercadoFile, $mercadoAll);
    } elseif ($acao === 'registrar_pos_compra') {
        $itemId = trim((string) ($_POST['item_id'] ?? ''));
        $acaoPos = trim((string) ($_POST['acao_pos'] ?? 'Recebimento confirmado'));
        $avaliacaoNota = trim((string) ($_POST['avaliacao_nota'] ?? '5 ★'));
        $relatoPos = trim((string) ($_POST['relato_pos'] ?? ''));

        foreach ($itensAtual as &$it) {
            if (($it['id'] ?? '') === $itemId) {
                $pos = is_array($it['pos_compra'] ?? null) ? $it['pos_compra'] : [];
                $pos[] = [
                    'usuario' => $nome,
                    'acao' => $acaoPos,
                    'nota' => $avaliacaoNota,
                    'relato' => $relatoPos,
                    'data' => date('d/m/Y H:i'),
                ];
                $it['pos_compra'] = $pos;
                if ($acaoPos === 'Recebimento confirmado') {
                    $it['status'] = 'vendido';
                }
                $mensagem = 'Registro pós-compra salvo na plataforma.';
                break;
            }
        }
        unset($it);
        $mercadoAll[$chaveInst] = $itensAtual;
        salvarMercadoJson($mercadoFile, $mercadoAll);
    }
}

$itens = $mercadoAll[$chaveInst] ?? [];
$ativosCount = 0;
$meusSalvosCount = 0;
$meusAnunciosCount = 0;

foreach ($itens as $it) {
    if (($it['status'] ?? 'ativo') === 'ativo') {
        $ativosCount++;
    }
    if (in_array($usuarioId, is_array($it['favoritos_ids'] ?? null) ? $it['favoritos_ids'] : [], true)) {
        $meusSalvosCount++;
    }
    if ((int) ($it['vendedor_id'] ?? 0) === $usuarioId) {
        $meusAnunciosCount++;
    }
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Economia Circular — Empodera CRIA</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,600;0,700;1,600&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        /* Paleta amarelo pastel e rosa pastel */
        :root {
            --butter-bg: #fffdf4;
            --butter-soft: #fff6d6;
            --butter-warm: #faebb8;
            --rose-bg: #fff7fa;
            --rose-soft: #fde4ee;
            --rose-petal: #f7c7dc;
            --rose-accent: #d45d8c;
            --rose-deep: #a93b68;
            --honey-accent: #c98a1e;
            --ink-warm: #3b2732;
            --ink-sub: #5f4754;
            --ink-faint: #876f7c;
            --line-pastel: #efd2dc;
            --line-butter: #edd79b;
            --card-white: #ffffff;
            --shadow-pastel: 0 10px 26px rgba(212, 93, 140, 0.07), 0 3px 10px rgba(201, 138, 30, 0.06);
        }

        *, *::before, *::after { box-sizing: border-box; }

        @keyframes pastelRise {
            from { opacity: 0; transform: translateY(8px); }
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
            color: var(--ink-warm);
            background-color: var(--butter-bg);
            background-image:
                radial-gradient(circle at 14% 8%, rgba(253, 228, 238, 0.72), transparent 38%),
                radial-gradient(circle at 86% 12%, rgba(255, 246, 214, 0.90), transparent 42%),
                radial-gradient(circle at 50% 95%, rgba(247, 199, 220, 0.35), transparent 45%);
            -webkit-font-smoothing: antialiased;
        }

        :focus-visible {
            outline: 2px solid var(--rose-accent);
            outline-offset: 2px;
        }

        /* Cabeçalho sem logos, com Empodera CRIA à esquerda */
        .topbar {
            width: 100%;
            background: rgba(255, 253, 244, 0.95);
            backdrop-filter: blur(8px);
            border-bottom: 1.5px solid var(--line-pastel);
            position: sticky;
            top: 0;
            z-index: 25;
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

        .brand-left {
            display: flex;
            align-items: center;
            justify-content: flex-start;
            margin-right: auto;
            gap: 10px;
            flex-wrap: wrap;
            font-size: 0.95rem;
        }

        .brand-left strong {
            font-family: 'Cormorant Garamond', Georgia, serif;
            font-size: 1.4rem;
            font-weight: 700;
            color: var(--ink-warm);
        }

        .brand-left span {
            color: var(--ink-sub);
        }

        .pastel-badge {
            font-size: 0.75rem;
            font-weight: 700;
            color: var(--rose-deep);
            background: linear-gradient(135deg, var(--rose-soft) 0%, var(--butter-soft) 100%);
            border: 1px solid var(--rose-petal);
            padding: 3px 11px;
            border-radius: 999px;
        }

        .nav-actions {
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 0.85rem;
            color: var(--ink-sub);
        }

        .nav-email { color: var(--ink-faint); }

        @media (max-width: 900px) {
            .nav-email { display: none; }
        }

        .btn-pill-yellow {
            text-decoration: none;
            font-weight: 700;
            color: var(--ink-warm);
            background: var(--butter-soft);
            border: 1px solid var(--line-butter);
            padding: 7px 14px;
            border-radius: 999px;
            transition: background-color 0.16s ease;
        }

        .btn-pill-yellow:hover {
            background: var(--butter-warm);
        }

        .btn-pill-rose {
            text-decoration: none;
            font-weight: 700;
            color: var(--rose-deep);
            background: var(--rose-soft);
            border: 1px solid var(--rose-petal);
            padding: 7px 14px;
            border-radius: 999px;
            transition: all 0.16s ease;
        }

        .btn-pill-rose:hover {
            background: var(--rose-accent);
            border-color: var(--rose-accent);
            color: #ffffff;
        }

        .container {
            max-width: 1160px;
            margin: 0 auto;
            padding: 28px 24px 64px;
            display: grid;
            gap: 22px;
        }

        .flash-msg {
            padding: 14px 18px;
            border-radius: 16px;
            background: linear-gradient(135deg, var(--butter-soft) 0%, var(--rose-soft) 100%);
            border: 1.5px solid var(--rose-petal);
            font-size: 0.9rem;
            font-weight: 600;
            color: var(--ink-warm);
            animation: pastelRise 0.28s ease both;
        }

        /* Hero amarelo + rosa pastel */
        .hero-pastel {
            background: var(--card-white);
            border: 1.5px solid var(--line-pastel);
            border-radius: 24px;
            padding: 28px 30px;
            box-shadow: var(--shadow-pastel);
            display: grid;
            grid-template-columns: minmax(0, 1.4fr) minmax(0, 1fr);
            gap: 22px;
            align-items: center;
            animation: pastelRise 0.34s ease both;
        }

        @media (max-width: 860px) {
            .hero-pastel { grid-template-columns: 1fr; }
        }

        .hero-kicker {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            font-size: 0.77rem;
            font-weight: 700;
            color: var(--rose-deep);
            background: var(--rose-soft);
            border: 1px solid var(--rose-petal);
            padding: 4px 12px;
            border-radius: 999px;
            margin-bottom: 10px;
        }

        .hero-pastel h1 {
            margin: 0 0 8px;
            font-family: 'Cormorant Garamond', Georgia, serif;
            font-size: clamp(2rem, 3.3vw, 2.5rem);
            font-weight: 700;
            color: var(--ink-warm);
            line-height: 1.1;
        }

        .hero-pastel h1 em {
            font-style: italic;
            color: var(--rose-accent);
        }

        .hero-pastel p {
            margin: 0;
            font-size: 0.92rem;
            color: var(--ink-sub);
            line-height: 1.58;
        }

        .highlights-box {
            background: linear-gradient(150deg, var(--butter-soft) 0%, var(--rose-soft) 100%);
            border: 1.5px solid var(--line-butter);
            border-radius: 18px;
            padding: 18px 20px;
            display: grid;
            gap: 9px;
        }

        .highlights-box small {
            font-size: 0.72rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: var(--rose-deep);
        }

        .highlight-chip {
            background: rgba(255, 255, 255, 0.86);
            border: 1px solid var(--line-pastel);
            border-radius: 12px;
            padding: 8px 12px;
            font-size: 0.83rem;
            color: var(--ink-warm);
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
        }

        .highlight-chip strong { color: var(--rose-deep); }

        /* Métricas */
        .kpi-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 14px;
            animation: pastelRise 0.38s ease both;
        }

        @media (max-width: 780px) {
            .kpi-grid { grid-template-columns: 1fr; }
        }

        .kpi-card {
            background: var(--card-white);
            border: 1.5px solid var(--line-pastel);
            border-radius: 18px;
            padding: 15px 18px;
            box-shadow: var(--shadow-pastel);
        }

        .kpi-card small {
            display: block;
            font-size: 0.74rem;
            font-weight: 700;
            color: var(--ink-faint);
            margin-bottom: 3px;
        }

        .kpi-card strong {
            font-family: 'Cormorant Garamond', Georgia, serif;
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--ink-warm);
        }

        /* Seções pastel */
        .pastel-panel {
            background: var(--card-white);
            border: 1.5px solid var(--line-pastel);
            border-radius: 22px;
            padding: 24px 26px;
            box-shadow: var(--shadow-pastel);
            animation: pastelRise 0.42s ease both;
        }

        .pastel-panel h2 {
            margin: 0 0 5px;
            font-family: 'Cormorant Garamond', Georgia, serif;
            font-size: 1.58rem;
            font-weight: 700;
            color: var(--ink-warm);
        }

        .panel-desc {
            margin: 0 0 16px;
            font-size: 0.87rem;
            color: var(--ink-sub);
            line-height: 1.52;
        }

        /* Barra de busca, filtros e ordenação */
        .toolbar-grid {
            display: grid;
            grid-template-columns: minmax(200px, 1.5fr) repeat(3, minmax(140px, 1fr));
            gap: 12px;
            margin-bottom: 18px;
        }

        @media (max-width: 920px) {
            .toolbar-grid { grid-template-columns: 1fr 1fr; }
        }

        @media (max-width: 580px) {
            .toolbar-grid { grid-template-columns: 1fr; }
        }

        input, select, textarea {
            width: 100%;
            padding: 10px 14px;
            border-radius: 14px;
            border: 1.5px solid var(--line-pastel);
            background: var(--butter-bg);
            color: var(--ink-warm);
            font-family: inherit;
            font-size: 0.88rem;
        }

        input:focus, select:focus, textarea:focus {
            outline: none;
            background: var(--card-white);
            border-color: var(--rose-accent);
        }

        /* Grade de anúncios */
        .ads-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(330px, 1fr));
            gap: 18px;
        }

        .ad-card {
            background: var(--card-white);
            border: 1.5px solid var(--line-pastel);
            border-radius: 20px;
            overflow: hidden;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            box-shadow: var(--shadow-pastel);
            transition: transform 0.18s ease, border-color 0.18s ease;
        }

        .ad-card:hover {
            transform: translateY(-2px);
            border-color: var(--rose-petal);
        }

        .ad-card[data-hidden="1"] {
            display: none;
        }

        /* Área visual do produto (fotos/ângulos + estado + preço) */
        .ad-visual {
            background: linear-gradient(135deg, var(--butter-soft) 0%, var(--rose-soft) 100%);
            padding: 16px 18px;
            border-bottom: 1px solid var(--line-pastel);
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 12px;
        }

        .ad-price {
            font-family: 'Cormorant Garamond', Georgia, serif;
            font-size: 1.85rem;
            font-weight: 700;
            color: var(--ink-warm);
            line-height: 1;
        }

        .ad-price-old {
            font-size: 0.78rem;
            color: var(--ink-faint);
            text-decoration: line-through;
            margin-top: 3px;
        }

        .cond-pill {
            display: inline-block;
            padding: 4px 11px;
            border-radius: 999px;
            font-size: 0.75rem;
            font-weight: 700;
            background: var(--card-white);
            color: var(--rose-deep);
            border: 1px solid var(--rose-petal);
        }

        .ad-body {
            padding: 16px 18px;
            display: grid;
            gap: 10px;
            font-size: 0.86rem;
        }

        .ad-title {
            margin: 0;
            font-size: 1.04rem;
            font-weight: 700;
            color: var(--ink-warm);
        }

        .ad-meta-line {
            font-size: 0.79rem;
            color: var(--ink-faint);
        }

        .defect-box {
            background: var(--butter-soft);
            border: 1px solid var(--line-butter);
            border-radius: 12px;
            padding: 9px 12px;
            font-size: 0.8rem;
            color: var(--ink-warm);
            display: grid;
            gap: 3px;
        }

        .history-box {
            background: var(--rose-bg);
            border: 1px solid var(--line-pastel);
            border-radius: 12px;
            padding: 9px 12px;
            font-size: 0.8rem;
            color: var(--ink-sub);
            display: grid;
            gap: 2px;
        }

        .ad-actions-bar {
            padding: 12px 18px 16px;
            border-top: 1px solid var(--line-pastel);
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            align-items: center;
        }

        .btn-rose-main {
            padding: 8px 15px;
            border-radius: 999px;
            border: 0;
            background: linear-gradient(135deg, var(--rose-accent) 0%, #e07a5f 100%);
            color: #ffffff;
            font-family: inherit;
            font-size: 0.81rem;
            font-weight: 700;
            cursor: pointer;
        }

        .btn-butter-sec {
            padding: 7px 13px;
            border-radius: 999px;
            border: 1px solid var(--line-butter);
            background: var(--butter-soft);
            color: var(--ink-warm);
            font-family: inherit;
            font-size: 0.8rem;
            font-weight: 600;
            cursor: pointer;
        }

        .drawer-box {
            margin: 0 18px 16px;
            padding: 14px;
            border-radius: 14px;
            background: var(--butter-bg);
            border: 1px solid var(--line-pastel);
            display: none;
            gap: 10px;
        }

        .drawer-box.is-open {
            display: grid;
        }

        /* Publicar anúncio + Pós-compra / Gestão */
        .two-panels {
            display: grid;
            grid-template-columns: minmax(0, 1.25fr) minmax(0, 1fr);
            gap: 20px;
            align-items: start;
        }

        @media (max-width: 920px) {
            .two-panels { grid-template-columns: 1fr; }
        }

        .form-grid {
            display: grid;
            gap: 12px;
        }

        .two-cols {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 12px;
        }

        @media (max-width: 580px) {
            .two-cols { grid-template-columns: 1fr; }
        }

        .field {
            display: grid;
            gap: 5px;
        }

        .field label {
            font-size: 0.81rem;
            font-weight: 700;
            color: var(--ink-warm);
        }

        .pastel-footer {
            background: var(--card-white);
            border: 1.5px solid var(--line-pastel);
            border-radius: 18px;
            padding: 15px 22px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 14px;
            flex-wrap: wrap;
            font-size: 0.84rem;
            color: var(--ink-sub);
        }
    </style>
</head>
<body>
    <header class="topbar">
        <div class="topbar-inner">
            <div class="brand-left">
                <strong>Empodera CRIA</strong>
                <span>— <?= e($instituicaoNome) ?></span>
                <span class="pastel-badge"><?= e($rotuloPerfil) ?></span>
            </div>

            <div class="nav-actions">
                <span><?= e($nome) ?></span>
                <?php if ($email !== ''): ?>
                    <span class="nav-email">(<?= e($email) ?>)</span>
                <?php endif; ?>
                <a href="/dashboard.php" class="btn-pill-yellow">Painel inicial</a>
                <a href="/logout.php" class="btn-pill-rose">Sair</a>
            </div>
        </div>
    </header>

    <main class="container">
        <?php if ($mensagem !== ''): ?>
            <div class="flash-msg" role="status"><?= e($mensagem) ?></div>
        <?php endif; ?>

        <section class="hero-pastel" aria-label="Economia Circular Interna">
            <div>
                <div class="hero-kicker">03 • Economia Circular Interna</div>
                <h1>Marketplace de <em>Economia Circular</em></h1>
                <p>Compre, troque ou repasse itens com transparência entre estudantes da unidade. Veja estado de conservação, histórico do item, detalhes de uso e negocie com segurança.</p>
            </div>

            <div class="highlights-box">
                <small>Prioridades da comunidade estudantil</small>
                <div class="highlight-chip">
                    <span>Destaque principal</span>
                    <strong>Fotos, conservação e preço</strong>
                </div>
                <div class="highlight-chip">
                    <span>Defeitos e histórico</span>
                    <strong>Campo claro + impacto no uso</strong>
                </div>
                <div class="highlight-chip">
                    <span>Ações rápidas</span>
                    <strong>Favoritar, propor e avaliar</strong>
                </div>
            </div>
        </section>

        <section class="kpi-grid" aria-label="Indicadores do marketplace">
            <div class="kpi-card">
                <small>Anúncios ativos</small>
                <strong><?= $ativosCount ?> item(ns)</strong>
            </div>
            <div class="kpi-card">
                <small>Seus salvos / favoritos</small>
                <strong><?= $meusSalvosCount ?> item(ns)</strong>
            </div>
            <div class="kpi-card">
                <small>Seus anúncios publicados</small>
                <strong><?= $meusAnunciosCount ?> item(ns)</strong>
            </div>
        </section>

        <!-- Vitrine com pesquisa, redução e ordenação -->
        <section class="pastel-panel" aria-label="Vitrine de produtos">
            <h2>Vitrine e Pesquisa de Produtos</h2>
            <p class="panel-desc">Filtre por nome, palavra relacionada, categoria ou vendedor, reduza por preço ou conservação e ordene conforme sua preferência.</p>

            <div class="toolbar-grid">
                <input type="search" id="busca-texto" placeholder="Buscar produto, palavra ou vendedor..." aria-label="Buscar produto">

                <select id="filtro-conservacao" aria-label="Filtrar por estado de conservação">
                    <option value="">Conservação: Todos</option>
                    <option value="Novo">Novo</option>
                    <option value="Muito bom">Muito bom</option>
                    <option value="Bom">Bom</option>
                    <option value="Regular">Regular</option>
                </select>

                <select id="filtro-preco" aria-label="Reduzir por faixa de preço">
                    <option value="">Preço: Qualquer valor</option>
                    <option value="30">Até R$ 30,00</option>
                    <option value="50">Até R$ 50,00</option>
                    <option value="100">Até R$ 100,00</option>
                </select>

                <select id="ordenar-itens" aria-label="Ordenar anúncios">
                    <option value="padrao">Ordenar: Mais recentes</option>
                    <option value="menor_preco">Menor preço</option>
                    <option value="maior_preco">Maior preço</option>
                    <option value="conservacao">Melhor estado de conservação</option>
                    <option value="avaliacao">Melhor avaliação do vendedor</option>
                </select>
            </div>

            <div class="ads-grid" id="grade-anuncios">
                <?php
                $pesoEstado = ['Novo' => 4, 'Muito bom' => 3, 'Bom' => 2, 'Regular' => 1];
                foreach ($itens as $idx => $it):
                    $idItem = (string) ($it['id'] ?? '');
                    $titItem = (string) ($it['titulo'] ?? '');
                    $catItem = (string) ($it['categoria'] ?? 'Geral');
                    $precoItem = (float) ($it['preco'] ?? 0);
                    $precoOrigItem = (float) ($it['preco_original'] ?? $precoItem);
                    $estItem = (string) ($it['estado'] ?? 'Bom');
                    $descItem = (string) ($it['descricao'] ?? '');
                    $defDesc = (string) ($it['defeito_descricao'] ?? '');
                    $defImp = (string) ($it['defeito_impacto'] ?? '');
                    $tempoUso = (string) ($it['tempo_uso'] ?? '');
                    $reparos = (string) ($it['reparos'] ?? '');
                    $vendId = (int) ($it['vendedor_id'] ?? 0);
                    $vendNome = (string) ($it['vendedor_nome'] ?? 'Estudante');
                    $vendAval = (string) ($it['avaliacao_vendedor'] ?? '5.0 ★');
                    $statusItem = (string) ($it['status'] ?? 'ativo');
                    $favs = is_array($it['favoritos_ids'] ?? null) ? $it['favoritos_ids'] : [];
                    $isFav = in_array($usuarioId, $favs, true);
                    $msgs = is_array($it['mensagens'] ?? null) ? $it['mensagens'] : [];
                    $posLista = is_array($it['pos_compra'] ?? null) ? $it['pos_compra'] : [];
                    $donoOuGestao = ($perfil === 'gestao' || $vendId === $usuarioId);
                    $notaNum = 5.0;
                    if (preg_match('/([0-9]+(?:\.[0-9]+)?)/', $vendAval, $mNota)) {
                        $notaNum = (float) $mNota[1];
                    }
                ?>
                    <article
                        class="ad-card"
                        data-hidden="0"
                        data-busca="<?= e(mb_strtolower($titItem . ' ' . $catItem . ' ' . $descItem . ' ' . $vendNome)) ?>"
                        data-estado="<?= e($estItem) ?>"
                        data-preco="<?= e((string) $precoItem) ?>"
                        data-ordem-inicial="<?= (int) $idx ?>"
                        data-peso-estado="<?= (int) ($pesoEstado[$estItem] ?? 2) ?>"
                        data-nota-vendedor="<?= e((string) $notaNum) ?>"
                    >
                        <div class="ad-visual">
                            <div>
                                <div class="ad-price">R$ <?= number_format($precoItem, 2, ',', '.') ?></div>
                                <?php if ($precoOrigItem > $precoItem): ?>
                                    <div class="ad-price-old">Antes: R$ <?= number_format($precoOrigItem, 2, ',', '.') ?></div>
                                <?php endif; ?>
                            </div>
                            <div style="text-align:right; display:grid; gap:5px;">
                                <span class="cond-pill"><?= e($estItem) ?></span>
                                <span class="ad-meta-line"><?= e($catItem) ?> • <?= e(strtoupper($statusItem)) ?></span>
                            </div>
                        </div>

                        <div class="ad-body">
                            <h3 class="ad-title"><?= e($titItem) ?></h3>
                            <div class="ad-meta-line">
                                Vendedor: <strong><?= e($vendNome) ?></strong> (<?= e($instituicaoNome) ?>) • <?= e($vendAval) ?>
                            </div>
                            <p style="margin:0; color:var(--ink-sub); line-height:1.5;"><?= e($descItem) ?></p>

                            <div class="defect-box">
                                <strong>Defeitos / marcas de uso:</strong> <?= e($defDesc) ?>
                                <span><strong>Impacto no uso:</strong> <?= e($defImp) ?></span>
                            </div>

                            <div class="history-box">
                                <span><strong>Tempo de uso:</strong> <?= e($tempoUso) ?></span>
                                <span><strong>Histórico / reparos:</strong> <?= e($reparos) ?></span>
                            </div>

                            <?php if (count($msgs) > 0): ?>
                                <div class="ad-meta-line">
                                    <strong>Interações (<?= count($msgs) ?>):</strong>
                                    <?php $ultimaM = $msgs[count($msgs) - 1]; ?>
                                    <?= e((string) ($ultimaM['tipo'] ?? 'Mensagem')) ?> de <?= e((string) ($ultimaM['autor'] ?? '')) ?>
                                    <?= !empty($ultimaM['proposta']) ? ' (' . e((string) $ultimaM['proposta']) . ')' : '' ?>
                                </div>
                            <?php endif; ?>

                            <?php if (count($posLista) > 0): ?>
                                <div class="ad-meta-line">
                                    <strong>Pós-compra:</strong> <?= e((string) ($posLista[count($posLista) - 1]['acao'] ?? '')) ?>
                                </div>
                            <?php endif; ?>
                        </div>

                        <div class="ad-actions-bar">
                            <button type="button" class="btn-rose-main" data-toggle-drawer="contato-<?= e($idItem) ?>">
                                Mensagem / Proposta
                            </button>

                            <form method="post" style="margin:0;">
                                <input type="hidden" name="acao" value="toggle_favorito">
                                <input type="hidden" name="item_id" value="<?= e($idItem) ?>">
                                <button type="submit" class="btn-butter-sec">
                                    <?= $isFav ? 'Salvo ♥' : 'Salvar / Favoritar' ?>
                                </button>
                            </form>

                            <button type="button" class="btn-butter-sec" data-toggle-drawer="pos-<?= e($idItem) ?>">
                                Pós-compra
                            </button>

                            <?php if ($donoOuGestao): ?>
                                <form method="post" style="margin:0; display:inline-flex; gap:5px; align-items:center;">
                                    <input type="hidden" name="acao" value="alterar_status_anuncio">
                                    <input type="hidden" name="item_id" value="<?= e($idItem) ?>">
                                    <select name="novo_status" style="width:auto; padding:5px 9px; font-size:0.76rem;">
                                        <option value="ativo" <?= $statusItem === 'ativo' ? 'selected' : '' ?>>Ativo</option>
                                        <option value="pausado" <?= $statusItem === 'pausado' ? 'selected' : '' ?>>Pausar</option>
                                        <option value="vendido" <?= $statusItem === 'vendido' ? 'selected' : '' ?>>Vendido</option>
                                    </select>
                                    <button type="submit" class="btn-butter-sec">Salvar</button>
                                </form>

                                <form method="post" style="margin:0;">
                                    <input type="hidden" name="acao" value="excluir_anuncio">
                                    <input type="hidden" name="item_id" value="<?= e($idItem) ?>">
                                    <button type="submit" class="btn-butter-sec">Excluir</button>
                                </form>
                            <?php endif; ?>
                        </div>

                        <!-- Gaveta de Mensagem / Proposta -->
                        <div class="drawer-box" id="contato-<?= e($idItem) ?>">
                            <form method="post" class="form-grid">
                                <input type="hidden" name="acao" value="enviar_mensagem_proposta">
                                <input type="hidden" name="item_id" value="<?= e($idItem) ?>">
                                <div class="two-cols">
                                    <select name="tipo_contato">
                                        <option value="Mensagem">Enviar mensagem / dúvida</option>
                                        <option value="Proposta">Fazer proposta de preço</option>
                                    </select>
                                    <input type="text" name="valor_proposta" placeholder="Proposta (ex.: R$ 45,00)">
                                </div>
                                <input type="text" name="texto_msg" placeholder="Escreva sua mensagem ou pergunta ao vendedor..." required>
                                <button type="submit" class="btn-rose-main">Enviar</button>
                            </form>
                        </div>

                        <!-- Gaveta Pós-Compra -->
                        <div class="drawer-box" id="pos-<?= e($idItem) ?>">
                            <form method="post" class="form-grid">
                                <input type="hidden" name="acao" value="registrar_pos_compra">
                                <input type="hidden" name="item_id" value="<?= e($idItem) ?>">
                                <div class="two-cols">
                                    <select name="acao_pos">
                                        <option value="Recebimento confirmado">Confirmar recebimento</option>
                                        <option value="Avaliação da negociação">Avaliar negociação e estado</option>
                                        <option value="Problema reportado">Informar algum problema</option>
                                    </select>
                                    <select name="avaliacao_nota">
                                        <option value="5 ★">5 ★ — Excelente</option>
                                        <option value="4 ★">4 ★ — Bom</option>
                                        <option value="3 ★">3 ★ — Regular</option>
                                        <option value="2 ★">2 ★ — Abaixo do esperado</option>
                                    </select>
                                </div>
                                <input type="text" name="relato_pos" placeholder="Detalhes do recebimento, avaliação ou observação...">
                                <button type="submit" class="btn-butter-sec">Registrar pós-compra</button>
                            </form>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        </section>

        <!-- Criar novo anúncio + Resumo de transparência -->
        <section class="two-panels">
            <article class="pastel-panel">
                <h2>Publicar Novo Anúncio</h2>
                <p class="panel-desc">Preencha classificação, conservação, preço e transparência sobre defeitos e histórico para facilitar a confiança de quem compra.</p>

                <form method="post" class="form-grid">
                    <input type="hidden" name="acao" value="publicar_anuncio">

                    <div class="two-cols">
                        <div class="field">
                            <label for="titulo">Título do produto</label>
                            <input type="text" id="titulo" name="titulo" required placeholder="Ex.: Mochila escolar reforçada">
                        </div>
                        <div class="field">
                            <label for="categoria">Categoria</label>
                            <input type="text" id="categoria" name="categoria" value="Geral" placeholder="Ex.: Material Escolar, Roupas">
                        </div>
                    </div>

                    <div class="two-cols">
                        <div class="field">
                            <label for="preco">Valor atual (R$)</label>
                            <input type="number" id="preco" name="preco" step="0.50" min="0" value="25.00" required>
                        </div>
                        <div class="field">
                            <label for="preco_original">Valor de referência / anterior (R$)</label>
                            <input type="number" id="preco_original" name="preco_original" step="0.50" min="0" value="35.00">
                        </div>
                    </div>

                    <div class="two-cols">
                        <div class="field">
                            <label for="estado">Estado de conservação</label>
                            <select id="estado" name="estado">
                                <option value="Novo">Novo</option>
                                <option value="Muito bom">Muito bom</option>
                                <option value="Bom" selected>Bom</option>
                                <option value="Regular">Regular</option>
                            </select>
                        </div>
                        <div class="field">
                            <label for="tempo_uso">Tempo de uso</label>
                            <input type="text" id="tempo_uso" name="tempo_uso" placeholder="Ex.: 4 meses">
                        </div>
                    </div>

                    <div class="field">
                        <label for="descricao">Descrição detalhada</label>
                        <textarea id="descricao" name="descricao" rows="2" required placeholder="Descreva características, medidas, modelo ou estado geral..."></textarea>
                    </div>

                    <div class="two-cols">
                        <div class="field">
                            <label for="defeito_descricao">Defeito ou marca de uso</label>
                            <input type="text" id="defeito_descricao" name="defeito_descricao" placeholder="Ex.: Pequeno desgaste no zíper">
                        </div>
                        <div class="field">
                            <label for="defeito_impacto">Como afeta o uso / manutenção</label>
                            <input type="text" id="defeito_impacto" name="defeito_impacto" placeholder="Ex.: Fecha normalmente; sem reparos">
                        </div>
                    </div>

                    <div>
                        <button type="submit" class="btn-rose-main">Publicar anúncio</button>
                    </div>
                </form>
            </article>

            <article class="pastel-panel">
                <h2>Boas Práticas da Economia Circular</h2>
                <p class="panel-desc">Baseadas nas respostas dos estudantes para tornar a troca e a venda interna mais simples, clara e confiável.</p>

                <div class="form-grid">
                    <div class="defect-box">
                        <strong>1. Clareza acima de tudo</strong>
                        <span>Informar estado de conservação e qualquer marca de uso evita dúvidas e facilita a decisão rápida.</span>
                    </div>
                    <div class="history-box">
                        <strong>2. Negociação dentro da unidade</strong>
                        <span>Combine entregas presenciais em espaços seguros da escola e registre o recebimento quando concluir.</span>
                    </div>
                    <div class="defect-box">
                        <strong>3. Controle dos seus anúncios</strong>
                        <span>Pause temporariamente, ajuste o status para vendido ou remova anúncios sempre que precisar.</span>
                    </div>
                </div>
            </article>
        </section>

        <footer class="pastel-footer">
            <div><strong>Economia circular:</strong> reutilização consciente entre estudantes da unidade.</div>
            <div><strong>Instituição:</strong> <?= e($instituicaoNome) ?></div>
        </footer>
    </main>

    <script>
        const buscaInput = document.getElementById('busca-texto');
        const selEstado = document.getElementById('filtro-conservacao');
        const selPreco = document.getElementById('filtro-preco');
        const selOrdem = document.getElementById('ordenar-itens');
        const gradeAds = document.getElementById('grade-anuncios');

        function aplicarFiltrosEOrdenacao() {
            if (!gradeAds) return;
            const cards = Array.from(gradeAds.querySelectorAll('.ad-card'));
            const termo = (buscaInput ? buscaInput.value : '').trim().toLowerCase();
            const estadoAlvo = selEstado ? selEstado.value : '';
            const precoMax = selPreco && selPreco.value !== '' ? parseFloat(selPreco.value) : null;
            const ordem = selOrdem ? selOrdem.value : 'padrao';

            cards.forEach((card) => {
                const texto = card.getAttribute('data-busca') || '';
                const estado = card.getAttribute('data-estado') || '';
                const preco = parseFloat(card.getAttribute('data-preco') || '0');

                const okTexto = termo === '' || texto.includes(termo);
                const okEstado = estadoAlvo === '' || estado === estadoAlvo;
                const okPreco = precoMax === null || preco <= precoMax;

                card.setAttribute('data-hidden', (okTexto && okEstado && okPreco) ? '0' : '1');
            });

            cards.sort((a, b) => {
                const precoA = parseFloat(a.getAttribute('data-preco') || '0');
                const precoB = parseFloat(b.getAttribute('data-preco') || '0');
                const estA = parseInt(a.getAttribute('data-peso-estado') || '0', 10);
                const estB = parseInt(b.getAttribute('data-peso-estado') || '0', 10);
                const notaA = parseFloat(a.getAttribute('data-nota-vendedor') || '0');
                const notaB = parseFloat(b.getAttribute('data-nota-vendedor') || '0');
                const iniA = parseInt(a.getAttribute('data-ordem-inicial') || '0', 10);
                const iniB = parseInt(b.getAttribute('data-ordem-inicial') || '0', 10);

                if (ordem === 'menor_preco') return precoA - precoB;
                if (ordem === 'maior_preco') return precoB - precoA;
                if (ordem === 'conservacao') return estB - estA;
                if (ordem === 'avaliacao') return notaB - notaA;
                return iniA - iniB;
            });

            cards.forEach((card) => gradeAds.appendChild(card));
        }

        [buscaInput, selEstado, selPreco, selOrdem].forEach((el) => {
            if (el) {
                el.addEventListener('input', aplicarFiltrosEOrdenacao);
                el.addEventListener('change', aplicarFiltrosEOrdenacao);
            }
        });

        document.querySelectorAll('[data-toggle-drawer]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const targetId = btn.getAttribute('data-toggle-drawer');
                const box = targetId ? document.getElementById(targetId) : null;
                if (box) {
                    box.classList.toggle('is-open');
                }
            });
        });
    </script>
</body>
</html>
