<?php
declare(strict_types=1);

namespace App\Core;

use RuntimeException;

/** Iznimka koja se pretvara u HTTP odgovor s dosljednom strukturom pogreške. */
class HttpException extends RuntimeException
{
    public function __construct(
        public readonly int $status,
        public readonly string $errorCode,
        string $message,
        public readonly array $details = []
    ) {
        parent::__construct($message, $status);
    }

    public static function badRequest(string $message = 'Neispravan zahtjev.', array $details = []): self
    {
        return new self(400, 'BAD_REQUEST', $message, $details);
    }

    public static function validation(array $details, string $message = 'Neki podaci nisu ispravni.'): self
    {
        return new self(400, 'VALIDATION_ERROR', $message, $details);
    }

    public static function unauthorized(string $message = 'Potrebna je prijava.'): self
    {
        return new self(401, 'UNAUTHORIZED', $message);
    }

    public static function forbidden(string $message = 'Nemate ovlasti za ovu radnju.'): self
    {
        return new self(403, 'FORBIDDEN', $message);
    }

    public static function notFound(string $message = 'Traženi zapis ne postoji.'): self
    {
        return new self(404, 'NOT_FOUND', $message);
    }

    public static function conflict(string $message, array $details = []): self
    {
        return new self(409, 'CONFLICT', $message, $details);
    }

    public static function tooManyRequests(string $message = 'Previše zahtjeva. Pokušajte ponovno za nekoliko minuta.'): self
    {
        return new self(429, 'TOO_MANY_REQUESTS', $message);
    }

    public static function serviceUnavailable(string $message): self
    {
        return new self(503, 'SERVICE_UNAVAILABLE', $message);
    }
}
