<?php
declare(strict_types=1);

namespace MeteoService\Controller;

use MeteoService\Cache\CacheFactory;
use MeteoService\Exception\ServiceUnavailableException;
use MeteoService\Exception\ValidationException;
use MeteoService\Service\OpenWeatherMapProvider;

/**
 * Controller principale: gestisce i due endpoint meteo.
 * Applica autenticazione (già verificata dal middleware),
 * caching e chiamata al provider esterno.
 */
class WeatherController
{
    // ----------------------------------------------------------------
    // GET /weather/current
    // ----------------------------------------------------------------

    public function current(): array
    {
        $params = $this->extractLocationParams();
        $ttl    = (int) ($_ENV['CACHE_TTL_CURRENT'] ?? 600);
        $key    = 'current:' . $this->cacheKey($params);

        $cache  = CacheFactory::make();

        // Cache fresca → risposta immediata
        if ($cache->has($key, $ttl)) {
            $entry = $cache->get($key);
            return [
                'status' => 'ok',
                'cached' => true,
                'data'   => $entry['data'],
            ];
        }

        // Chiamata al provider
        $provider = new OpenWeatherMapProvider();

        try {
            $data = $provider->getCurrent($params);
        } catch (ServiceUnavailableException $e) {
            // Fallback: servire dato scaduto se disponibile
            $entry = $cache->get($key);
            if ($entry !== null) {
                return [
                    'status'    => 'ok',
                    'cached'    => true,
                    'warning'   => 'Dato potenzialmente non aggiornato (provider non raggiungibile).',
                    'data'      => $entry['data'],
                ];
            }
            throw $e;
        }

        $cache->set($key, $data, $ttl);

        return [
            'status' => 'ok',
            'cached' => false,
            'data'   => $data,
        ];
    }

    // ----------------------------------------------------------------
    // GET /weather/forecast
    // ----------------------------------------------------------------

    public function forecast(): array
    {
        $params = $this->extractLocationParams();

        // Parametro opzionale days (1–5, default 5)
        $days = isset($_GET['days']) ? (int) $_GET['days'] : 5;
        if ($days < 1 || $days > 5) {
            throw new ValidationException("Il parametro 'days' deve essere compreso tra 1 e 5.");
        }
        $params['days'] = $days;

        $ttl  = (int) ($_ENV['CACHE_TTL_FORECAST'] ?? 1800);
        $key  = 'forecast:' . $this->cacheKey($params);

        $cache = CacheFactory::make();

        if ($cache->has($key, $ttl)) {
            $entry = $cache->get($key);
            return [
                'status' => 'ok',
                'cached' => true,
                'data'   => $entry['data'],
            ];
        }

        $provider = new OpenWeatherMapProvider();

        try {
            $data = $provider->getForecast($params);
        } catch (ServiceUnavailableException $e) {
            $entry = $cache->get($key);
            if ($entry !== null) {
                return [
                    'status'  => 'ok',
                    'cached'  => true,
                    'warning' => 'Dato potenzialmente non aggiornato (provider non raggiungibile).',
                    'data'    => $entry['data'],
                ];
            }
            throw $e;
        }

        $cache->set($key, $data, $ttl);

        return [
            'status' => 'ok',
            'cached' => false,
            'data'   => $data,
        ];
    }

    // ----------------------------------------------------------------
    // Helpers
    // ----------------------------------------------------------------

    /**
     * Estrae e valida i parametri di posizione dalla query string.
     *
     * @throws ValidationException
     */
    private function extractLocationParams(): array
    {
        $city = isset($_GET['city']) ? trim($_GET['city']) : '';
        $lat  = $_GET['lat'] ?? null;
        $lon  = $_GET['lon'] ?? null;

        if ($city !== '') {
            // Sanificazione: solo caratteri validi per un nome città
            if (!preg_match('/^[\p{L}\s\-\.\']{1,100}$/u', $city)) {
                throw new ValidationException("Il parametro 'city' contiene caratteri non validi.");
            }
            return ['city' => $city];
        }

        if ($lat !== null && $lon !== null) {
            $lat = filter_var($lat, FILTER_VALIDATE_FLOAT);
            $lon = filter_var($lon, FILTER_VALIDATE_FLOAT);

            if ($lat === false || $lon === false) {
                throw new ValidationException("I parametri 'lat' e 'lon' devono essere numerici.");
            }
            if ($lat < -90 || $lat > 90) {
                throw new ValidationException("Il parametro 'lat' deve essere compreso tra -90 e 90.");
            }
            if ($lon < -180 || $lon > 180) {
                throw new ValidationException("Il parametro 'lon' deve essere compreso tra -180 e 180.");
            }

            return ['lat' => $lat, 'lon' => $lon];
        }

        throw new ValidationException(
            "È obbligatorio fornire il parametro 'city' oppure la coppia 'lat'+'lon'."
        );
    }

    /**
     * Genera una chiave di cache riproducibile dai parametri.
     * Le coordinate vengono arrotondate a 2 decimali per raggruppare
     * richieste geograficamente vicine.
     */
    private function cacheKey(array $params): string
    {
        if (!empty($params['city'])) {
            return strtolower($params['city']);
        }

        return round((float) $params['lat'], 2) . ':' . round((float) $params['lon'], 2);
    }
}
