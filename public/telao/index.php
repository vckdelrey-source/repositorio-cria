<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/auth.php';

$pdo = getDB();
$instituicoes = $pdo->query("SELECT id, nome, sigla FROM instituicoes WHERE ativa = 1 ORDER BY nome ASC")->fetchAll();
$instSelecionada = (int) ($_GET['instituicao_id'] ?? ($instituicoes[0]['id'] ?? 1));
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Vitrine Telão — Economia Circular Empodera CRIA</title>
    <style>
        body { font-family: Arial, sans-serif; background: #0f172a; color: #f8fafc; margin: 0; min-height: 100vh; display: flex; flex-direction: column; }
        header { background: #1e293b; padding: 18px 28px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 16px; border-bottom: 1px solid #334155; }
        .titulo-area h1 { margin: 0; font-size: 1.5rem; }
        .titulo-area p { margin: 4px 0 0; color: #94a3b8; font-size: 0.95rem; }
        .controles { display: flex; gap: 12px; align-items: center; flex-wrap: wrap; }
        select { padding: 10px 14px; border-radius: 8px; border: 1px solid #475569; background: #0f172a; color: #f8fafc; font-size: 1rem; }
        .metricas { display: flex; gap: 14px; }
        .metrica { background: #0f172a; border: 1px solid #334155; border-radius: 10px; padding: 10px 16px; text-align: center; }
        .metrica strong { display: block; font-size: 1.35rem; color: #38bdf8; }
        .metrica span { font-size: 0.8rem; color: #94a3b8; }
        main { flex: 1; padding: 24px 28px; }
        .vitrine { display: grid; grid-template-columns: repeat(auto-fill, minmax(290px, 1fr)); gap: 20px; }
        .card-produto { background: #1e293b; border: 1px solid #334155; border-radius: 14px; padding: 20px; display: flex; flex-direction: column; justify-content: space-between; gap: 12px; }
        .tags { display: flex; gap: 8px; flex-wrap: wrap; }
        .tag { background: #334155; color: #e2e8f0; padding: 4px 10px; border-radius: 999px; font-size: 0.8rem; font-weight: bold; }
        .tag.destaque { background: #0284c7; color: #fff; }
        .card-produto h2 { margin: 10px 0 6px; font-size: 1.25rem; }
        .card-produto p { margin: 0; color: #cbd5e1; font-size: 0.95rem; line-height: 1.45; }
        .rodape-card { border-top: 1px solid #334155; padding-top: 12px; display: flex; justify-content: space-between; align-items: center; font-size: 0.9rem; color: #94a3b8; }
        .valor { color: #4ade80; font-weight: bold; font-size: 1.05rem; }
        footer { background: #1e293b; border-top: 1px solid #334155; padding: 12px 28px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; font-size: 0.88rem; color: #94a3b8; }
        a { color: #38bdf8; text-decoration: none; }
    </style>
</head>
<body>
    <header>
        <div class="titulo-area">
            <h1>Vitrine de Economia Circular</h1>
            <p>Produtos disponíveis para negociação na comunidade escolar (somente exibição)</p>
        </div>

        <div class="controles">
            <select id="filtro-instituicao" aria-label="Instituição">
                <?php foreach ($instituicoes as $inst): ?>
                    <option value="<?= (int) $inst['id'] ?>" <?= (int) $inst['id'] === $instSelecionada ? 'selected' : '' ?>>
                        <?= e($inst['nome']) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <select id="filtro-categoria" aria-label="Categoria">
                <option value="">Todas as categorias</option>
                <option value="livros">Livros</option>
                <option value="materiais_tecnicos">Materiais técnicos</option>
                <option value="eletronicos">Eletrônicos</option>
                <option value="vestuario">Vestuário</option>
                <option value="outros">Outros</option>
            </select>

            <div class="metricas">
                <div class="metrica">
                    <strong id="stat-ativos">0</strong>
                    <span>Em negociação/ativos</span>
                </div>
                <div class="metrica">
                    <strong id="stat-reutilizados">0</strong>
                    <span>Reutilizados</span>
                </div>
            </div>
        </div>
    </header>

    <main>
        <section id="vitrine" class="vitrine" aria-live="polite">
            <p>Carregando vitrine...</p>
        </section>
    </main>

    <footer>
        <div>Para cadastrar itens ou negociar, acesse o portal no seu celular ou computador.</div>
        <div>
            Atualizado às <span id="hora-atual">--:--:--</span> |
            <a href="/index.php">Acesso ao portal</a>
        </div>
    </footer>

    <script>
        const selectInst = document.getElementById('filtro-instituicao');
        const selectCat = document.getElementById('filtro-categoria');
        const vitrineEl = document.getElementById('vitrine');
        const statAtivosEl = document.getElementById('stat-ativos');
        const statReutilizadosEl = document.getElementById('stat-reutilizados');
        const horaAtualEl = document.getElementById('hora-atual');

        function escapeHtml(texto) {
            const div = document.createElement('div');
            div.textContent = texto ?? '';
            return div.innerHTML;
        }

        function formatarModalidade(item) {
            const tipo = (item.tipo_negociacao || 'troca').toUpperCase();
            if (item.tipo_negociacao === 'venda') {
                const num = Number(item.valor || 0).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                return `VENDA · R$ ${num}`;
            }
            return tipo;
        }

        async function carregarVitrine() {
            const instId = encodeURIComponent(selectInst.value);
            const cat = encodeURIComponent(selectCat.value);
            const url = `/api/telao_dados.php?instituicao_id=${instId}&categoria=${cat}`;

            try {
                const resp = await fetch(url, { cache: 'no-store' });
                if (!resp.ok) throw new Error('Falha ao consultar vitrine');
                const data = await resp.json();

                statAtivosEl.textContent = data.stats?.ativos ?? 0;
                statReutilizadosEl.textContent = data.stats?.reutilizados ?? 0;
                horaAtualEl.textContent = data.atualizado_em ?? '--:--:--';

                const produtos = data.produtos ?? [];
                if (produtos.length === 0) {
                    vitrineEl.innerHTML = '<p>Nenhum produto disponível para exibição nesta categoria no momento.</p>';
                    return;
                }

                vitrineEl.innerHTML = produtos.map((item) => `
                    <article class="card-produto">
                        <div>
                            <div class="tags">
                                <span class="tag destaque">${escapeHtml(item.categoria)}</span>
                                <span class="tag">Conservação: ${escapeHtml(item.estado_conservacao)}</span>
                                <span class="tag">${escapeHtml(item.status)}</span>
                            </div>
                            <h2>${escapeHtml(item.titulo)}</h2>
                            <p>${escapeHtml(item.descricao)}</p>
                        </div>
                        <div class="rodape-card">
                            <span class="valor">${escapeHtml(formatarModalidade(item))}</span>
                            <span>Item #${escapeHtml(String(item.id))}</span>
                        </div>
                    </article>
                `).join('');
            } catch (err) {
                vitrineEl.innerHTML = '<p>Não foi possível atualizar a vitrine agora. Tentando novamente em breve...</p>';
            }
        }

        selectInst.addEventListener('change', carregarVitrine);
        selectCat.addEventListener('change', carregarVitrine);

        carregarVitrine();
        setInterval(carregarVitrine, 20000);
    </script>
</body>
</html>
