<?php
declare(strict_types=1);

namespace MeteoService\Exception;

class AuthException extends \RuntimeException {}
class ValidationException extends \RuntimeException {}
class NotFoundException extends \RuntimeException {}
class RateLimitException extends \RuntimeException {}
class ServiceUnavailableException extends \RuntimeException {}
