<?php
declare(strict_types=1);

namespace MeteoService\Middleware;

use MeteoService\Exception\RateLimitException;

/**
 * Rate limit: massimo N richieste al minuto per API key.
 * Implementato su file system (window scorrevole di 60 secondi).
 */
class RateLimitMiddleware
{
    private const WINDOW = 60; // secondi

    /**
     * @throws RateLimitException
     */
    public static function check(): void
    {
        $limit  = (int) ($_ENV['RATE_LIMIT'] ?? 100);
        $apiKey = $_SERVER['METEO_API_KEY'] ?? 'unknown';
        $dir    = __DIR__ . '/../../' . ($_ENV['CACHE_DIR'] ?? 'cache') . '/ratelimit';

        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        $file = $dir . '/' . hash('sha256', $apiKey) . '.json';
        $now  = time();

        // Carica finestra corrente
        $window = [];
        if (file_exists($file)) {
            $raw = file_get_contents($file);
            $window = $raw !== false ? (json_decode($raw, true) ?? []) : [];
        }

        // Rimuove i timestamp fuori dalla finestra di 60 s
        $window = array_values(array_filter($window, fn(int $ts) => $ts > $now - self::WINDOW));

        if (count($window) >= $limit) {
            throw new RateLimitException(
                "Limite di {$limit} richieste al minuto superato. Riprova tra qualche secondo."
            );
        }

        $window[] = $now;
        file_put_contents($file, json_encode($window), LOCK_EX);
    }
}
