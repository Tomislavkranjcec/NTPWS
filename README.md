# KvartFix – prijava i praćenje komunalnih problema

KvartFix je web-aplikacija u kojoj građani prijavljuju komunalne probleme (rupe na cesti, neispravnu rasvjetu, divlji otpad…)
s lokacijom na karti i fotografijama, a komunalni referenti ih obrađuju kroz jasan radni tok statusa.
Grad kroz isti sustav objavljuje vijesti i obavijesti (radovi, akcije, zatvaranja ulica).

Semestralni projekt iz kolegija *Napredno web projektiranje web servisa*.

| | |
|---|---|
| **Problem** | Prijave završavaju u e-mailovima i pozivima bez povratne informacije; službe dobivaju duplikate bez točne lokacije. |
| **Korisnici** | građani (posjetitelji i registrirani korisnici), komunalni referenti, urednici, administrator |
| **Backend** | PHP 8.2, vlastita struktura (bez frameworka), MySQL/MariaDB, PDO |
| **Frontend** | React 19 + Vite, React Router, Leaflet + MapLibre (vektorska podloga [OpenFreeMap](https://openfreemap.org/) u bojama aplikacije), TipTap (uređivač teksta) |
| **Vlastiti API** | REST `/api/v1`, JSON (zadano) i XML (`?format=xml` ili `Accept: application/xml`) |
| **Vanjski servis** | [OpenStreetMap Nominatim](https://nominatim.org/) – koordinate ↔ adresa |

---

## Glavne funkcionalnosti

**Javni dio**
- početna stranica sa statistikom, kartom otvorenih problema, najnovijim prijavama i vijestima
- vijesti: popis, detalj, filtriranje po kategoriji, pretraga po naslovu/sadržaju, straničenje
- prijave: popis i prikaz na karti, filtri (status, kategorija, poredak), detalj s vremenskom crtom statusa
- statistika: udio po statusu, trend po mjesecima, prosječno vrijeme rješavanja po kategoriji, ljestvica građana
- registracija, prijava, profil (osobni podaci, promjena lozinke, moje prijave, obavijesti)

**Zatvorena petlja povratne informacije (MVP)**
- **prijava bez računa**: dovoljna je e-pošta (ime neobavezno); ograničenje 5 prijava/h po IP adresi
- **obavijesti e-poštom**: potvrda s brojem prijave, poruka pri svakoj promjeni statusa; isključivanje u profilu
  ili poveznicom iz poruke (za prijave bez računa, potpisana poveznica)
- **usmjeravanje nadležnoj službi**: kategorija ima službu i njezinu adresu e-pošte; nova prijava stiže službi
  e-poštom, a referentima te službe kao obavijest; referent zadano vidi red prijava svoje službe („Moja služba”)
- provjera stanja po broju prijave na početnoj stranici

**Prijava problema**
- odabir lokacije klikom na kartu, pretragom adrese ili GPS-om → **adresa se dohvaća automatski (Nominatim)**
- **otkrivanje duplikata**: prikaz otvorenih prijava u krugu od 150 m prije slanja, uz mogućnost „I mene muči”
- do 4 fotografije, anonimna prijava, praćenje i obavijesti o svakoj promjeni
- **fotografije prije/poslije** (referent dodaje fotografiju rješenja), službeni odgovori referenata
- gamifikacija: bodovi i značke za aktivne građane

**Administracija (CMS)**
- vijesti: uređivač obogaćenog teksta, nacrt / objava / **zakazana objava** / povlačenje, slika (prijenos, zamjena, uklanjanje), brisanje uz potvrdu
- kategorije vijesti i kategorije prijava (boja, ikona, nadležna služba, aktivacija)
- korisnici: pretraga, promjena uloge, dodjela službe referentu, aktivacija/deaktivacija
- red prijava za referente (prioritet, dodjela, označavanje duplikata), zapisnik aktivnosti

## Korisničke uloge

| Uloga | Ovlasti |
|---|---|
| Posjetitelj | Pregled objavljenih vijesti, prijava, karte i statistike |
| Registrirani korisnik (`korisnik`) | + prijava problema, glasanje, komentari, praćenje, upravljanje vlastitim profilom; uređivanje/brisanje vlastite prijave dok je u statusu „Nova” |
| Komunalni referent (`referent`) | + promjena statusa i prioriteta, dodjela, duplikati, službeni odgovori, fotografije rješenja, moderacija komentara |
| Urednik (`urednik`) | + izrada i uređivanje **vlastitih** vijesti |
| Administrator (`administrator`) | sve navedeno + sve vijesti, kategorije, korisnici i uloge, brisanje prijava, zapisnik aktivnosti |

Registracijom se uvijek dodjeljuje uloga `korisnik`. Ovlasti se provjeravaju **na backendu** pri svakom zahtjevu
(`backend/src/Core/Permissions.php`), a korisnik se svakim zahtjevom ponovno učitava iz baze – deaktivacija računa
ili promjena lozinke odmah poništava već otvorene sesije.

---

## Pokretanje

### Potrebno
- **PHP 8.2+** s ekstenzijama: `pdo_mysql`, `mbstring`, `fileinfo`, `curl`, `dom`, `xmlwriter`, `json`, `session`
- **MySQL 8** ili **MariaDB 10.4+** (npr. iz XAMPP-a)
- **Node.js 20+** i npm (samo za frontend)
- Backend nema Composer ovisnosti. Frontend ovisnosti navedene su u `frontend/package.json`.

### 1. Konfiguracija
```bash
cp backend/config/config.example.php backend/config/config.php
```
U `config.php` upišite pristup bazi (`db.*`). Datoteka je u `.gitignore` i ne objavljuje se.

E-pošta (`mail.*`): zadano `transport => 'log'` – poruke se ne šalju nego spremaju kao `.eml` u `backend/storage/mail`
(otvaraju se u bilo kojem klijentu e-pošte). Za pravo slanje postavite `transport => 'smtp'` i `mail.smtp.*`
(npr. [Mailpit](https://mailpit.axllent.org/) u razvoju: `localhost:1025`). `app.frontend_url` je adresa sučelja za
poveznice u porukama (u razvoju `http://localhost:5173`).

### 2. Baza i testni podaci
```bash
php backend/bin/setup.php                      # nasumične lozinke testnih računa ispisuju se na kraju
php backend/bin/setup.php --password=Lozinka1  # ili zadana lozinka za sve testne račune
```
Skripta izrađuje bazu i tablice (`backend/database/schema.sql`) te izmišljene testne podatke: 11 korisnika u svim ulogama
(uključujući jedan deaktivirani račun), 9 vijesti (objavljene, nacrt, povučena, zakazana), 9 kategorija prijava i 22 prijave
u svim statusima s poviješću, glasovima, komentarima i obavijestima. Pristupni podaci testnih računa predaju se kroz LMS.

Postojeću bazu (bez brisanja podataka) na novu verziju nadogradite migracijama:
```bash
php backend/bin/migrate.php    # primjenjuje backend/database/migrations/*.sql, svaku samo jednom
```

### 3. Backend (API)
```bash
php -S 127.0.0.1:8000 -t backend/public backend/public/index.php
```
S XAMPP-om na Windowsima: `C:\xampp\php\php.exe -S 127.0.0.1:8000 -t backend/public backend/public/index.php`.
Alternativno, Apache `DocumentRoot` usmjerite na `backend/public` (priložen je `.htaccess`).

### 4. Frontend
```bash
cd frontend
npm install
npm run dev        # razvoj: http://localhost:5173 (prosljeđuje /api i /media na :8000)
npm run build      # produkcija: build u backend/public/dist, aplikacija na http://127.0.0.1:8000
```

### 5. Testovi
```bash
php backend/tests/unit.php                                # jedinični testovi
php backend/tests/api.php http://127.0.0.1:8000 Lozinka1  # integracijski testovi API-ja (poslužitelj mora raditi)
```

### Demonstracija kvara vanjskog servisa
U `config.php` postavite `geocoder.mode` na `'fail'` (servis nedostupan) ili `'malformed'` (odgovor bez očekivanih polja).
Aplikacija tada prikazuje razumljivu poruku i omogućuje ručni unos adrese. Na javnoj instalaciji obavezno postavite
`session.secure = true` i koristite HTTPS.

---

## Struktura projekta

```
backend/
  public/            index.php (jedina ulazna točka), .htaccess, dist/ (build frontenda)
  src/
    Core/            Router, Request, Response, Database, Session, Auth, Csrf, Permissions, Validator, RateLimiter
    Controllers/     HTTP sloj – validacija ulaza, provjera ovlasti, odgovor
    Repositories/    pristup bazi (samo pripremljeni upiti)
    Services/        Geocoder (Nominatim), ImageStorage, Notifier, Mailer, ReportMailer, ActivityLog
    Support/         HtmlSanitizer, JsonSchemaValidator, Paginator, Str
    routes.php       popis API ruta
  config/            config.example.php (config.php nije u repozitoriju)
  database/          schema.sql
  bin/setup.php      izrada baze i testnih podataka
  bin/migrate.php    nadogradnja postojeće baze (database/migrations)
  schemas/           JSON Scheme + valjani/nevaljani primjeri
  storage/uploads/   prenesene slike (izvan javnog direktorija)
  tests/             unit.php, api.php
frontend/src/
  api/               klijent za vlastiti API (CSRF, pogreške), useApi hook
  components/        Layout, karte, kartice, uređivač, zajednički UI
  pages/             javne stranice i admin/
docs/                API.md, ER-dijagram.md, TESTIRANJE.md, IDEJE.md
```

## Dokumentacija

- [docs/API.md](docs/API.md) – sve krajnje točke s ovlastima, parametrima, primjerima i pogreškama
- [docs/ER-dijagram.md](docs/ER-dijagram.md) – model baze i pravila brisanja
- [docs/INTEGRACIJA.md](docs/INTEGRACIJA.md) – integracija s Nominatimom
- [docs/TESTIRANJE.md](docs/TESTIRANJE.md) – testni scenariji s očekivanim i dobivenim rezultatom
- [docs/IDEJE.md](docs/IDEJE.md) – prijedlozi daljnjih nadogradnji

## Sigurnost (sažetak)

- lozinke: `password_hash()` / `password_verify()`, automatski rehash; ograničenje pokušaja prijave (5 / 15 min)
- svi SQL upiti su pripremljeni s vezanim parametrima (`PDO::ATTR_EMULATE_PREPARES = false`)
- CSRF token (`X-CSRF-Token`) za sve zahtjeve koji mijenjaju podatke; kolačić sesije `HttpOnly`, `SameSite=Lax`
- novi ID sesije nakon prijave, potpuno uništavanje sesije pri odjavi
- HTML iz uređivača sanitizira se whitelistom (`HtmlSanitizer`); React escapira sav ostali izlaz
- prijenos slika: provjera veličine, stvarnog MIME tipa (`finfo`) i `getimagesize`; nasumično ime; spremanje izvan
  javnog direktorija; posluživanje s fiksnim `Content-Type` i `nosniff` – datoteke se nikad ne izvršavaju
- pogreške se zapisuju u `storage/logs`, korisnik dobiva samo općenitu poruku
- XML se samo generira (`XMLWriter`), ne parsira se korisnički XML; HTML se parsira s `LIBXML_NONET`

## Korištenje AI alata

Pri izradi je korišten AI asistent Claude (Anthropic) za planiranje strukture, generiranje dijelova koda,
pisanje testova i dokumentacije. Sav kod je pregledan, pokrenut i testiran (vidi `docs/TESTIRANJE.md`).
U AI alate nisu unošene lozinke, API ključevi ni stvarni osobni podaci.
