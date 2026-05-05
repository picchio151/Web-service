<?php
declare(strict_types=1);

namespace MeteoService\Cache;

use Predis\Client as RedisClient;

/**
 * Cache su Redis tramite predis/predis.
 * Attivata impostando CACHE_DRIVER=redis nel file .env.
 */
class RedisCacheDriver implements CacheInterface
{
    private RedisClient $redis;

    public function __construct()
    {
        $this->redis = new RedisClient([
            'scheme'   => 'tcp',
            'host'     => $_ENV['REDIS_HOST']     ?? '127.0.0.1',
            'port'     => (int) ($_ENV['REDIS_PORT'] ?? 6379),
            'password' => $_ENV['REDIS_PASSWORD'] ?? null,
        ]);
    }

    public function get(string $key): ?array
    {
        $raw = $this->redis->get($this->redisKey($key));

        if ($raw === null) {
            return null;
        }

        $decoded = json_decode($raw, true);

        if (!is_array($decoded)) {
            return null;
        }

        // Redis gestisce il TTL: se la chiave esiste non è scaduta
        return [
            'data'      => $decoded['data']       ?? [],
            'timestamp' => $decoded['timestamp']  ?? date('c'),
            'expired'   => false, // Redis rimuove automaticamente le chiavi scadute
        ];
    }

    public function set(string $key, array $data, int $ttl): void
    {
        $payload = json_encode([
            'data'      => $data,
            'timestamp' => date('c'),
        ], JSON_UNESCAPED_UNICODE);

        $this->redis->setex($this->redisKey($key), $ttl, $payload);
    }

    public function has(string $key, int $ttl): bool
    {
        return (bool) $this->redis->exists($this->redisKey($key));
    }

    private function redisKey(string $key): string
    {
        return 'meteo:' . hash('sha256', $key);
    }
}
