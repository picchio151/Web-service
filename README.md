# MeteoService PHP

**Web service meteorologico REST** – Progetto 5^CINF  
Autore: Matteo Picioccolo | I.T.T.S. Alessandro Volta, Perugia | A.S. 2025/2026

---

## Requisiti

| Componente | Versione minima |
|------------|----------------|
| PHP | 8.1 |
| Estensioni | curl, json, mbstring, openssl |
| Composer | 2.x |
| Redis (opz.) | 6.x |

---

## Installazione

```bash
# 1. Clona il repository
git clone https://github.com/tuo-utente/meteoservice-php.git
cd meteoservice-php

# 2. Installa dipendenze
composer install --no-dev --optimize-autoloader

# 3. Configura l'ambiente
cp .env.example .env
# Modifica .env con la tua OWM_API_KEY e APP_SECRET

# 4. Crea le directory (se non esistono)
mkdir -p cache/data cache/ratelimit logs config

# 5. Assegna i permessi al web server
chown -R www-data:www-data cache logs config
```

---

## Struttura del progetto

```
meteoservice/
├── index.php                  ← Entry point / router
├── composer.json
├── .env.example
├── .htaccess
├── nginx.conf.example
├── src/
│   ├── Auth/
│   │   └── ApiKeyStore.php    ← Gestione API key (SHA-256)
│   ├── Cache/
│   │   ├── CacheInterface.php
│   │   ├── CacheFactory.php
│   │   ├── FileCacheDriver.php
│   │   └── RedisCacheDriver.php
│   ├── Controller/
│   │   ├── WeatherController.php
│   │   ├── HealthController.php
│   │   └── AuthController.php
│   ├── Exception/
│   │   └── Exceptions.php
│   ├── Logger/
│   │   └── RequestLogger.php
│   ├── Middleware/
│   │   ├── AuthMiddleware.php
│   │   └── RateLimitMiddleware.php
│   └── Service/
│       ├── WeatherProviderInterface.php
│       └── OpenWeatherMapProvider.php
├── cache/                     ← Cache (non versionare)
├── logs/                      ← Log (non versionare)
└── config/                    ← api_keys.json (non versionare)
```

---

## Endpoint

### `GET /health`  *(pubblico, no auth)*

Verifica lo stato del servizio.

```http
GET /health HTTP/1.1
Host: meteo.esempio.it
```

**Risposta 200 OK:**
```json
{
  "status": "ok",
  "timestamp": "2026-05-05T09:00:00+02:00",
  "checks": {
    "cache": "ok",
    "provider": "ok"
  }
}
```

---

### `POST /auth/key`  *(richiede APP_SECRET)*

Genera una nuova API key per un utente.

```http
POST /auth/key HTTP/1.1
Content-Type: application/json

{
  "username": "mario_rossi",
  "password": "il_tuo_APP_SECRET"
}
```

**Risposta 201 Created:**
```json
{
  "status": "ok",
  "message": "API key generata per l'utente 'mario_rossi'. Conservala: non sarà mostrata di nuovo.",
  "api_key": "a3f9b1c2..."
}
```

---

### `GET /weather/current`  *(autenticato)*

Meteo attuale per una città o per coordinate.

**Parametri query string:**

| Parametro | Tipo | Obbligatorio | Descrizione |
|-----------|------|-------------|-------------|
| `city` | string | sì (oppure lat+lon) | Nome della città |
| `lat` | float | sì (oppure city) | Latitudine (-90 ÷ 90) |
| `lon` | float | sì (oppure city) | Longitudine (-180 ÷ 180) |

```http
GET /weather/current?city=Perugia HTTP/1.1
Authorization: Bearer <api_key>
```

oppure:

```http
GET /weather/current?lat=43.11&lon=12.39 HTTP/1.1
Authorization: Bearer <api_key>
```

**Risposta 200 OK:**
```json
{
  "status": "ok",
  "cached": false,
  "data": {
    "city": "Perugia",
    "country": "IT",
    "temp": 19.4,
    "feels_like": 18.1,
    "temp_min": 17.0,
    "temp_max": 21.0,
    "description": "cielo sereno",
    "icon": "01d",
    "humidity": 55,
    "pressure": 1015,
    "wind_speed": 3.2,
    "wind_deg": 180,
    "visibility": 10000,
    "clouds": 0,
    "timestamp": "2026-05-05T09:00:00Z"
  }
}
```

---

### `GET /weather/forecast`  *(autenticato)*

Previsioni a 5 giorni con granularità di 3 ore.

| Parametro | Tipo | Obbligatorio | Default |
|-----------|------|-------------|---------|
| `city` | string | sì (oppure lat+lon) | – |
| `lat` | float | sì (oppure city) | – |
| `lon` | float | sì (oppure city) | – |
| `days` | int 1–5 | no | 5 |

```http
GET /weather/forecast?city=Roma&days=3 HTTP/1.1
Authorization: Bearer <api_key>
```

**Risposta 200 OK:**
```json
{
  "status": "ok",
  "cached": false,
  "data": {
    "city": "Roma",
    "country": "IT",
    "forecast": [
      {
        "timestamp": "2026-05-05T09:00:00Z",
        "temp": 22.1,
        "feels_like": 21.5,
        "temp_min": 20.0,
        "temp_max": 24.0,
        "description": "nubi sparse",
        "icon": "03d",
        "humidity": 60,
        "wind_speed": 4.1,
        "pop": 20
      }
      // ... altri slot da 3h
    ]
  }
}
```

---

## Codici di errore

| HTTP | Descrizione |
|------|-------------|
| 400 | Parametro mancante o non valido |
| 401 | API key assente o non valida |
| 404 | Città non trovata / endpoint inesistente |
| 429 | Rate limit superato (100 req/min) |
| 500 | Errore interno del server |
| 503 | Provider meteo non disponibile |

**Formato errore:**
```json
{
  "status": "error",
  "code": 401,
  "message": "API key mancante o non valida."
}
```

---

## Sicurezza

- Le API key vengono memorizzate hashate (SHA-256) in `config/api_keys.json`.
- La chiave OWM non è mai esposta nelle risposte.
- Tutti gli input sono validati e sanificati.
- Rate limit: 100 richieste/minuto per API key (HTTP 429 al superamento).
- HTTPS obbligatorio in produzione.

---

## Cache

| Endpoint | TTL default | Env var |
|----------|-------------|---------|
| `/weather/current` | 10 min | `CACHE_TTL_CURRENT` |
| `/weather/forecast` | 30 min | `CACHE_TTL_FORECAST` |

In caso di timeout del provider, viene servito l'ultimo dato in cache (anche se scaduto) con il campo `"warning"` nella risposta.

---

## Riferimenti

- [OpenWeatherMap API](https://openweathermap.org/api)
- [PHP 8 Docs](https://www.php.net/docs.php)
- [PSR-12](https://www.php-fig.org/psr/psr-12/)
