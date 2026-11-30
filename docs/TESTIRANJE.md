# Pregled provedenih testova

Automatizirani testovi:
- `php backend/tests/unit.php` – **40 provjera** (JSON Schema, sanitizacija HTML-a, validator, ovlasti, XML, kvarovi vanjskog servisa)
- `php backend/tests/api.php <url> <lozinka>` – **50 provjera** HTTP scenarija na pokrenutom API-ju

Zadnje pokretanje: 30. 11. 2026., PHP 8.2.12, MariaDB (XAMPP 8.2) – **svih 90 provjera prolazi**.
Frontend je dodatno provjeren u pregledniku (Chrome) na računalu (1366 px) i mobitelu (390 px), u svijetloj i tamnoj temi.

## Minimalni scenariji iz uputa

| # | Scenarij | Očekivani rezultat | Dobiveni rezultat | Provjera |
|---|---|---|---|---|
| 1 | Registracija s valjanim podacima | `201`, korisnik prijavljen, uloga `korisnik` | ✅ kao očekivano | api.php |
| 2 | Registracija s nevaljanim podacima | `400`, pogreške po poljima (e-mail, lozinka, ime) | ✅ poruke uz svako polje | api.php, UI |
| 3 | Registracija s postojećim e-mailom | `409` „Račun s tom e-mail adresom već postoji.” | ✅ | api.php |
| 4 | Prijava s ispravnom lozinkom | `200`, novi ID sesije, novi CSRF token | ✅ | api.php |
| 5 | Prijava s pogrešnom lozinkom | `401` bez otkrivanja postoji li račun | ✅ „Pogrešan e-mail ili lozinka.” | api.php |
| 6 | Pristup administraciji bez prijave | API `401`; sučelje preusmjerava na prijavu | ✅ | api.php, UI |
| 7 | Urednik mijenja tuđu vijest | `403` „Možete uređivati samo vlastite vijesti.” | ✅ | api.php |
| 8 | Korisnik mijenja vlastitu ulogu | `PATCH /korisnici/{id}` → `403`; `role` kroz profil/registraciju → `400` | ✅ | api.php, unit.php |
| 9 | Stvaranje, uređivanje, objava i brisanje vijesti | `201` nacrt → `200` objava → `200` povlačenje → `204` brisanje | ✅ | api.php, UI |
| 10 | Javni dohvat neobjavljene vijesti | nacrt, povučena i zakazana vijest → `404` (web i API) | ✅ | api.php |
| 11 | Pretraživanje bez rezultata | `200`, prazan popis; UI „Nema rezultata” + „Očisti filtre” | ✅ | api.php, UI |
| 12 | API zahtjev s nevaljanim podacima | `400 VALIDATION_ERROR` s `details` (JSON Schema) | ✅ 5 pogrešaka za nevaljani primjer | api.php, unit.php |
| 13 | API zahtjev bez ovlasti | `401` bez prijave, `403` bez uloge | ✅ | api.php |
| 14 | Dohvat nepostojećeg zapisa | `404 NOT_FOUND` | ✅ | api.php |
| 15 | Nedostupnost vanjskog API-ja | `503` s porukom, UI nudi ručni unos adrese | ✅ (`mode=fail` i stvarni timeout 1 s) | unit.php, UI |
| 16 | Neočekivan odgovor vanjskog API-ja | `502`, UI nudi ručni unos | ✅ (`mode=malformed`) | unit.php |
| 17 | Prijenos nedopuštene datoteke | PHP kôd preimenovan u `.jpg` → `400` „Dopušteni su samo JPG, PNG i WebP” | ✅ | api.php |
| 18 | Prikaz na mobilnom uređaju | izbornik se sklapa, kartice u jednom stupcu, karta na punoj širini | ✅ (390×844) | Chrome |

## Dodatni scenariji

| Scenarij | Očekivani rezultat | Dobiveni |
|---|---|---|
| Zahtjev bez CSRF tokena | `403 CSRF_INVALID` | ✅ |
| Deaktivacija korisnika s otvorenom sesijom | sljedeći zahtjev iste sesije → `401` | ✅ |
| Prijava deaktiviranog računa | `403 ACCOUNT_DISABLED` | ✅ |
| Administrator deaktivira sebe | `409` | ✅ |
| Brisanje kategorije koja sadrži vijesti | `409` s brojem vijesti | ✅ |
| Brisanje prazne kategorije | `204` | ✅ |
| XSS u sadržaju vijesti (`<script>`, `onclick`, `javascript:`, `<img onerror>`) | uklonjeno pri spremanju | ✅ |
| Nedopušten prijelaz statusa (`rijesena → odbijena`) | `400` | ✅ |
| Odbijanje prijave bez razloga | `400` (polje `note`) | ✅ |
| Promjena statusa | autor i pratitelji dobivaju obavijest | ✅ |
| Glas za vlastitu prijavu | `409` | ✅ |
| Građanin dodaje fotografiju rješenja | `403` | ✅ |
| Path traversal na `/media/../config/config.php` | `404` | ✅ |
| Nepoznata API putanja / pogrešna metoda | `404` / `405` + `Allow` | ✅ |
| Neispravan JSON u tijelu | `400` | ✅ |
| 6. neuspjela prijava u 15 min | `429` | ✅ (ručno) |
| Predmemorija geokodiranja | drugi upit za istu točku: `cached: true`, isto `fetchedAt` | ✅ (ručno, cURL) |
| XML format | `?format=xml` → `application/xml`, dobro oblikovan, escapiran | ✅ |
