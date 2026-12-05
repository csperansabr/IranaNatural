<?php
/** @var array $user */
/** @var array|null $admin */  // null = novo admin
/** @var array $dados */
/** @var array $erros */
$isEdicao  = isset($admin) && $admin;
$pageTitle = $isEdicao ? 'Editar Administrador' : 'Novo Administrador';
$action    = $isEdicao ? "/admin/administradores/{$admin['id']}/editar" : '/admin/administradores/novo';

$ehVoce    = $isEdicao && ((int) $admin['id'] === (int) $user['id']);
?>

<div class="adm-card" style="max-width: 600px;">
    <div class="adm-card-header">
        <h2><?= $isEdicao ? '✏️ Editar Administrador' : '➕ Novo Administrador' ?></h2>
    </div>
    <div class="adm-card-body">

        <?php if (!empty($flash['msg'])): ?>
        <div class="adm-alert adm-alert-<?= htmlspecialchars($flash['type'] ?? 'info', ENT_QUOTES, 'UTF-8') ?>">
            <?= htmlspecialchars($flash['msg'], ENT_QUOTES, 'UTF-8') ?>
        </div>
        <?php endif; ?>

        <?php if (!empty($erros)): ?>
        <div class="adm-alert adm-alert-error">
            <strong>Corrija os erros:</strong>
            <ul style="margin: 0.5rem 0 0 1rem; padding: 0">
                <?php foreach ($erros as $e): ?>
                <li><?= htmlspecialchars($e, ENT_QUOTES, 'UTF-8') ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
        <?php endif; ?>

        <form action="<?= $action ?>" method="POST">
            <input type="hidden" name="_csrf" value="<?= \App\Core\Session::csrfToken() ?>">

            <div class="adm-form-group">
                <label for="nome">Nome Completo *</label>
                <input type="text" id="nome" name="nome" required
                       value="<?= htmlspecialchars($dados['nome'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                       placeholder="Nome do administrador"
                       maxlength="150">
            </div>

            <div class="adm-form-group">
                <label for="email">E-mail *</label>
                <input type="email" id="email" name="email" required
                       value="<?= htmlspecialchars($dados['email'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                       placeholder="admin@irananatural.com.br"
                       maxlength="150"
                       autocomplete="email">
            </div>

            <div class="adm-form-group">
                <label for="perfil">Perfil de Acesso *</label>
                <select id="perfil" name="perfil" <?= $ehVoce ? 'disabled title="Você não pode alterar seu próprio perfil"' : '' ?>>
                    <option value="ADMIN" <?= ($dados['perfil'] ?? '') === 'ADMIN' ? 'selected' : '' ?>>Admin — Acesso operacional</option>
                    <option value="SUPER_ADMIN" <?= ($dados['perfil'] ?? '') === 'SUPER_ADMIN' ? 'selected' : '' ?>>Super Admin — Acesso total (incluindo gestão de admins)</option>
                </select>
                <?php if ($ehVoce): ?>
                <input type="hidden" name="perfil" value="<?= htmlspecialchars($dados['perfil'] ?? 'ADMIN', ENT_QUOTES, 'UTF-8') ?>">
                <small style="color:#718096">Você não pode alterar seu próprio perfil.</small>
                <?php endif; ?>
            </div>

            <?php if (!$isEdicao): ?>
            <!-- Aviso sobre convite seguro -->
            <div style="background:#f0f9f0; border:1px solid #c6f6d5; border-radius:8px; padding:1rem; margin-bottom:1rem;">
                <p style="margin:0 0 6px; font-size:0.85rem; font-weight:700; color:#276749;">
                    Convite seguro de ativação
                </p>
                <p style="margin:0; font-size:0.82rem; color:#276749; line-height:1.5;">
                    Ao criar este administrador, um e-mail de convite será enviado automaticamente.<br>
                    O próprio usuário definirá sua senha e configurará o 2FA no primeiro acesso.<br>
                    <strong>Nenhuma senha é definida por você.</strong>
                </p>
            </div>
            <?php endif; ?>

            <div style="display: flex; gap: 1rem; margin-top: 1.5rem; flex-wrap: wrap;">
                <button type="submit" class="adm-btn adm-btn-primary">
                    <?= $isEdicao ? '💾 Salvar Alterações' : '✉️ Criar e Enviar Convite' ?>
                </button>
                <a href="/admin/administradores" class="adm-btn adm-btn-secondary">Cancelar</a>
            </div>
        </form>

        <?php if ($isEdicao && !($admin['conta_ativada'] ?? true)): ?>
        <hr style="margin: 2rem 0; border: none; border-top: 1px solid #eee;">
        <div style="background:#fff8e1; border:1px solid #f59e0b; border-radius:8px; padding:1rem; font-size:0.85rem;">
            <p style="margin:0 0 8px; font-weight:700; color:#92400e;">Conta aguardando ativação</p>
            <p style="margin:0 0 12px; color:#92400e; line-height:1.5;">
                Este administrador ainda não concluiu o processo de ativação da conta via convite.
            </p>
            <a href="/admin/convites" class="adm-btn adm-btn-warning adm-btn-sm">Ver Convites</a>
        </div>
        <?php endif; ?>
    </div>
</div>
