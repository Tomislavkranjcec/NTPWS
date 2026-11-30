<?php
declare(strict_types=1);

namespace App\Core;

final class Request
{
    private ?array $jsonBody = null;
    /** @var array<string,string> parametri iz putanje, npr. {id} */
    public array $params = [];

    public function __construct(
        public readonly string $method,
        public readonly string $path,
        private readonly array $query,
        private readonly array $headers,
        private readonly string $rawBody,
        private readonly array $files,
        private readonly array $post
    ) {
    }

    public static function fromGlobals(): self
    {
        $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        $path = '/' . trim(rawurldecode($path), '/');

        $headers = [];
        foreach ($_SERVER as $key => $value) {
            if (str_starts_with($key, 'HTTP_')) {
                $headers[strtolower(str_replace('_', '-', substr($key, 5)))] = (string) $value;
            }
        }
        if (isset($_SERVER['CONTENT_TYPE'])) {
            $headers['content-type'] = (string) $_SERVER['CONTENT_TYPE'];
        }

        return new self($method, $path, $_GET, $headers, (string) file_get_contents('php://input'), $_FILES, $_POST);
    }

    public function header(string $name, ?string $default = null): ?string
    {
        return $this->headers[strtolower($name)] ?? $default;
    }

    public function query(string $key, mixed $default = null): mixed
    {
        $value = $this->query[$key] ?? $default;
        return is_array($value) ? $default : $value;
    }

    public function queryInt(string $key, int $default, int $min = PHP_INT_MIN, int $max = PHP_INT_MAX): int
    {
        $value = $this->query($key);
        if ($value === null || $value === '' || filter_var($value, FILTER_VALIDATE_INT) === false) {
            return $default;
        }
        return max($min, min($max, (int) $value));
    }

    public function param(string $name): string
    {
        return $this->params[$name] ?? '';
    }

    public function intParam(string $name): int
    {
        $value = $this->param($name);
        if (!ctype_digit($value)) {
            throw HttpException::notFound();
        }
        return (int) $value;
    }

    /**
     * Tijelo zahtjeva kao JSON objekt. Za izmjene je dopušten samo application/json.
     */
    public function json(): array
    {
        if ($this->jsonBody !== null) {
            return $this->jsonBody;
        }
        $contentType = strtolower($this->header('content-type', ''));
        if ($this->rawBody === '') {
            return $this->jsonBody = [];
        }
        if (!str_contains($contentType, 'application/json')) {
            throw new HttpException(415, 'UNSUPPORTED_MEDIA_TYPE', 'Tijelo zahtjeva mora biti u JSON formatu (Content-Type: application/json).');
        }
        try {
            $data = json_decode($this->rawBody, true, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw HttpException::badRequest('Tijelo zahtjeva nije ispravan JSON.');
        }
        if (!is_array($data) || array_is_list($data) && $data !== []) {
            throw HttpException::badRequest('Tijelo zahtjeva mora biti JSON objekt.');
        }
        return $this->jsonBody = $data;
    }

    /** Sirovi JSON kao stdClass – potreban za provjeru JSON Scheme (razlikuje {} i []). */
    public function jsonRaw(): mixed
    {
        $this->json();
        return $this->rawBody === '' ? new \stdClass() : json_decode($this->rawBody, false, 32);
    }

    public function file(string $name): ?array
    {
        $file = $this->files[$name] ?? null;
        return is_array($file) ? $file : null;
    }

    /** Normalizira višestruki upload (images[]) u listu datoteka. */
    public function fileList(string $name): array
    {
        $file = $this->file($name);
        if ($file === null) {
            return [];
        }
        if (!is_array($file['name'])) {
            return [$file];
        }
        $list = [];
        foreach (array_keys($file['name']) as $i) {
            $list[] = [
                'name'     => $file['name'][$i],
                'type'     => $file['type'][$i],
                'tmp_name' => $file['tmp_name'][$i],
                'error'    => $file['error'][$i],
                'size'     => $file['size'][$i],
            ];
        }
        return $list;
    }

    public function post(string $key, mixed $default = null): mixed
    {
        return $this->post[$key] ?? $default;
    }

    public function ip(): string
    {
        return (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    }

    /** Odabir formata odgovora: ?format=xml ili Accept: application/xml. Zadano JSON. */
    public function wantsXml(): bool
    {
        $format = $this->query['format'] ?? null;
        if ($format === 'xml') {
            return true;
        }
        if ($format === 'json') {
            return false;
        }
        $accept = strtolower($this->header('accept', ''));
        return str_contains($accept, 'application/xml') && !str_contains($accept, 'application/json');
    }
}
