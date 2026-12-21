<?php
declare(strict_types=1);

namespace Pixora;

final class RateLimiter
{
    public static function tooMany(string $bucket, int $limit): bool
    {
        $row = Database::fetch('SELECT hits, reset_at FROM rate_limits WHERE bucket = ?', [$bucket]);
        if (!$row) {
            return false;
        }
        $now = time();
        if ((int) $row['reset_at'] <= $now) {
            Database::run('DELETE FROM rate_limits WHERE bucket = ? AND reset_at <= ?', [$bucket, $now]);
            return false;
        }
        return (int) $row['hits'] >= $limit;
    }

    public static function hit(string $bucket, int $windowSeconds): void
    {
        $now = time();
        Database::transaction(static function () use ($bucket, $now, $windowSeconds): void {
            $row = Database::fetch('SELECT hits, reset_at FROM rate_limits WHERE bucket = ?', [$bucket]);
            if (!$row || (int) $row['reset_at'] <= $now) {
                Database::run(
                    'INSERT INTO rate_limits (bucket, hits, reset_at) VALUES (?, 1, ?)
                     ON CONFLICT(bucket) DO UPDATE SET hits = 1, reset_at = excluded.reset_at',
                    [$bucket, $now + $windowSeconds]
                );
            } else {
                Database::run('UPDATE rate_limits SET hits = hits + 1 WHERE bucket = ?', [$bucket]);
            }
        });
    }

    public static function clear(string $bucket): void
    {
        Database::run('DELETE FROM rate_limits WHERE bucket = ?', [$bucket]);
    }

    public static function retryAfter(string $bucket): int
    {
        $reset = (int) Database::value('SELECT reset_at FROM rate_limits WHERE bucket = ?', [$bucket]);
        return max(0, $reset - time());
    }
}
