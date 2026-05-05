<?php
declare(strict_types=1);

namespace MeteoService\Controller;

use MeteoService\Cache\CacheFactory;

/**
 * Endpoint pubblico di health-check.
 * Non richiede autenticazione.
 */
class HealthController
{
    public function handle(): array
    {
        $cacheStatus  = $this->checkCache();
        $providerPing = $this->pingProvider();

        $overall = ($cacheStatus === 'ok' && $providerPing === 'ok') ? 'ok' : 'degraded';

        http_response_code($overall === 'ok' ? 200 : 503);

        return [
            'status'    => $overall,
            'timestamp' => date('c'),
            'checks'    => [
                'cache'    => $cacheStatus,
                'provider' => $providerPing,
            ],
        ];
    }

    // ----------------------------------------------------------------

    private function checkCache(): string
    {
        try {
            $cache = CacheFactory::make();
            $testKey = '__health__';
            $cache->set($testKey, ['ping' => true], 60);
            return $cache->has($testKey, 60) ? 'ok' : 'error';
        } catch (\Throwable) {
            return 'error';
        }
    }

    private function pingProvider(): string
    {
        $url = rtrim($_ENV['OWM_BASE_URL'] ?? 'https://api.openweathermap.org/data/2.5', '/') . '/weather?q=London&appid=' . ($_ENV['OWM_API_KEY'] ?? '');

        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL            => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 3,
            CURLOPT_NOBODY         => true, // HEAD-like, no body
        ]);
        curl_exec($ch);
        $code  = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $errno = curl_errno($ch);
        curl_close($ch);

        if ($errno !== 0) {
            return 'unreachable';
        }

        // OWM ritorna 401 se la chiave non è valida, 200 se ok
        // Entrambi significano che il server è raggiungibile
        return in_array($code, [200, 401], true) ? 'ok' : 'error';
    }
}
