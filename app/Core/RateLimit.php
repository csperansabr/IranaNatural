<?php
namespace App\Core;

/**
 * File-based sliding-window rate limiter.
 *
 * Designed for shared hosting (HostGator) — no Redis or APCu required.
 * Uses the same file-locking strategy as WebhookGuard.
 *
 * Usage:
 *   if (!RateLimit::allow('admin_login', $ip, 5, 900)) {
 *       // too many attempts — reject
 *   }
 *   RateLimit::hit('admin_login', $ip, 900);
 */
class RateLimit
{
    /**
     * Check if the identifier is within the allowed limit.
     * Does NOT record the attempt — call hit() separately after verifying the attempt.
     *
     * @param string $bucket        Logical name (e.g. 'admin_login', 'client_recovery')
     * @param string $identifier    IP address or hash(IP+email)
     * @param int    $maxAttempts   Max allowed attempts in the window
     * @param int    $windowSeconds Rolling window size in seconds
     */
    public static function allow(
        string $bucket,
        string $identifier,
        int    $maxAttempts,
        int    $windowSeconds
    ): bool {
        $timestamps = self::read($bucket, $identifier);
        $cutoff     = time() - $windowSeconds;
        $recent     = count(array_filter($timestamps, fn(int $ts) => $ts > $cutoff));
        return $recent < $maxAttempts;
    }

    /**
     * Record one attempt for this bucket+identifier.
     * Prunes timestamps older than $windowSeconds.
     */
    public static function hit(
        string $bucket,
        string $identifier,
        int    $windowSeconds
    ): void {
        $now        = time();
        $cutoff     = $now - $windowSeconds;
        $timestamps = self::read($bucket, $identifier);
        $timestamps = array_values(array_filter($timestamps, fn(int $ts) => $ts > $cutoff));
        $timestamps[] = $now;
        self::write($bucket, $identifier, $timestamps);
    }

    /**
     * Count remaining attempts within the window.
     */
    public static function remaining(
        string $bucket,
        string $identifier,
        int    $maxAttempts,
        int    $windowSeconds
    ): int {
        $timestamps = self::read($bucket, $identifier);
        $cutoff     = time() - $windowSeconds;
        $recent     = count(array_filter($timestamps, fn(int $ts) => $ts > $cutoff));
        return max(0, $maxAttempts - $recent);
    }

    /**
     * Seconds until the oldest attempt in the window expires.
     * Returns 0 if the bucket is not rate-limited.
     */
    public static function retryAfter(
        string $bucket,
        string $identifier,
        int    $maxAttempts,
        int    $windowSeconds
    ): int {
        $timestamps = self::read($bucket, $identifier);
        $cutoff     = time() - $windowSeconds;
        $recent     = array_values(array_filter($timestamps, fn(int $ts) => $ts > $cutoff));

        if (count($recent) < $maxAttempts) {
            return 0;
        }

        sort($recent);
        $oldest = $recent[0];
        return max(0, ($oldest + $windowSeconds) - time());
    }

    /**
     * Clear all recorded attempts for a bucket+identifier (e.g. after successful login).
     */
    public static function reset(string $bucket, string $identifier): void
    {
        $path = self::path($bucket, $identifier);
        if (is_file($path)) {
            @unlink($path);
        }
    }

    // ── Internal helpers ──────────────────────────────────────────

    private static function read(string $bucket, string $identifier): array
    {
        $path = self::path($bucket, $identifier);
        if (!is_file($path)) {
            return [];
        }
        $raw = @file_get_contents($path);
        return is_string($raw) ? (json_decode($raw, true) ?? []) : [];
    }

    private static function write(string $bucket, string $identifier, array $timestamps): void
    {
        @file_put_contents(self::path($bucket, $identifier), json_encode($timestamps), LOCK_EX);
    }

    private static function path(string $bucket, string $identifier): string
    {
        // Hash both bucket and identifier so no PII reaches the filesystem
        $key = hash('sha256', $bucket . ':' . $identifier);
        return sys_get_temp_dir() . '/rl_' . $key . '.dat';
    }
}
