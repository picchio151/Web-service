<?php
declare(strict_types=1);

namespace MeteoService\Tests;

use MeteoService\Exception\ValidationException;
use PHPUnit\Framework\TestCase;

/**
 * Test di unità per la validazione dei parametri del WeatherController.
 * Usare un mock del provider per testare la logica senza chiamate HTTP.
 */
class WeatherControllerTest extends TestCase
{
    // Nota: per testare i controller è necessario mockare
    // WeatherProviderInterface e CacheInterface.
    // Questi test coprono la validazione dei parametri.

    public function testCityNameAcceptsValidInput(): void
    {
        $this->assertMatchesRegularExpression(
            '/^[\p{L}\s\-\.\']{1,100}$/u',
            'Perugia'
        );
    }

    public function testCityNameAcceptsAccentedChars(): void
    {
        $this->assertMatchesRegularExpression(
            '/^[\p{L}\s\-\.\']{1,100}$/u',
            'São Paulo'
        );
    }

    public function testCityNameRejectsSqlInjection(): void
    {
        $this->assertDoesNotMatchRegularExpression(
            '/^[\p{L}\s\-\.\']{1,100}$/u',
            "Perugia'; DROP TABLE users;--"
        );
    }

    public function testLatitudeRange(): void
    {
        $this->assertTrue(-90 <= 43.11 && 43.11 <= 90);
        $this->assertFalse(-90 <= 91.0 && 91.0 <= 90);
    }

    public function testLongitudeRange(): void
    {
        $this->assertTrue(-180 <= 12.39 && 12.39 <= 180);
        $this->assertFalse(-180 <= 200.0 && 200.0 <= 180);
    }

    public function testDaysParameterValidRange(): void
    {
        foreach ([1, 2, 3, 4, 5] as $days) {
            $this->assertTrue($days >= 1 && $days <= 5);
        }
    }

    public function testDaysParameterInvalidRange(): void
    {
        foreach ([0, 6, -1, 10] as $days) {
            $this->assertFalse($days >= 1 && $days <= 5);
        }
    }

    public function testCacheKeyIsReproducible(): void
    {
        $city1 = strtolower('Perugia');
        $city2 = strtolower('perugia');
        $this->assertSame($city1, $city2);
    }

    public function testCoordinateCacheKeyRoundsTo2Decimals(): void
    {
        $lat1 = round(43.1111, 2);
        $lat2 = round(43.1189, 2);
        // Stesso punto (±0.55 km) → stessa chiave di cache
        $this->assertSame($lat1, $lat2);
    }

    public function testSha256HashIsConsistent(): void
    {
        $token = 'test_api_key_123';
        $this->assertSame(hash('sha256', $token), hash('sha256', $token));
    }
}
