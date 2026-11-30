<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Database;
use App\Core\HttpException;

/**
 * Integracija s vanjskim servisom OpenStreetMap Nominatim.
 *  - reverse(): koordinate -> adresa (kod prijave problema klikom na kartu)
 *  - search():  adresa -> koordinate (pretraga lokacije u obrascu)
 *
 * Obrađuje: uspješan odgovor, istek vremena / nedostupnost / HTTP pogrešku, i odgovor bez očekivanih polja.
 * Odgovori se spremaju u tablicu geocode_cache (izbjegavanje ponovljenih poziva, poštivanje limita 1 zahtjev/s),
 * a korisniku se vraća vrijeme posljednjeg uspješnog dohvaćanja (fetchedAt).
 */
final class Geocoder
{
    public function reverse(float $lat, float $lng): array
    {
        // zaokruživanje na ~11 m: bliski klikovi dijele isti zapis u predmemoriji
        $lat = round($lat, 4);
        $lng = round($lng, 4);
        $key = hash('sha256', "reverse|{$lat}|{$lng}");

        $cached = $this->fromCache($key);
        if ($cached !== null) {
            return $this->mapReverse($cached['data']) + ['fetchedAt' => $cached['fetchedAt'], 'cached' => true];
        }

        $data = $this->request('/reverse', [
            'format' => 'jsonv2',
            'lat' => (string) $lat,
            'lon' => (string) $lng,
            'zoom' => '18',
            'addressdetails' => '1',
            'accept-language' => 'hr',
        ]);

        if (!is_array($data) || isset($data['error'])) {
            // Nominatim vraća {"error": "Unable to geocode"} za točke bez adrese (npr. more)
            if (is_array($data) && isset($data['error'])) {
                throw HttpException::notFound('Za odabranu točku nije pronađena adresa.');
            }
            throw $this->malformed();
        }
        $mapped = $this->mapReverse($data); // baca iznimku ako nema potrebnih polja
        $fetchedAt = $this->toCache($key, 'reverse', $data);
        return $mapped + ['fetchedAt' => $fetchedAt, 'cached' => false];
    }

    public function search(string $query): array
    {
        $query = trim($query);
        $key = hash('sha256', 'search|' . mb_strtolower($query));

        $cached = $this->fromCache($key);
        if ($cached !== null) {
            return ['results' => $this->mapSearch($cached['data']), 'fetchedAt' => $cached['fetchedAt'], 'cached' => true];
        }

        $params = [
            'format' => 'jsonv2',
            'q' => $query,
            'limit' => '5',
            'addressdetails' => '1',
            'accept-language' => 'hr',
        ];
        $countries = (string) Config::get('geocoder.countrycodes', '');
        if ($countries !== '') {
            $params['countrycodes'] = $countries;
        }
        $data = $this->request('/search', $params);
        if (!is_array($data) || !array_is_list($data)) {
            throw $this->malformed();
        }
        $results = $this->mapSearch($data);
        $fetchedAt = $this->toCache($key, 'search', $data);
        return ['results' => $results, 'fetchedAt' => $fetchedAt, 'cached' => false];
    }

    // ------------------------------------------------------------------

    private function mapReverse(array $data): array
    {
        if (!isset($data['display_name'], $data['lat'], $data['lon']) || !is_string($data['display_name'])) {
            throw $this->malformed();
        }
        $a = is_array($data['address'] ?? null) ? $data['address'] : [];
        $street = $a['road'] ?? $a['pedestrian'] ?? $a['footway'] ?? $a['square'] ?? $a['path'] ?? null;
        if (is_string($street) && ctype_digit($street)) {
            $street = null; // OSM ponekad ima samo oznaku ceste (npr. "10062")
        }
        $neighbourhood = $a['neighbourhood'] ?? null;
        if (is_string($neighbourhood) && str_starts_with($neighbourhood, 'Mjesni odbor')) {
            $neighbourhood = null; // administrativna jedinica, ne naziv mjesta
        }
        $short = $street !== null
            ? trim($street . ' ' . ($a['house_number'] ?? ''))
            : (string) ($a['amenity'] ?? $a['leisure'] ?? $a['quarter'] ?? $neighbourhood ?? $a['suburb'] ?? '');
        $city = $a['city'] ?? $a['town'] ?? $a['village'] ?? $a['municipality'] ?? null;
        if (is_string($city)) {
            $city = preg_replace('/^Grad\s+/u', '', $city);
        }
        if ($short === '') {
            // bez ulice: prva dva dijela punog naziva (npr. "Kaptol, Gornji grad")
            $short = implode(', ', array_slice(array_map('trim', explode(',', $data['display_name'])), 0, 2));
        }

        return [
            'address'      => $city && !str_contains($short, (string) $city) ? "{$short}, {$city}" : $short,
            'displayName'  => $data['display_name'],
            'street'       => $street,
            'houseNumber'  => $a['house_number'] ?? null,
            'neighborhood' => $a['suburb'] ?? $a['quarter'] ?? $a['city_district'] ?? $a['neighbourhood'] ?? null,
            'city'         => $city,
            'postcode'     => $a['postcode'] ?? null,
            'lat'          => (float) $data['lat'],
            'lng'          => (float) $data['lon'],
        ];
    }

