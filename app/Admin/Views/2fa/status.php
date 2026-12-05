<?php
/** @var array $user */
/** @var array|null $admin */
/** @var int $codigosRestantes */
$pageTitle = 'Autenticação de Dois Fatores';
$ativo = $admin && $admin['totp_ativado'];
?>

<div class="adm-card" style="max-width: 600px;">
    <div class="adm-card-header">
        <h2>🔐 Autenticação de Dois Fatores (2FA)</h2>
    </div>
    <div class="adm-card-body">

        <?php if (!empty($flash['msg'])): ?>
        <div class="adm-alert adm-alert-<?= htmlspecialchars($flash['type'] ?? 'info', ENT_QUOTES, 'UTF-8') ?>">
            <?= htmlspecialchars($flash['msg'], ENT_QUOTES, 'UTF-8') ?>
        </div>
        <?php endif; ?>

        <div style="display: flex; align-items: center; gap: 1.5rem; padding: 1.5rem; background: <?= $ativo ? '#f0fff4' : '#fff5f5' ?>; border-radius: 10px; border: 1px solid <?= $ativo ? '#9AE6B4' : '#FEB2B2' ?>; margin-bottom: 1.5rem;">
            <span style="font-size: 3rem;"><?= $ativo ? '✅' : '⚠️' ?></span>
            <div>
                <strong style="font-size: 1.1rem; color: <?= $ativo ? '#276749' : '#C53030' ?>">
                    <?= $ativo ? '2FA Ativado' : '2FA Desativado' ?>
                </strong>
                <p style="margin: 0.25rem 0 0; font-size: 0.9rem; color: #555;">
                    <?php if ($ativo): ?>
                        Sua conta está protegida com autenticação de dois fatores via TOTP.
                        <?php if ($codigosRestantes > 0): ?>
                            Você tem <strong><?= $codigosRestantes ?></strong> código(s) de recuperação disponível(is).
                        <?php else: ?>
                            <span style="color:#C53030">Nenhum código de recuperação disponível. Gere novos abaixo.</span>
                        <?php endif; ?>
                    <?php else: ?>
                        Sua conta utiliza apenas senha. Recomendamos ativar o 2FA para maior segurança.
                    <?php endif; ?>
                </p>
            </div>
        </div>

        <?php if ($ativo): ?>
        <!-- 2FA Ativo: opções de gestão -->
        <div style="display: grid; gap: 1rem;">
            <div style="padding: 1rem; border: 1px solid #e2e8f0; border-radius: 8px;">
                <h4 style="margin: 0 0 0.5rem; font-size: 0.95rem;">🔑 Códigos de Recuperação</h4>
                <p style="font-size: 0.85rem; color: #666; margin: 0 0 0.75rem;">
                    Use esses códigos se perder acesso ao aplicativo autenticador.
                    <?= $codigosRestantes <= 2 && $codigosRestantes > 0 ? '<span style="color:#C53030">Atenção: poucos códigos restantes!</span>' : '' ?>
                </p>
                <a href="/admin/2fa/regenerar-codigos" class="adm-btn adm-btn-secondary adm-btn-sm">
                    ↻ Gerar novos códigos de recuperação
                </a>
            </div>

            <div style="padding: 1rem; border: 1px solid #FEB2B2; border-radius: 8px; background: #FFFAFA;">
                <h4 style="margin: 0 0 0.5rem; font-size: 0.95rem; color: #C53030;">🔓 Desativar 2FA</h4>
                <p style="font-size: 0.85rem; color: #666; margin: 0 0 0.75rem;">
                    Desativar o 2FA reduz a segurança da sua conta. Será necessário confirmar sua senha atual e um código TOTP.
                </p>
                <a href="/admin/2fa/desativar" class="adm-btn adm-btn-danger adm-btn-sm">
                    Desativar 2FA
                </a>
            </div>
        </div>

        <?php else: ?>
        <!-- 2FA Inativo: convidar para ativar -->
        <div style="text-align: center; padding: 1rem 0;">
            <p style="color: #555; font-size: 0.9rem; margin-bottom: 1.5rem; line-height: 1.6;">
                Ative o 2FA para proteger sua conta contra acessos não autorizados.<br>
                Você precisará de um aplicativo como Google Authenticator ou Authy.
            </p>
            <a href="/admin/2fa/configurar" class="adm-btn adm-btn-primary adm-btn-lg">
                🔐 Ativar Autenticação de Dois Fatores
            </a>
        </div>
        <?php endif; ?>

        <div style="margin-top: 1.5rem; padding-top: 1rem; border-top: 1px solid #eee; font-size: 0.82rem; color: #999;">
            <strong>Conta:</strong> <?= htmlspecialchars($user['email'] ?? '', ENT_QUOTES, 'UTF-8') ?>
            · <strong>Perfil:</strong> <?= htmlspecialchars($user['perfil'] ?? '', ENT_QUOTES, 'UTF-8') ?>
        </div>
    </div>
</div>
