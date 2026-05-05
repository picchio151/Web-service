<?php
declare(strict_types=1);

namespace MeteoService\Logger;

/**
 * Scrive una entry di log per ogni richiesta HTTP in formato JSON Lines.
 * I file vengono ruotati giornalmente e conservati per RETENTION giorni.
 */
class RequestLogger
{
    /**
     * @param string $ip       IP del client
     * @param string $endpoint Percorso URI
     * @param string $method   Metodo HTTP
     * @param int    $status   Codice HTTP risposta
     * @param int    $duration Durata in millisecondi
     */
    public static function log(
        string $ip,
        string $endpoint,
        string $method,
        int    $status,
        int    $duration
    ): void {
        $dir = __DIR__ . '/../../' . ($_ENV['LOG_DIR'] ?? 'logs');

        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        $file  = $dir . '/' . date('Y-m-d') . '.log';
        $entry = json_encode([
            'timestamp' => date('c'),
            'ip'        => $ip,
            'method'    => $method,
            'endpoint'  => $endpoint,
            'status'    => $status,
            'duration'  => $duration,
        ], JSON_UNESCAPED_UNICODE) . PHP_EOL;

        file_put_contents($file, $entry, FILE_APPEND | LOCK_EX);

        // Rotazione: rimuove i log più vecchi del periodo di conservazione
        self::rotate($dir);
    }

    private static function rotate(string $dir): void
    {
        static $rotated = false;
        if ($rotated) {
            return;
        }
        $rotated = true;

        $retention = (int) ($_ENV['LOG_RETENTION_DAYS'] ?? 30);
        $cutoff    = time() - ($retention * 86400);

        foreach (glob($dir . '/*.log') as $file) {
            if (filemtime($file) < $cutoff) {
                @unlink($file);
            }
        }
    }
}
