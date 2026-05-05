<?php
declare(strict_types=1);

namespace MeteoService\Cache;

/**
 * Cache su file system.
 * Ogni entry è un file JSON con i dati e il timestamp di creazione.
 */
class FileCacheDriver implements CacheInterface
{
    private string $dir;

    public function __construct()
    {
        $base = __DIR__ . '/../../' . ($_ENV['CACHE_DIR'] ?? 'cache');
        $this->dir = rtrim($base, '/') . '/data';

        if (!is_dir($this->dir)) {
            mkdir($this->dir, 0755, true);
        }
    }

    public function get(string $key): ?array
    {
        $file = $this->path($key);

        if (!file_exists($file)) {
            return null;
        }

        $raw     = file_get_contents($file);
        $decoded = $raw !== false ? json_decode($raw, true) : null;

        if (!is_array($decoded)) {
            return null;
        }

        $age     = time() - ($decoded['created_at'] ?? 0);
        $expired = $age > ($decoded['ttl'] ?? 0);

        return [
            'data'      => $decoded['data'] ?? [],
            'timestamp' => date('c', $decoded['created_at'] ?? time()),
            'expired'   => $expired,
        ];
    }

    public function set(string $key, array $data, int $ttl): void
    {
        $payload = [
            'created_at' => time(),
            'ttl'        => $ttl,
            'data'       => $data,
        ];

        file_put_contents(
            $this->path($key),
            json_encode($payload, JSON_UNESCAPED_UNICODE),
            LOCK_EX
        );
    }

    public function has(string $key, int $ttl): bool
    {
        $file = $this->path($key);

        if (!file_exists($file)) {
            return false;
        }

        $raw     = file_get_contents($file);
        $decoded = $raw !== false ? json_decode($raw, true) : null;

        if (!is_array($decoded)) {
            return false;
        }

        $age = time() - ($decoded['created_at'] ?? 0);
        return $age <= $ttl;
    }

    private function path(string $key): string
    {
        return $this->dir . '/' . hash('sha256', $key) . '.json';
    }
}
