<?php
declare(strict_types=1);

namespace MeteoService\Service;

use MeteoService\Exception\NotFoundException;
use MeteoService\Exception\ServiceUnavailableException;

/**
 * Provider che si interfaccia con l'API di OpenWeatherMap.
 * Normalizza la risposta nel formato interno del servizio.
 */
class OpenWeatherMapProvider implements WeatherProviderInterface
{
    private string $apiKey;
    private string $baseUrl;
    private string $units;
    private string $lang;
    private int    $timeout;

    public function __construct()
    {
        $this->apiKey  = $_ENV['OWM_API_KEY']   ?? '';
        $this->baseUrl = rtrim($_ENV['OWM_BASE_URL'] ?? 'https://api.openweathermap.org/data/2.5', '/');
        $this->units   = $_ENV['OWM_UNITS']   ?? 'metric';
        $this->lang    = $_ENV['OWM_LANG']    ?? 'it';
        $this->timeout = (int) ($_ENV['OWM_TIMEOUT'] ?? 5);
    }

    // ----------------------------------------------------------------
    // WeatherProviderInterface
    // ----------------------------------------------------------------

    public function getCurrent(array $params): array
    {
        $query = $this->buildQuery($params);
        $raw   = $this->httpGet('/weather', $query);
        return $this->normalizeCurrent($raw);
    }

    public function getForecast(array $params): array
    {
        $query = $this->buildQuery($params);
        $raw   = $this->httpGet('/forecast', $query);
        return $this->normalizeForecast($raw, $params['days'] ?? 5);
    }

    // ----------------------------------------------------------------
    // HTTP
    // ----------------------------------------------------------------

    /**
     * Esegue una chiamata GET con cURL.
     *
     * @throws NotFoundException
     * @throws ServiceUnavailableException
     */
    private function httpGet(string $path, array $query): array
    {
        $url = $this->baseUrl . $path . '?' . http_build_query(
            array_merge($query, [
                'appid' => $this->apiKey,
                'units' => $this->units,
                'lang'  => $this->lang,
            ])
        );

        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL            => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => $this->timeout,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);

        $body    = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $errno   = curl_errno($ch);
        curl_close($ch);

        // Timeout o errore di rete
        if ($errno === CURLE_OPERATION_TIMEDOUT || $body === false) {
            throw new ServiceUnavailableException('Provider meteo non raggiungibile (timeout).');
        }

        $data = json_decode($body, true);

        if ($httpCode === 404 || ($data['cod'] ?? '') === '404') {
            throw new NotFoundException('Città non trovata.');
        }

        if ($httpCode >= 500) {
            throw new ServiceUnavailableException('Il provider meteo ha restituito un errore.');
        }

        if ($httpCode !== 200) {
            throw new ServiceUnavailableException("Errore provider HTTP {$httpCode}.");
        }

        return $data;
    }

    // ----------------------------------------------------------------
    // Costruzione query string
    // ----------------------------------------------------------------

    private function buildQuery(array $params): array
    {
        if (!empty($params['city'])) {
            return ['q' => $params['city']];
        }

        if (isset($params['lat'], $params['lon'])) {
            return [
                'lat' => round((float) $params['lat'], 4),
                'lon' => round((float) $params['lon'], 4),
            ];
        }

        // Non dovrebbe mai arrivare qui: validato nel controller
        throw new \InvalidArgumentException('Parametri posizione non validi.');
    }

    // ----------------------------------------------------------------
    // Normalizzatori
    // ----------------------------------------------------------------

    private function normalizeCurrent(array $raw): array
    {
        return [
            'city'        => $raw['name'] ?? '',
            'country'     => $raw['sys']['country'] ?? '',
            'temp'        => round($raw['main']['temp'] ?? 0, 1),
            'feels_like'  => round($raw['main']['feels_like'] ?? 0, 1),
            'temp_min'    => round($raw['main']['temp_min'] ?? 0, 1),
            'temp_max'    => round($raw['main']['temp_max'] ?? 0, 1),
            'description' => $raw['weather'][0]['description'] ?? '',
            'icon'        => $raw['weather'][0]['icon'] ?? '',
            'humidity'    => $raw['main']['humidity'] ?? 0,
            'pressure'    => $raw['main']['pressure'] ?? 0,
            'wind_speed'  => round($raw['wind']['speed'] ?? 0, 1),
            'wind_deg'    => $raw['wind']['deg'] ?? 0,
            'visibility'  => $raw['visibility'] ?? null,
            'clouds'      => $raw['clouds']['all'] ?? 0,
            'timestamp'   => date('c', $raw['dt'] ?? time()),
        ];
    }

    private function normalizeForecast(array $raw, int $days): array
    {
        $city = [
            'city'    => $raw['city']['name'] ?? '',
            'country' => $raw['city']['country'] ?? '',
        ];

        // Massimo $days * 8 slot (1 giorno = 8 slot da 3h)
        $maxSlots = $days * 8;
        $slots    = array_slice($raw['list'] ?? [], 0, $maxSlots);

        $list = array_map(function (array $slot): array {
            return [
                'timestamp'   => date('c', $slot['dt']),
                'temp'        => round($slot['main']['temp'] ?? 0, 1),
                'feels_like'  => round($slot['main']['feels_like'] ?? 0, 1),
                'temp_min'    => round($slot['main']['temp_min'] ?? 0, 1),
                'temp_max'    => round($slot['main']['temp_max'] ?? 0, 1),
                'description' => $slot['weather'][0]['description'] ?? '',
                'icon'        => $slot['weather'][0]['icon'] ?? '',
                'humidity'    => $slot['main']['humidity'] ?? 0,
                'wind_speed'  => round($slot['wind']['speed'] ?? 0, 1),
                'pop'         => round(($slot['pop'] ?? 0) * 100), // probabilità precipitazioni %
            ];
        }, $slots);

        return array_merge($city, ['forecast' => $list]);
    }
}
