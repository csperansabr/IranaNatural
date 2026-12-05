<?php
namespace App\Core;

/**
 * Criptografia simétrica AES-256-GCM para segredos sensíveis.
 *
 * Usado para cifrar os segredos TOTP antes de armazená-los no banco de dados.
 * AES-256-GCM oferece confidencialidade + autenticidade (AEAD).
 *
 * Formato do ciphertext armazenado:
 *   base64( IV[12] || TAG[16] || CIPHERTEXT )
 *
 * Requisito: TOTP_ENCRYPTION_KEY no .env com 64 caracteres hex (32 bytes).
 * Gerar: php -r "echo bin2hex(random_bytes(32)) . PHP_EOL;"
 */
class Crypto
{
    private const CIPHER     = 'aes-256-gcm';
    private const IV_LEN     = 12;   // 96 bits — ideal para GCM (NIST SP 800-38D)
    private const TAG_LEN    = 16;   // 128 bits — máxima segurança GCM
    private const KEY_BYTES  = 32;   // AES-256

    // ── Operações de cifra ────────────────────────────────────────

    /**
     * Cifra um texto simples com AES-256-GCM.
     *
     * @throws \RuntimeException Se a criptografia falhar
     */
    public static function encrypt(string $plaintext): string
    {
        $key = self::getKey();
        $iv  = random_bytes(self::IV_LEN);
        $tag = '';

        $ciphertext = openssl_encrypt(
            $plaintext,
            self::CIPHER,
            $key,
            OPENSSL_RAW_DATA,
            $iv,
            $tag,
            '',
            self::TAG_LEN
        );

        if ($ciphertext === false) {
            throw new \RuntimeException('Falha na criptografia (openssl_encrypt retornou false)');
        }

        // Concatenar IV + TAG + CIPHERTEXT e codificar em Base64
        return base64_encode($iv . $tag . $ciphertext);
    }

    /**
     * Decifra um texto cifrado com AES-256-GCM.
     *
     * @throws \RuntimeException Se a autenticação ou decriptação falhar
     */
    public static function decrypt(string $encoded): string
    {
        $key = self::getKey();
        $raw = base64_decode($encoded, true);

        if ($raw === false || strlen($raw) < self::IV_LEN + self::TAG_LEN + 1) {
            throw new \RuntimeException('Dado cifrado inválido ou corrompido');
        }

        $iv         = substr($raw, 0, self::IV_LEN);
        $tag        = substr($raw, self::IV_LEN, self::TAG_LEN);
        $ciphertext = substr($raw, self::IV_LEN + self::TAG_LEN);

        $plaintext = openssl_decrypt(
            $ciphertext,
            self::CIPHER,
            $key,
            OPENSSL_RAW_DATA,
            $iv,
            $tag
        );

        if ($plaintext === false) {
            // Falha na autenticação GCM = dado adulterado ou chave incorreta
            throw new \RuntimeException('Falha na autenticação do dado cifrado (GCM tag mismatch)');
        }

        return $plaintext;
    }

    // ── Utilitários ───────────────────────────────────────────────

    /**
     * Retorna a chave AES como bytes binários a partir do .env.
     *
     * @throws \RuntimeException Se a chave não estiver configurada ou tiver tamanho incorreto
     */
    public static function getKey(): string
    {
        $hex = env('TOTP_ENCRYPTION_KEY', '');

        if (empty($hex)) {
            throw new \RuntimeException(
                'TOTP_ENCRYPTION_KEY não configurada no .env. ' .
                'Gere com: php -r "echo bin2hex(random_bytes(32));"'
            );
        }

        $key = hex2bin($hex);

        if ($key === false || strlen($key) !== self::KEY_BYTES) {
            throw new \RuntimeException(
                'TOTP_ENCRYPTION_KEY deve ter exatamente 64 caracteres hexadecimais (32 bytes)'
            );
        }

        return $key;
    }

    /**
     * Gera uma nova chave AES-256 e retorna como string hex (64 chars).
     * Utilitário para configuração inicial.
     */
    public static function generateKey(): string
    {
        return bin2hex(random_bytes(self::KEY_BYTES));
    }

    /**
     * Verifica se o ambiente está configurado para criptografia.
     */
    public static function isConfigured(): bool
    {
        try {
            self::getKey();
            return true;
        } catch (\RuntimeException) {
            return false;
        }
    }
}
