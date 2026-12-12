<?php
$pageTitle      = 'Google Shopping';
$pageBreadcrumb = 'Site / Google Shopping';
$e = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
?>

<?php if (!empty($flash['msg'])): ?>
<div class="adm-alert adm-alert-<?= $flash['type'] === 'success' ? 'success' : 'error' ?>"><?= $e($flash['msg']) ?></div>
<?php endif; ?>

<?php if (!$migrationAplicada): ?>
<div class="adm-alert adm-alert-error">
    A migration <strong>migration_v8_4_google_merchant.sql</strong> ainda não foi aplicada neste banco.
    O feed funciona com os valores padrão, mas GTIN, marca por produto e categorias do Google só ficam disponíveis depois dela.
</div>
<?php endif; ?>

<?php if ($erroFeed): ?>
<div class="adm-alert adm-alert-error"><?= $e($erroFeed) ?></div>
<?php endif; ?>

<?php if ($dados): ?>
<div class="adm-stats">
    <div class="adm-stat verde">
        <div class="adm-stat-label">No feed</div>
        <div class="adm-stat-value"><?= (int) $dados['total_validos'] ?></div>
        <div class="adm-stat-sub"><?= $dados['ativo'] ? 'produto(s) enviados ao Google' : 'feed DESATIVADO (vazio)' ?></div>
    </div>
    <div class="adm-stat laranja">
        <div class="adm-stat-label">Com avisos</div>
        <div class="adm-stat-value"><?= count($dados['avisos']) ?></div>
        <div class="adm-stat-sub">vão no feed, mas podem melhorar</div>
    </div>
    <div class="adm-stat roxo">
        <div class="adm-stat-label">Fora do feed</div>
        <div class="adm-stat-value"><?= count($dados['excluidos']) ?></div>
        <div class="adm-stat-sub">inativos, sem imagem ou sem preço</div>
    </div>
</div>
<?php endif; ?>

<div class="adm-card" style="margin-bottom:1.5rem">
    <div class="adm-card-header">
        <span class="adm-card-title">URL do feed para o Merchant Center</span>
    </div>
    <div class="adm-card-body">
        <div style="display:flex;gap:0.5rem;flex-wrap:wrap;align-items:center">
            <input type="text" class="adm-input" id="url-feed" readonly value="<?= $e($urlFeed) ?>" style="flex:1;min-width:280px">
            <button type="button" class="adm-btn adm-btn-secondary adm-btn-sm" onclick="navigator.clipboard.writeText(document.getElementById('url-feed').value);this.textContent='Copiado ✓'">Copiar</button>
            <a href="<?= $e($urlFeed) ?>" target="_blank" rel="noopener" class="adm-btn adm-btn-secondary adm-btn-sm">Abrir XML</a>
            <a href="/admin/google-shopping/baixar" class="adm-btn adm-btn-primary adm-btn-sm">⬇ Baixar XML</a>
        </div>
        <div class="adm-hint" style="margin-top:0.75rem">
            O feed é gerado na hora, a partir do cadastro de produtos: qualquer alteração (preço, estoque, foto) aparece no próximo
            acesso do Google, sem precisar regerar arquivo. No Merchant Center: <strong>Produtos › Fontes de dados › Adicionar
            fonte de produtos › Adicionar produtos de um arquivo › Inserir um link</strong>, cole a URL acima e agende a busca diária.
            O frete deve ser configurado no Merchant Center (Configurações de envio).
        </div>
    </div>
</div>

<form method="POST" action="/admin/google-shopping">
<input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">

