<?php
namespace App\Core;

/**
 * TOTP (Time-based One-Time Password) — RFC 6238 / RFC 4226
 *
 * Implementação pura em PHP, sem dependências externas.
 * Compatível com Google Authenticator, Microsoft Authenticator, Authy.
 *
 * Algoritmo:
 *   1. Decodifica o segredo Base32
 *   2. Calcula T = floor(unix_timestamp / 30)
 *   3. Gera HMAC-SHA1(key, T) com T como contador de 8 bytes big-endian
 *   4. Trunca dinamicamente para 6 dígitos decimais
 *
 * Segurança:
 *   - Janela de ±1 passo (±30s) para tolerar dessincronização de relógio
 *   - hash_equals para comparação resistente a timing attacks
 *   - Segredos gerados com random_bytes (CSPRNG)
 */
class Totp
{
    private const BASE32_CHARS = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    private const DIGITS       = 6;
    private const PERIOD       = 30;  // segundos por passo

    // ── Geração de segredo ────────────────────────────────────────

    /**
     * Gera um segredo TOTP aleatório seguro (160 bits / 20 bytes → 32 chars Base32).
     */
    public static function generateSecret(): string
    {
        return self::base32Encode(random_bytes(20));
    }

    // ── Geração de código ─────────────────────────────────────────

    /**
     * Calcula o código TOTP de 6 dígitos para um dado segredo e timestamp.
     */
    public static function getCode(string $secret, ?int $timestamp = null): string
    {
        $timestamp ??= time();
        $T = (int) floor($timestamp / self::PERIOD);

        $key  = self::base32Decode($secret);
        // T como 8 bytes big-endian (RFC 4226 §5)
        $msg  = pack('N', 0) . pack('N', $T);
        $hash = hash_hmac('sha1', $msg, $key, true);

        // Truncagem dinâmica (RFC 4226 §5.4)
        $offset = ord($hash[19]) & 0x0F;
        $code   = (
            ((ord($hash[$offset])     & 0x7F) << 24) |
            ((ord($hash[$offset + 1]) & 0xFF) << 16) |
            ((ord($hash[$offset + 2]) & 0xFF) << 8)  |
            ( ord($hash[$offset + 3]) & 0xFF)
        ) % (10 ** self::DIGITS);

        return str_pad((string) $code, self::DIGITS, '0', STR_PAD_LEFT);
    }

    // ── Verificação de código ─────────────────────────────────────

    /**
     * Verifica se um código TOTP é válido para o segredo fornecido.
     *
     * @param  string $secret    Segredo Base32 (não criptografado)
     * @param  string $code      Código de 6 dígitos informado pelo usuário
     * @param  int    $window    Passos de tolerância para dessincronização (padrão: 1 = ±30s)
     * @param  int|null $timestamp Timestamp de referência (null = agora)
     */
    public static function verify(string $secret, string $code, int $window = 1, ?int $timestamp = null): bool
    {
        if (!preg_match('/^\d{6}$/', $code)) {
            return false;
        }

        $timestamp ??= time();

        for ($i = -$window; $i <= $window; $i++) {
            $t = $timestamp + ($i * self::PERIOD);
            if (hash_equals(self::getCode($secret, $t), $code)) {
                return true;
            }
        }

        return false;
    }

    // ── URI para QR Code ──────────────────────────────────────────

    /**
     * Gera a URI otpauth:// usada para criar o QR Code.
     *
     * @param  string $issuer  Nome da aplicação (ex: "Iraná Natural")
     * @param  string $account E-mail ou identificador do usuário
     * @param  string $secret  Segredo Base32 (não criptografado)
     */
    public static function getUri(string $issuer, string $account, string $secret): string
    {
        $label  = rawurlencode($issuer . ':' . $account);
        $params = http_build_query([
            'secret'    => strtoupper($secret),
            'issuer'    => $issuer,
            'algorithm' => 'SHA1',
            'digits'    => self::DIGITS,
            'period'    => self::PERIOD,
        ]);

        return "otpauth://totp/{$label}?{$params}";
    }

    // ── Base32 ────────────────────────────────────────────────────

    /**
     * Codifica bytes em Base32 (RFC 4648).
     */
    public static function base32Encode(string $data): string
    {
        $binary = '';
        for ($i = 0, $len = strlen($data); $i < $len; $i++) {
            $binary .= str_pad(decbin(ord($data[$i])), 8, '0', STR_PAD_LEFT);
        }

        // Padding para múltiplo de 5
        $remainder = strlen($binary) % 5;
        if ($remainder) {
            $binary .= str_repeat('0', 5 - $remainder);
        }

        $result = '';
        for ($i = 0, $len = strlen($binary); $i < $len; $i += 5) {
            $result .= self::BASE32_CHARS[bindec(substr($binary, $i, 5))];
        }

        // Padding para múltiplo de 8
        while (strlen($result) % 8 !== 0) {
            $result .= '=';
        }

        return $result;
    }

    /**
     * Decodifica uma string Base32 para bytes.
     *
     * @throws \InvalidArgumentException Se o caractere não é Base32 válido
     */
    public static function base32Decode(string $data): string
    {
        $data   = strtoupper(rtrim($data, '='));
        $binary = '';

        for ($i = 0, $len = strlen($data); $i < $len; $i++) {
            $pos = strpos(self::BASE32_CHARS, $data[$i]);
            if ($pos === false) {
                throw new \InvalidArgumentException("Caractere Base32 inválido: {$data[$i]}");
            }
            $binary .= str_pad(decbin($pos), 5, '0', STR_PAD_LEFT);
        }

        // Truncar para fronteira de byte
        $byteCount = (int) floor(strlen($binary) / 8);
        $result    = '';
        for ($i = 0; $i < $byteCount; $i++) {
            $result .= chr(bindec(substr($binary, $i * 8, 8)));
        }

        return $result;
    }
}
