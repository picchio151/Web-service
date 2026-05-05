<?php
declare(strict_types=1);

namespace MeteoService\Controller;

use MeteoService\Auth\ApiKeyStore;
use MeteoService\Exception\AuthException;
use MeteoService\Exception\ValidationException;

/**
 * Controller per la generazione di nuove API key.
 * Richiede username e password nel corpo JSON.
 * La password dell'amministratore viene verificata tramite APP_SECRET.
 */
class AuthController
{
    public function handle(): array
    {
        $body = json_decode(file_get_contents('php://input') ?: '{}', true);

        if (!is_array($body)) {
            throw new ValidationException('Il corpo della richiesta deve essere JSON valido.');
        }

        $username = isset($body['username']) ? trim($body['username']) : '';
        $password = $body['password'] ?? '';

        if ($username === '') {
            throw new ValidationException("Il campo 'username' è obbligatorio.");
        }

        if (!preg_match('/^[a-zA-Z0-9_\-\.]{3,50}$/', $username)) {
            throw new ValidationException(
                "Il campo 'username' deve contenere solo lettere, numeri, '_', '-', '.' (3-50 caratteri)."
            );
        }

        // Verifica password amministratore (confronto sicuro)
        $secret = $_ENV['APP_SECRET'] ?? '';
        if (!hash_equals($secret, $password)) {
            throw new AuthException('Credenziali amministratore non valide.');
        }

        try {
            $store = new ApiKeyStore();
            $token = $store->create($username);
        } catch (\RuntimeException $e) {
            throw new ValidationException($e->getMessage());
        }

        http_response_code(201);

        return [
            'status'  => 'ok',
            'message' => "API key generata per l'utente '{$username}'. Conservala: non sarà mostrata di nuovo.",
            'api_key' => $token,
        ];
    }
}
