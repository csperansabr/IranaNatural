<?php
/** @var array $admin */
/** @var array $historico */
/** @var array $eventos */
/** @var array $user */
$pageTitle = 'Auditoria — ' . $admin['nome'];

$tipoLabels = [
    'login_ok'             => ['label' => 'Login OK',        'cls' => 'success'],
    'login_fail_senha'     => ['label' => 'Senha errada',    'cls' => 'danger'],
    'login_fail_inativo'   => ['label' => 'Conta inativa',   'cls' => 'danger'],
    'login_fail_bloqueado' => ['label' => 'Conta bloqueada', 'cls' => 'warning'],
    'totp_ok'              => ['label' => '2FA OK',           'cls' => 'success'],
    'totp_fail'            => ['label' => '2FA Falhou',       'cls' => 'danger'],
    'recuperacao_ok'       => ['label' => 'Recuperação OK',  'cls' => 'warning'],
    'recuperacao_fail'     => ['label' => 'Recuperação Fail','cls' => 'danger'],
    'logout'               => ['label' => 'Logout',           'cls' => 'info'],
    'bloqueio_automatico'  => ['label' => 'Bloqueado auto',  'cls' => 'danger'],
    'sessao_expirada'      => ['label' => 'Sessão expirada', 'cls' => 'warning'],
];
?>

<div style="display: grid; gap: 1.5rem;">

    <!-- Info do admin -->
    <div class="adm-card">
        <div class="adm-card-header" style="display:flex; justify-content:space-between; align-items:center;">
            <div>
                <h2>📋 Auditoria — <?= htmlspecialchars($admin['nome'], ENT_QUOTES, 'UTF-8') ?></h2>
                <p style="color:#666; font-size:0.85rem; margin:0"><?= htmlspecialchars($admin['email'], ENT_QUOTES, 'UTF-8') ?></p>
            </div>
            <a href="/admin/administradores" class="adm-btn adm-btn-secondary adm-btn-sm">← Voltar</a>
        </div>
        <div class="adm-card-body">
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 1rem;">
                <div style="text-align:center; padding:1rem; background:#f8f9fa; border-radius:8px">
                    <div style="font-size:1.5rem"><?= $admin['perfil'] === 'SUPER_ADMIN' ? '⭐' : '👤' ?></div>
                    <div style="font-size:0.75rem; color:#888; margin-top:0.25rem">Perfil</div>
                    <strong><?= htmlspecialchars($admin['perfil'], ENT_QUOTES, 'UTF-8') ?></strong>
                </div>
                <div style="text-align:center; padding:1rem; background:#f8f9fa; border-radius:8px">
                    <div style="font-size:1.5rem"><?= $admin['totp_ativado'] ? '🔐' : '🔓' ?></div>
                    <div style="font-size:0.75rem; color:#888; margin-top:0.25rem">2FA</div>
                    <strong><?= $admin['totp_ativado'] ? 'Ativo' : 'Inativo' ?></strong>
                </div>
                <div style="text-align:center; padding:1rem; background:#f8f9fa; border-radius:8px">
                    <div style="font-size:1.5rem"><?= $admin['ativo'] ? '✅' : '❌' ?></div>
                    <div style="font-size:0.75rem; color:#888; margin-top:0.25rem">Status</div>
                    <strong><?= $admin['ativo'] ? 'Ativo' : 'Inativo' ?></strong>
                </div>
                <div style="text-align:center; padding:1rem; background:#f8f9fa; border-radius:8px">
                    <div style="font-size:1.5rem">🕐</div>
                    <div style="font-size:0.75rem; color:#888; margin-top:0.25rem">Último acesso</div>
                    <strong style="font-size:0.8rem"><?= $admin['ultimo_acesso_em'] ? date('d/m/Y H:i', strtotime($admin['ultimo_acesso_em'])) : 'Nunca' ?></strong>
                </div>
            </div>
        </div>
    </div>

    <!-- Histórico de autenticações -->
    <div class="adm-card">
        <div class="adm-card-header">
            <h3>🔑 Histórico de Autenticações (últimas 50 tentativas)</h3>
        </div>
        <div class="adm-card-body" style="overflow-x:auto">
            <?php if (empty($historico)): ?>
            <p style="color:#888; text-align:center">Nenhum registro de autenticação.</p>
            <?php else: ?>
            <table class="adm-table">
                <thead>
                    <tr><th>Data/Hora</th><th>Tipo</th><th>IP</th><th>User-Agent</th></tr>
                </thead>
                <tbody>
                <?php foreach ($historico as $h):
                    $info = $tipoLabels[$h['tipo']] ?? ['label' => $h['tipo'], 'cls' => 'secondary'];
                ?>
                <tr>
                    <td style="font-size:0.83rem; white-space:nowrap">
                        <?= date('d/m/Y H:i:s', strtotime($h['criado_em'])) ?>
                    </td>
                    <td><span class="adm-badge adm-badge-<?= $info['cls'] ?>"><?= $info['label'] ?></span></td>
                    <td style="font-family:monospace; font-size:0.82rem"><?= htmlspecialchars($h['ip'], ENT_QUOTES, 'UTF-8') ?></td>
                    <td style="font-size:0.75rem; color:#888; max-width:200px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap" title="<?= htmlspecialchars($h['user_agent'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                        <?= htmlspecialchars(substr($h['user_agent'] ?? '', 0, 60), ENT_QUOTES, 'UTF-8') ?>
                    </td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php endif; ?>
        </div>
    </div>

    <!-- Log de auditoria de ações -->
    <div class="adm-card">
        <div class="adm-card-header">
            <h3>📝 Log de Ações Administrativas (últimas 30)</h3>
        </div>
        <div class="adm-card-body" style="overflow-x:auto">
            <?php if (empty($eventos)): ?>
            <p style="color:#888; text-align:center">Nenhum evento registrado.</p>
            <?php else: ?>
            <table class="adm-table">
                <thead>
                    <tr><th>Data/Hora</th><th>Ação</th><th>Recurso</th><th>IP</th><th>Detalhes</th></tr>
                </thead>
                <tbody>
                <?php foreach ($eventos as $ev): ?>
                <tr>
                    <td style="font-size:0.83rem; white-space:nowrap"><?= date('d/m/Y H:i:s', strtotime($ev['criado_em'])) ?></td>
                    <td style="font-family:monospace; font-size:0.82rem"><?= htmlspecialchars($ev['acao'], ENT_QUOTES, 'UTF-8') ?></td>
                    <td style="font-size:0.82rem; color:#718096"><?= htmlspecialchars($ev['recurso'] ?? '-', ENT_QUOTES, 'UTF-8') ?></td>
                    <td style="font-family:monospace; font-size:0.82rem"><?= htmlspecialchars($ev['ip'], ENT_QUOTES, 'UTF-8') ?></td>
                    <td style="font-size:0.78rem; color:#888; max-width:200px">
                        <?php if ($ev['detalhes']): ?>
                        <code style="font-size:0.75rem"><?= htmlspecialchars(substr($ev['detalhes'], 0, 80), ENT_QUOTES, 'UTF-8') ?></code>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php endif; ?>
        </div>
    </div>

</div>
