<?php
/** @var array $convites */
/** @var array $user */
$pageTitle = 'Convites de Ativação';

function statusConvite(array $c): array {
    if ($c['used_at'])    return ['Utilizado',  'success'];
    if ($c['revoked_at']) return ['Revogado',   'danger'];
    if (strtotime($c['expires_at']) < time()) return ['Expirado', 'warning'];
    return ['Pendente', 'info'];
}
?>

<div class="adm-card">
    <div class="adm-card-header" style="display:flex; justify-content:space-between; align-items:center;">
        <div>
            <h2>✉️ Convites de Ativação</h2>
            <p style="color:#666; font-size:0.85rem; margin:0">
                Gerencie os convites enviados para novos administradores.
            </p>
        </div>
        <a href="/admin/administradores/novo" class="adm-btn adm-btn-primary adm-btn-sm">+ Novo Administrador</a>
    </div>
    <div class="adm-card-body">

        <?php if (!empty($flash['msg'])): ?>
        <div class="adm-alert adm-alert-<?= htmlspecialchars($flash['type'] ?? 'info', ENT_QUOTES, 'UTF-8') ?>">
            <?= htmlspecialchars($flash['msg'], ENT_QUOTES, 'UTF-8') ?>
        </div>
        <?php endif; ?>

        <?php if (empty($convites)): ?>
        <p style="text-align:center; color:#888; padding:2rem">Nenhum convite registrado.</p>
        <?php else: ?>
        <div style="overflow-x:auto">
        <table class="adm-table">
            <thead>
                <tr>
                    <th>Convidado</th>
                    <th>Perfil</th>
                    <th>Criado por</th>
                    <th>Criado em</th>
                    <th>Expira em</th>
                    <th>Status</th>
                    <th>Ações</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($convites as $c):
                [$statusLabel, $statusCls] = statusConvite($c);
                $pendente = !$c['used_at'] && !$c['revoked_at'] && strtotime($c['expires_at']) >= time();
            ?>
            <tr>
                <td>
                    <strong><?= htmlspecialchars($c['admin_nome'], ENT_QUOTES, 'UTF-8') ?></strong><br>
                    <small style="color:#718096"><?= htmlspecialchars($c['admin_email'], ENT_QUOTES, 'UTF-8') ?></small>
                </td>
                <td>
                    <?php if ($c['admin_perfil'] === 'SUPER_ADMIN'): ?>
                    <span class="adm-badge adm-badge-purple">SUPER ADMIN</span>
                    <?php else: ?>
                    <span class="adm-badge adm-badge-blue">ADMIN</span>
                    <?php endif; ?>
                </td>
                <td style="font-size:0.85rem"><?= htmlspecialchars($c['criador_nome'], ENT_QUOTES, 'UTF-8') ?></td>
                <td style="font-size:0.82rem; color:#718096">
                    <?= date('d/m/Y H:i', strtotime($c['created_at'])) ?>
                </td>
                <td style="font-size:0.82rem; color:#718096">
                    <?= date('d/m/Y H:i', strtotime($c['expires_at'])) ?>
                </td>
                <td>
                    <span class="adm-badge adm-badge-<?= $statusCls ?>">
                        <?= $statusLabel ?>
                    </span>
                    <?php if ($c['used_at']): ?>
                    <br><small style="font-size:0.72rem; color:#718096">
                        <?= date('d/m/Y H:i', strtotime($c['used_at'])) ?>
                    </small>
                    <?php endif; ?>
                </td>
                <td>
                    <div style="display:flex; gap:0.4rem; flex-wrap:wrap">

                        <?php if ($pendente): ?>
                        <!-- Revogar -->
                        <form method="POST" action="/admin/convites/<?= $c['id'] ?>/revogar" style="display:inline">
                            <input type="hidden" name="_csrf" value="<?= \App\Core\Session::csrfToken() ?>">
                            <button class="adm-btn adm-btn-danger adm-btn-xs"
                                    title="Revogar convite"
                                    onclick="return confirm('Revogar este convite? O link enviado ao usuário deixará de funcionar.')">
                                🚫 Revogar
                            </button>
                        </form>
                        <?php endif; ?>

                        <?php if (!$c['used_at'] && !$c['conta_ativada'] ?? true): ?>
                        <!-- Reenviar / Gerar novo convite -->
                        <form method="POST" action="/admin/convites/<?= $c['admin_user_id'] ?>/reenviar" style="display:inline">
                            <input type="hidden" name="_csrf" value="<?= \App\Core\Session::csrfToken() ?>">
                            <button class="adm-btn adm-btn-secondary adm-btn-xs"
                                    title="Gerar novo link e reenviar e-mail"
                                    onclick="return confirm('Gerar novo convite e reenviar para <?= htmlspecialchars(addslashes($c['admin_email']), ENT_QUOTES) ?>?\nO link anterior será invalidado.')">
                                🔄 Reenviar
                            </button>
                        </form>
                        <?php endif; ?>

                    </div>
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
        <p style="font-size:0.8rem; color:#999; margin-top:1rem">
            Total: <?= count($convites) ?> convite(s) — pendentes revogam automaticamente quando expiram.
        </p>
        <?php endif; ?>

        <!-- Legenda de status -->
        <div style="margin-top:1.5rem; padding:12px 16px; background:#f7fafc; border-radius:6px; font-size:0.78rem; color:#718096;">
            <strong>Status:</strong>
            <span class="adm-badge adm-badge-info" style="font-size:0.72rem; margin:0 6px;">Pendente</span> Link válido, aguardando ativação &nbsp;|&nbsp;
            <span class="adm-badge adm-badge-success" style="font-size:0.72rem; margin:0 6px;">Utilizado</span> Onboarding concluído &nbsp;|&nbsp;
            <span class="adm-badge adm-badge-warning" style="font-size:0.72rem; margin:0 6px;">Expirado</span> Prazo vencido &nbsp;|&nbsp;
            <span class="adm-badge adm-badge-danger" style="font-size:0.72rem; margin:0 6px;">Revogado</span> Cancelado manualmente
        </div>
    </div>
</div>