<div class="adm-card" style="margin-bottom:1.5rem">
    <div class="adm-card-header">
        <span class="adm-card-title">Configurações</span>
    </div>
    <div class="adm-card-body">
        <div class="adm-form-grid adm-form-grid-2">
            <div class="adm-form-group">
                <label>Marca padrão *</label>
                <input type="text" name="google_feed_marca" maxlength="70" required
                       value="<?= $e($dados['marca_padrao'] ?? 'Iraná Natural') ?>">
                <div class="adm-hint">Usada quando o produto não tem marca própria. Não use "Genérico" ou "N/A".</div>
            </div>
            <div class="adm-form-group">
                <label style="display:flex;gap:0.5rem;align-items:center;margin-top:1.8rem">
                    <input type="checkbox" name="google_feed_ativo" <?= ($dados['ativo'] ?? true) ? 'checked' : '' ?>>
                    Feed ativo (desmarcado, o XML sai sem produtos)
                </label>
            </div>
        </div>
    </div>
</div>

<div class="adm-card" style="margin-bottom:1.5rem">
    <div class="adm-card-header">
        <span class="adm-card-title">Categorias do Google</span>
    </div>
    <div class="adm-card-body">
        <div class="adm-hint" style="margin-bottom:1rem">
            Informe o ID numérico da <a href="https://www.google.com/basepages/producttype/taxonomy-with-ids.pt-BR.txt" target="_blank" rel="noopener">taxonomia de produtos do Google</a>
            para cada categoria da loja (ex.: <strong>2073</strong> = Alimentos, bebidas e tabaco › Bebidas › Chás e infusões).
            É opcional, mas melhora a classificação dos anúncios.
        </div>
        <div class="adm-table-wrap">
            <table class="adm-table">
                <thead><tr><th>Categoria da loja</th><th style="width:200px">ID Google</th></tr></thead>
                <tbody>
                <?php foreach ($categorias as $cat): ?>
                    <tr>
                        <td><?= $e($cat['nome']) ?><?= (int) $cat['ativo'] !== 1 ? ' <span class="adm-badge adm-badge-gray">inativa</span>' : '' ?></td>
                        <td>
                            <input type="text" inputmode="numeric" pattern="\d*" class="adm-input" style="width:140px"
                                   name="google_categoria[<?= (int) $cat['id'] ?>]"
                                   value="<?= $e($cat['google_categoria_id'] ?? '') ?>"
                                   <?= $migrationAplicada ? '' : 'disabled' ?>>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<div style="margin-bottom:2rem">
    <button type="submit" class="adm-btn adm-btn-primary">Salvar configurações</button>
</div>
</form>

<?php if ($dados && $dados['excluidos']): ?>
<div class="adm-card" style="margin-bottom:1.5rem">
    <div class="adm-card-header">
        <span class="adm-card-title">Fora do feed (<?= count($dados['excluidos']) ?>)</span>
    </div>
    <div class="adm-card-body">
        <div class="adm-table-wrap">
            <table class="adm-table">
                <thead><tr><th>Produto</th><th>Motivo</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($dados['excluidos'] as $x): ?>
                    <tr>
                        <td><?= $e($x['nome']) ?></td>
                        <td><?= $e(implode('; ', $x['motivos'])) ?></td>
                        <td><a href="/admin/produtos/<?= (int) $x['id'] ?>/editar" class="adm-btn adm-btn-secondary adm-btn-xs">Editar</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php endif; ?>

<?php if ($dados && $dados['avisos']): ?>
<div class="adm-card" style="margin-bottom:1.5rem">
    <div class="adm-card-header">
        <span class="adm-card-title">No feed, com avisos (<?= count($dados['avisos']) ?>)</span>
    </div>
    <div class="adm-card-body">
        <div class="adm-table-wrap">
            <table class="adm-table">
                <thead><tr><th>Produto</th><th>Aviso</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($dados['avisos'] as $x): ?>
                    <tr>
                        <td><?= $e($x['nome']) ?></td>
                        <td><?= $e(implode('; ', $x['avisos'])) ?></td>
                        <td><a href="/admin/produtos/<?= (int) $x['id'] ?>/editar" class="adm-btn adm-btn-secondary adm-btn-xs">Editar</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php endif; ?>