    private function mapSearch(array $data): array
    {
        $out = [];
        foreach ($data as $item) {
            if (!is_array($item) || !isset($item['display_name'], $item['lat'], $item['lon'])) {
                continue; // preskoči nepotpune stavke umjesto rušenja
            }
            $out[] = [
                'label' => (string) $item['display_name'],
                'lat'   => (float) $item['lat'],
                'lng'   => (float) $item['lon'],
                'type'  => (string) ($item['type'] ?? ''),
            ];
        }
        if ($data !== [] && $out === []) {
            throw $this->malformed();
        }
        return $out;
    }

    private function request(string $endpoint, array $params): mixed
    {
        $mode = (string) Config::get('geocoder.mode', 'live');
        // Jasno označeni testni načini za demonstraciju obrade pogrešaka
        if ($mode === 'fail') {
            throw HttpException::serviceUnavailable('Servis za adrese (OpenStreetMap) trenutno nije dostupan. [testni način: fail]');
        }
        if ($mode === 'malformed') {
            return ['unexpected' => true, 'note' => 'testni način: malformed'];
        }

        $email = (string) Config::get('geocoder.contact_email', '');
        if ($email !== '') {
            $params['email'] = $email;
        }
        $url = rtrim((string) Config::get('geocoder.base_url'), '/') . $endpoint . '?' . http_build_query($params);
        $timeout = (int) Config::get('geocoder.timeout', 5);
        $userAgent = (string) Config::get('geocoder.user_agent', 'KvartFix/1.0');

        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => $timeout,
                CURLOPT_TIMEOUT        => $timeout,
                CURLOPT_USERAGENT      => $userAgent,
                CURLOPT_HTTPHEADER     => ['Accept: application/json'],
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_PROTOCOLS      => CURLPROTO_HTTPS | CURLPROTO_HTTP,
            ]);
            $body = curl_exec($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $curlError = curl_error($ch);
            if ($body === false) {
                error_log('Geocoder cURL error: ' . $curlError);
                throw HttpException::serviceUnavailable('Servis za adrese ne odgovara. Pokušajte ponovno ili upišite adresu ručno.');
            }
        } else {
            $context = stream_context_create(['http' => [
                'timeout' => $timeout,
                'header' => "User-Agent: {$userAgent}\r\nAccept: application/json\r\n",
                'ignore_errors' => true,
            ]]);
            $body = @file_get_contents($url, false, $context);
            $status = 0;
            foreach ($http_response_header ?? [] as $h) {
                if (preg_match('#^HTTP/\S+\s+(\d{3})#', $h, $m)) {
                    $status = (int) $m[1];
                }
            }
            if ($body === false) {
                throw HttpException::serviceUnavailable('Servis za adrese ne odgovara. Pokušajte ponovno ili upišite adresu ručno.');
            }
        }

        if ($status === 429) {
            throw HttpException::serviceUnavailable('Servis za adrese privremeno ograničava broj upita. Pokušajte za minutu.');
        }
        if ($status < 200 || $status >= 300) {
            error_log("Geocoder HTTP {$status}");
            throw HttpException::serviceUnavailable('Servis za adrese vratio je pogrešku. Pokušajte ponovno ili upišite adresu ručno.');
        }
        try {
            return json_decode((string) $body, true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw $this->malformed();
        }
    }

    private function malformed(): HttpException
    {
        return new HttpException(502, 'BAD_GATEWAY', 'Servis za adrese vratio je neočekivan odgovor. Adresu možete upisati ručno.');
    }

    private function fromCache(string $key): ?array
    {
        $row = Database::get()->fetch('SELECT response_json, fetched_at FROM geocode_cache WHERE cache_key = :k', ['k' => $key]);
        if ($row === null) {
            return null;
        }
        $ttl = (int) Config::get('geocoder.cache_ttl', 2592000);
        if (strtotime($row['fetched_at']) + $ttl < time()) {
            return null;
        }
        $data = json_decode($row['response_json'], true);
        return is_array($data) ? ['data' => $data, 'fetchedAt' => date(DATE_ATOM, strtotime($row['fetched_at']))] : null;
    }

    private function toCache(string $key, string $type, array $data): string
    {
        $now = date('Y-m-d H:i:s');
        Database::get()->execute(
            'INSERT INTO geocode_cache (cache_key, query_type, response_json, fetched_at) VALUES (:k, :t, :j, :f)
             ON DUPLICATE KEY UPDATE response_json = VALUES(response_json), fetched_at = VALUES(fetched_at)',
            ['k' => $key, 't' => $type, 'j' => json_encode($data, JSON_UNESCAPED_UNICODE), 'f' => $now]
        );
        return date(DATE_ATOM, strtotime($now));
    }
}
