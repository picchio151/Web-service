<?php
declare(strict_types=1);

namespace MeteoService\Auth;

/**
 * Gestisce le API key degli utenti.
 * Le chiavi vengono memorizzate hashate (SHA-256) in un file JSON.
 * In produzione sostituire con SQLite o database relazionale.
 */
class ApiKeyStore
{
    private string $storePath;

    public function __construct()
    {
        $dir = __DIR__ . '/../../config';
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        $this->storePath = $dir . '/api_keys.json';

        // Crea il file se non esiste
        if (!file_exists($this->storePath)) {
            file_put_contents($this->storePath, json_encode([]), LOCK_EX);
        }
    }

    /**
     * Verifica se un token in chiaro è valido.
     */
    public function isValid(string $token): bool
    {
        $keys = $this->load();
        $hash = hash('sha256', $token);

        foreach ($keys as $entry) {
            if (isset($entry['hash']) && hash_equals($entry['hash'], $hash)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Crea una nuova API key per un utente.
     * Restituisce il token in chiaro (mostrato una sola volta).
     *
     * @throws \RuntimeException se lo username esiste già
     */
    public function create(string $username): string
    {
        $keys = $this->load();

        // Controlla duplicati
        foreach ($keys as $entry) {
            if (($entry['username'] ?? '') === $username) {
                throw new \RuntimeException("Username '{$username}' già registrato.");
            }
        }

        // Genera token crittograficamente sicuro
        $token = bin2hex(random_bytes(32));
        $hash  = hash('sha256', $token);

        $keys[] = [
            'username'   => $username,
            'hash'       => $hash,
            'created_at' => date('c'),
        ];

        $this->save($keys);

        return $token;
    }

    /**
     * Revoca la chiave di un utente.
     */
    public function revoke(string $username): bool
    {
        $keys    = $this->load();
        $initial = count($keys);
        $keys    = array_values(array_filter($keys, fn($e) => ($e['username'] ?? '') !== $username));

        if (count($keys) < $initial) {
            $this->save($keys);
            return true;
        }

        return false;
    }

    // ----------------------------------------------------------------

    private function load(): array
    {
        $raw = file_get_contents($this->storePath);
        return $raw !== false ? (json_decode($raw, true) ?? []) : [];
    }

    private function save(array $keys): void
    {
        file_put_contents(
            $this->storePath,
            json_encode($keys, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE),
            LOCK_EX
        );
    }
}
