<?php
declare(strict_types=1);

namespace App\Core;

use XMLWriter;

/**
 * HTTP odgovor. Uspjeh: {"data": ..., "meta": {...}}; pogreška: {"error": {"code","message","details"}}.
 * Isti podaci mogu se poslati kao XML (dodatna funkcionalnost).
 */
final class Response
{
    private array $headers = [];

    public function __construct(
        public readonly int $status,
        public readonly ?array $body,
        private readonly bool $xml = false
    ) {
    }

    public static function data(mixed $data, int $status = 200, array $meta = []): self
    {
        $body = ['data' => $data];
        if ($meta !== []) {
            $body['meta'] = $meta;
        }
        return new self($status, $body);
    }

    public static function created(mixed $data): self
    {
        return self::data($data, 201);
    }

    public static function noContent(): self
    {
        return new self(204, null);
    }

    public static function error(int $status, string $code, string $message, array $details = []): self
    {
        $error = ['code' => $code, 'message' => $message];
        if ($details !== []) {
            $error['details'] = $details;
        }
        return new self($status, ['error' => $error]);
    }

    public function withHeader(string $name, string $value): self
    {
        $this->headers[$name] = $value;
        return $this;
    }

    public function asXml(bool $xml): self
    {
        $copy = new self($this->status, $this->body, $xml);
        $copy->headers = $this->headers;
        return $copy;
    }

    public function send(): void
    {
        http_response_code($this->status);
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: no-store');
        foreach ($this->headers as $name => $value) {
            header($name . ': ' . $value);
        }
        if ($this->status === 204 || $this->body === null) {
            return; // 204 nema tijelo
        }
        if ($this->xml) {
            header('Content-Type: application/xml; charset=utf-8');
            echo self::toXml($this->body);
            return;
        }
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($this->body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    public static function toXml(array $body): string
    {
        $w = new XMLWriter();
        $w->openMemory();
        $w->setIndent(true);
        $w->startDocument('1.0', 'UTF-8');
        $w->startElement('response');
        self::writeXmlValue($w, $body);
        $w->endElement();
        $w->endDocument();
        return $w->outputMemory();
    }

    private static function writeXmlValue(XMLWriter $w, mixed $value): void
    {
        if (!is_array($value)) {
            if (is_bool($value)) {
                $w->text($value ? 'true' : 'false');
            } elseif ($value !== null) {
                $w->text((string) $value);
            }
            return;
        }
        $isList = array_is_list($value);
        foreach ($value as $key => $item) {
            $name = $isList ? 'item' : self::xmlName((string) $key);
            $w->startElement($name);
            if ($item === null) {
                $w->writeAttribute('nil', 'true');
            }
            self::writeXmlValue($w, $item);
            $w->endElement();
        }
    }

    private static function xmlName(string $key): string
    {
        $name = preg_replace('/[^A-Za-z0-9_\-]/', '_', $key) ?? 'field';
        return preg_match('/^[A-Za-z_]/', $name) ? $name : 'f_' . $name;
    }
}
