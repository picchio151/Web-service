#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * Utility CLI per gestire le API key di MeteoService.
 *
 * Utilizzo:
 *   php bin/manage-keys.php create <username>
 *   php bin/manage-keys.php revoke <username>
 *   php bin/manage-keys.php list
 */

require_once __DIR__ . '/../vendor/autoload.php';

$dotenv = Dotenv\Dotenv::createImmutable(__DIR__ . '/..');
$dotenv->load();

use MeteoService\Auth\ApiKeyStore;

$args    = array_slice($argv, 1);
$command = $args[0] ?? '';
$store   = new ApiKeyStore();

switch ($command) {
    case 'create':
        $username = $args[1] ?? '';
        if ($username === '') {
            fwrite(STDERR, "Uso: php bin/manage-keys.php create <username>\n");
            exit(1);
        }
        try {
            $token = $store->create($username);
            echo "✓ API key creata per '{$username}':\n";
            echo "  {$token}\n";
            echo "\nConservala: non viene mostrata di nuovo.\n";
        } catch (\RuntimeException $e) {
            fwrite(STDERR, "Errore: " . $e->getMessage() . "\n");
            exit(1);
        }
        break;

    case 'revoke':
        $username = $args[1] ?? '';
        if ($username === '') {
            fwrite(STDERR, "Uso: php bin/manage-keys.php revoke <username>\n");
            exit(1);
        }
        if ($store->revoke($username)) {
            echo "✓ API key revocata per '{$username}'.\n";
        } else {
            fwrite(STDERR, "Utente '{$username}' non trovato.\n");
            exit(1);
        }
        break;

    case 'list':
        $file = __DIR__ . '/../config/api_keys.json';
        if (!file_exists($file)) {
            echo "Nessuna API key registrata.\n";
            break;
        }
        $keys = json_decode(file_get_contents($file), true) ?? [];
        if (empty($keys)) {
            echo "Nessuna API key registrata.\n";
            break;
        }
        echo str_pad('Username', 30) . str_pad('Hash (SHA-256)', 20) . "Creata il\n";
        echo str_repeat('-', 80) . "\n";
        foreach ($keys as $entry) {
            echo str_pad($entry['username'] ?? '?', 30)
               . str_pad(substr($entry['hash'] ?? '', 0, 16) . '...', 20)
               . ($entry['created_at'] ?? '?') . "\n";
        }
        break;

    default:
        echo "MeteoService PHP – Gestione API key\n\n";
        echo "Comandi disponibili:\n";
        echo "  create <username>   Crea una nuova API key\n";
        echo "  revoke <username>   Revoca la API key di un utente\n";
        echo "  list                Elenca tutti gli utenti registrati\n";
}
