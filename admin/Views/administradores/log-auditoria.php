<?php
/** @var array $eventos */
/** @var array $user */
$pageTitle = 'Log de Auditoria';
?>

<div class="adm-card">
    <div class="adm-card-header" style="display:flex; justify-content:space-between; align-items:center;">
        <h2>📋 Log de Auditoria Geral</h2>
        <a href="/admin/administradores" class="adm-btn adm-btn-secondary adm-btn-sm">← Administradores</a>
    </div>
    <div class="adm-card-body">

        <?php if (!empty($flash['msg'])): ?>
        <div class="adm-alert adm-alert-<?= htmlspecialchars($flash['type'] ?? 'info', ENT_QUOTES, 'UTF-8') ?>">
            <?= htmlspecialchars($flash['msg'], ENT_QUOTES, 'UTF-8') ?>
        </div>
        <?php endif; ?>

        <?php if (empty($eventos)): ?>
        <p style="text-align:center; color:#888; padding:2rem">Nenhum evento registrado.</p>
        <?php else: ?>
        <div style="overflow-x:auto">
        <table class="adm-table">
            <thead>
                <tr>
                    <th>Data/Hora</th>
                    <th>Admin</th>
                    <th>Perfil</th>
                    <th>Ação</th>
                    <th>Recurso</th>
                    <th>IP</th>
                    <th>Detalhes</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($eventos as $ev): ?>
            <tr>
                <td style="font-size:0.83rem; white-space:nowrap">
                    <?= date('d/m/Y H:i:s', strtotime($ev['criado_em'])) ?>
                </td>
                <td style="font-size:0.85rem">
                    <?= htmlspecialchars($ev['admin_nome'] ?? '-', ENT_QUOTES, 'UTF-8') ?>
                    <?php if ($ev['admin_email']): ?>
                    <br><small style="color:#718096"><?= htmlspecialchars($ev['admin_email'], ENT_QUOTES, 'UTF-8') ?></small>
                    <?php endif; ?>
                </td>
                <td style="font-size:0.82rem">
                    <?php if ($ev['admin_perfil'] === 'SUPER_ADMIN'): ?>
                    <span class="adm-badge adm-badge-purple">SUPER ADMIN</span>
                    <?php elseif ($ev['admin_perfil']): ?>
                    <span class="adm-badge adm-badge-blue">ADMIN</span>
                    <?php else: ?>-<?php endif; ?>
                </td>
                <td style="font-family:monospace; font-size:0.82rem">
                    <?= htmlspecialchars($ev['acao'], ENT_QUOTES, 'UTF-8') ?>
                </td>
                <td style="font-size:0.82rem; color:#718096">
                    <?= htmlspecialchars($ev['recurso'] ?? '-', ENT_QUOTES, 'UTF-8') ?>
                </td>
                <td style="font-family:monospace; font-size:0.82rem">
                    <?= htmlspecialchars($ev['ip'], ENT_QUOTES, 'UTF-8') ?>
                </td>
                <td style="font-size:0.75rem; color:#888; max-width:180px; overflow:hidden">
                    <?php if ($ev['detalhes']): ?>
                    <span title="<?= htmlspecialchars($ev['detalhes'], ENT_QUOTES, 'UTF-8') ?>">
                        <?= htmlspecialchars(substr($ev['detalhes'], 0, 60), ENT_QUOTES, 'UTF-8') ?>
                        <?= strlen($ev['detalhes']) > 60 ? '...' : '' ?>
                    </span>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
        <p style="font-size:0.8rem; color:#999; margin-top:1rem">Exibindo os últimos <?= count($eventos) ?> eventos.</p>
        <?php endif; ?>
    </div>
</div>
