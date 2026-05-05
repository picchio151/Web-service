<?php
declare(strict_types=1);

namespace MeteoService\Middleware;

use MeteoService\Auth\ApiKeyStore;
use MeteoService\Exception\AuthException;

/**
 * Verifica che la richiesta contenga un Bearer token valido.
 * Header atteso: Authorization: Bearer <token>
 */
class AuthMiddleware
{
    /**
     * Lancia AuthException se il token è assente o non valido.
     *
     * @throws AuthException
     */
    public static function check(): void
    {
        $header = $_SERVER['HTTP_AUTHORIZATION']
            ?? getallheaders()['Authorization']
            ?? getallheaders()['authorization']
            ?? '';

        if (!str_starts_with($header, 'Bearer ')) {
            throw new AuthException('API key mancante o non valida.');
        }

        $token = trim(substr($header, 7));

        if ($token === '') {
            throw new AuthException('API key mancante o non valida.');
        }

        $store = new ApiKeyStore();
        if (!$store->isValid($token)) {
            throw new AuthException('API key mancante o non valida.');
        }

        // Rende disponibile la chiave per i layer successivi (rate limit, log)
        $_SERVER['METEO_API_KEY'] = $token;
    }
}
