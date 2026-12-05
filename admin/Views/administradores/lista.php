<?php
/** @var array $administradores */
/** @var array $user */
$pageTitle = 'Administradores';
?>

<div class="adm-card">
    <div class="adm-card-header" style="display:flex; justify-content:space-between; align-items:center;">
        <div>
            <h2>👥 Administradores</h2>
            <p style="color:#666; font-size:0.85rem; margin:0">Gerencie usuários com acesso ao painel — exclusivo para Super Administradores.</p>
        </div>
        <div style="display:flex; gap:0.75rem;">
            <a href="/admin/administradores/auditoria" class="adm-btn adm-btn-secondary adm-btn-sm">📋 Log de Auditoria</a>
            <a href="/admin/administradores/novo" class="adm-btn adm-btn-primary adm-btn-sm">+ Novo Administrador</a>
        </div>
    </div>
    <div class="adm-card-body">

        <?php if (!empty($flash['msg'])): ?>
        <div class="adm-alert adm-alert-<?= htmlspecialchars($flash['type'] ?? 'info', ENT_QUOTES, 'UTF-8') ?>">
            <?= htmlspecialchars($flash['msg'], ENT_QUOTES, 'UTF-8') ?>
        </div>
        <?php endif; ?>

        <?php if (empty($administradores)): ?>
        <p style="text-align:center; color:#888; padding:2rem">Nenhum administrador encontrado.</p>
        <?php else: ?>
        <div style="overflow-x:auto">
        <table class="adm-table">
            <thead>
                <tr>
                    <th>Nome / E-mail</th>
                    <th>Perfil</th>
                    <th>2FA</th>
                    <th>Status</th>
                    <th>Ativação</th>
                    <th>Último Acesso</th>
                    <th>Ações</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($administradores as $admin): ?>
            <?php
                $ehVoce      = (int) $admin['id'] === (int) $user['id'];
                $estaBloq    = $admin['bloqueado_ate'] && strtotime($admin['bloqueado_ate']) > time();
                $statusCls   = $admin['ativo'] ? ($estaBloq ? 'warning' : 'success') : 'danger';
                $statusLabel = $admin['ativo'] ? ($estaBloq ? 'Bloqueada' : 'Ativa') : 'Inativa';
            ?>
            <tr>
                <td>
                    <strong><?= htmlspecialchars($admin['nome'], ENT_QUOTES, 'UTF-8') ?></strong>
                    <?php if ($ehVoce): ?><span style="font-size:0.72rem; background:#2C5F2E; color:white; padding:1px 5px; border-radius:3px; margin-left:5px">Você</span><?php endif; ?>
                    <br>
                    <small style="color:#718096"><?= htmlspecialchars($admin['email'], ENT_QUOTES, 'UTF-8') ?></small>
                </td>
                <td>
                    <?php if ($admin['perfil'] === 'SUPER_ADMIN'): ?>
                    <span class="adm-badge adm-badge-purple">SUPER ADMIN</span>
                    <?php else: ?>
                    <span class="adm-badge adm-badge-blue">ADMIN</span>
                    <?php endif; ?>
                </td>
                <td>
                    <?php if ($admin['totp_ativado']): ?>
                    <span title="2FA ativo" style="color:#276749; font-size:1.2rem">🔐</span>
                    <?php else: ?>
                    <span title="2FA inativo" style="color:#C53030; font-size:1.2rem">🔓</span>
                    <?php endif; ?>
                </td>
                <td><span class="adm-badge adm-badge-<?= $statusCls ?>"><?= $statusLabel ?></span></td>
                <td>
                    <?php if ($admin['conta_ativada']): ?>
                    <span title="Conta ativada" style="color:#276749; font-size:1.1rem">✅</span>
                    <?php else: ?>
                    <span class="adm-badge adm-badge-warning" title="Aguardando onboarding">Pendente</span>
                    <?php endif; ?>
                </td>
                <td style="font-size:0.85rem; color:#718096">
                    <?php if ($admin['ultimo_acesso_em']): ?>
                        <?= date('d/m/Y H:i', strtotime($admin['ultimo_acesso_em'])) ?>
                        <br><small><?= htmlspecialchars($admin['ultimo_ip'] ?? '', ENT_QUOTES, 'UTF-8') ?></small>
                    <?php else: ?>
                        <span style="color:#ccc">Nunca</span>
                    <?php endif; ?>
                </td>
                <td>
                    <div style="display:flex; gap:0.4rem; flex-wrap:wrap">
                        <a href="/admin/administradores/<?= $admin['id'] ?>/editar"
                           class="adm-btn adm-btn-secondary adm-btn-xs" title="Editar">✏️</a>

                        <a href="/admin/administradores/<?= $admin['id'] ?>/historico"
                           class="adm-btn adm-btn-secondary adm-btn-xs" title="Histórico">📋</a>

                        <?php if ($estaBloq): ?>
                        <form method="POST" action="/admin/administradores/<?= $admin['id'] ?>/desbloquear" style="display:inline">
                            <input type="hidden" name="_csrf" value="<?= \App\Core\Session::csrfToken() ?>">
                            <button class="adm-btn adm-btn-warning adm-btn-xs" title="Desbloquear" onclick="return confirm('Desbloquear este administrador?')">🔓</button>
                        </form>
                        <?php endif; ?>

                        <?php if (!$ehVoce): ?>
                            <?php if ($admin['ativo']): ?>
                            <form method="POST" action="/admin/administradores/<?= $admin['id'] ?>/desativar" style="display:inline">
                                <input type="hidden" name="_csrf" value="<?= \App\Core\Session::csrfToken() ?>">
                                <button class="adm-btn adm-btn-danger adm-btn-xs" title="Desativar" onclick="return confirm('Desativar a conta de <?= htmlspecialchars(addslashes($admin['nome']), ENT_QUOTES) ?>?')">✕</button>
                            </form>
                            <?php else: ?>
                            <form method="POST" action="/admin/administradores/<?= $admin['id'] ?>/ativar" style="display:inline">
                                <input type="hidden" name="_csrf" value="<?= \App\Core\Session::csrfToken() ?>">
                                <button class="adm-btn adm-btn-success adm-btn-xs" title="Ativar" onclick="return confirm('Ativar a conta de <?= htmlspecialchars(addslashes($admin['nome']), ENT_QUOTES) ?>?')">✓</button>
                            </form>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
        <?php endif; ?>

        <p style="font-size:0.8rem; color:#999; margin-top:1rem">
            Total: <?= count($administradores) ?> administrador(es)
        </p>
    </div>
</div>
