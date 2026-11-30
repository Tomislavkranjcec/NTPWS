# Integracija vanjskog servisa – OpenStreetMap Nominatim

## Uloga u aplikaciji

Kad građanin klikne na kartu, aplikacija koordinate pretvara u čitljivu adresu (*reverse geocoding*),
a pretraga adrese u obrascu pretvara upisani tekst u koordinate (*forward geocoding*).
Tako prijava uvijek ima i točnu lokaciju i adresu koju referent razumije.

| | |
|---|---|
| Servis | [Nominatim](https://nominatim.org/release-docs/latest/api/Overview/) (OpenStreetMap) |
| Krajnje točke | `GET /reverse?format=jsonv2&lat=&lon=` i `GET /search?format=jsonv2&q=` |
| Format | JSON |
| Ključ | nije potreban |
| Ograničenja | najviše 1 zahtjev u sekundi, obavezan identifikacijski `User-Agent`, preporučena predmemorija ([politika korištenja](https://operations.osmfoundation.org/policies/nominatim/)) |
| Licenca podataka | ODbL – © OpenStreetMap suradnici (atribucija je u podnožju i na kartama) |

## Tok podataka

```
React (klik na kartu)
   └─ GET /api/v1/geo/adresa?lat=45.81&lng=15.97         ← vlastiti API
        └─ GeoController → RateLimiter (60/min po IP-u)
             └─ Geocoder::reverse()
                  ├─ predmemorija geocode_cache (ključ: zaokružene koordinate, TTL 30 dana) → pogodak: vrati odmah
                  └─ cURL → nominatim.openstreetmap.org/reverse (timeout 5 s, User-Agent)
                       ├─ provjera HTTP statusa (429, 5xx…)
                       ├─ json_decode + provjera strukture (display_name, lat, lon)
                       ├─ izdvajanje: ulica + kućni broj, kvart, grad, poštanski broj
                       └─ spremanje u predmemoriju → { address, …, fetchedAt, cached }
```

Frontend **nikad ne zove Nominatim izravno**: backend kontrolira timeout, ograničenje broja upita,
predmemoriju i oblik odgovora. Tajni podaci (npr. kontakt e-mail u `config.php`) ne dolaze do preglednika.

## Obrađene situacije

| Situacija | Ponašanje backenda | Prikaz korisniku |
|---|---|---|
| Uspješan odgovor | `200`, adresa + `fetchedAt` + `cached` | adresa se upisuje u polje; ispod piše „Izvor: OpenStreetMap Nominatim · dohvaćeno …” |
| Odgovor iz predmemorije | `200`, `cached: true`, izvorno vrijeme dohvaćanja | „iz predmemorije, dohvaćeno 30. 11. 2026. 20:10” |
| Servis ne odgovara / istek vremena (5 s) | `503 SERVICE_UNAVAILABLE` | upozorenje + ručni unos adrese; lokacija na karti ostaje spremljena |
| HTTP pogreška ili 429 | `503` s porukom | isto kao gore |
| Odgovor bez očekivanih polja / neispravan JSON | `502 BAD_GATEWAY` | upozorenje + ručni unos adrese |
| Točka bez adrese (npr. rijeka) | `404` | „Za odabranu točku nije pronađena adresa.” |
| Pretraga bez rezultata | `200`, prazan popis | „Adresa nije pronađena. Označite mjesto izravno na karti.” |

Izvor adrese sprema se uz prijavu (`address_source`: `geocoder` ili `manual`).

## Demonstracija kvara

U `backend/config/config.php`:
```php
'geocoder' => [ ..., 'mode' => 'fail' ],       // simulira nedostupan servis (503)
'geocoder' => [ ..., 'mode' => 'malformed' ],  // simulira odgovor bez potrebnih polja (502)
```
Testni načini jasno su označeni u poruci (`[testni način: fail]`). Isto pokrivaju i automatski testovi u
`backend/tests/unit.php` (uključujući stvarni istek vremena prema nedostupnoj adresi).

## Primjer

```bash
curl "http://127.0.0.1:8000/api/v1/geo/adresa?lat=45.8128&lng=15.9603"
```
```json
{
  "data": {
    "address": "Ilica 103, Zagreb",
    "displayName": "Lan gm, 103, Ilica, Mjesni odbor Petar Zrinski, Gradska četvrt Donji grad, Zagreb, …",
    "street": "Ilica", "houseNumber": "103", "neighborhood": "Gradska četvrt Donji grad",
    "city": "Zagreb", "postcode": "10000", "lat": 45.8128, "lng": 15.9603,
    "fetchedAt": "2026-11-30T20:01:12+01:00", "cached": false
  }
}
```
