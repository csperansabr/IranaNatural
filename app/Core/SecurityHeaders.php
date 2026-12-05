<?php
namespace App\Core;

/**
 * Emits HTTP security response headers.
 *
 * Call send() (public site) or sendAdmin() (painel admin) before any output,
 * right after Session::start() in each front controller.
 *
 * Why headers here and not .htaccess only?
 * - PHP headers override / complement Apache headers reliably.
 * - Works even when mod_headers is disabled on shared hosting.
 * - Allows environment-aware logic (e.g. HSTS only on HTTPS).
 *
 * CSP policy rationale:
 * - unsafe-inline for scripts/styles: project uses inline PHP templates;
 *   a nonce-based CSP would require view-layer refactoring (future TODO).
 * - Google Fonts (fonts.googleapis.com / fonts.gstatic.com): used for typography.
 * - InfinitePay checkout frame (public only): payment redirect target.
 * - form-action 'self': prevents form hijacking via injected <base> or action attr.
 * - object-src 'none': eliminates Flash/plugin attack surface.
 */
class SecurityHeaders
{
    // ── Public site ───────────────────────────────────────────────

    public static function send(): void
    {
        self::common();

        $csp = implode('; ', [
            "default-src 'self'",
            "script-src 'self' 'unsafe-inline'",
            "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com",
            "font-src 'self' data: https://fonts.gstatic.com",
            "img-src 'self' data: blob:",
            "connect-src 'self' https://viacep.com.br",
            // InfinitePay checkout is a redirect, not embedded — no frame needed.
            // If an iframe is ever added, add: "frame-src https://checkout.infinitepay.io"
            "frame-src 'none'",
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self' https://checkout.infinitepay.io",
            "upgrade-insecure-requests",
        ]);
        header("Content-Security-Policy: $csp");
    }

    // ── Admin panel ───────────────────────────────────────────────

    public static function sendAdmin(): void
    {
        self::common();

        // cdn.jsdelivr.net: usado para chart.js (dashboard) e qrcode.js (setup 2FA)
        // unsafe-inline para scripts: projeto usa templates PHP inline; refatoração
        // para nonces é trabalho futuro documentado em PROJETO.md.
        $csp = implode('; ', [
            "default-src 'self'",
            "script-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net",
            "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com",
            "font-src 'self' data: https://fonts.gstatic.com",
            "img-src 'self' data: blob:",
            "connect-src 'self' https://viacep.com.br",
            "frame-src 'none'",
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            "upgrade-insecure-requests",
        ]);
        header("Content-Security-Policy: $csp");
    }

    // ── Shared headers ────────────────────────────────────────────

    private static function common(): void
    {
        // Never reveal PHP version or server software in responses
        header_remove('X-Powered-By');
        @ini_set('expose_php', '0');

        // Prevent MIME-type sniffing attacks (drive-by downloads)
        header('X-Content-Type-Options: nosniff');

        // Deny framing from foreign origins (clickjacking)
        header('X-Frame-Options: SAMEORIGIN');

        // Referrer: send origin only for cross-origin requests
        header('Referrer-Policy: strict-origin-when-cross-origin');

        // Restrict browser feature APIs
        header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=()');

        // HSTS: only activate when the connection is actually HTTPS
        // max-age=31536000 (1 year) per HSTS preload requirements
        if (self::isHttps()) {
            header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
        }
    }

    private static function isHttps(): bool
    {
        return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443)
            || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
    }
}
