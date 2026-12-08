# KvartFix REST API – v1

Osnovna adresa: `http://127.0.0.1:8000/api/v1`

## Opća pravila

**Format.** Zadani format je JSON (`Content-Type: application/json; charset=utf-8`). Svi odgovori dostupni su i u
XML-u: `?format=xml` ili zaglavlje `Accept: application/xml`. Tijela zahtjeva šalju se kao JSON
(`Content-Type: application/json`), osim prijenosa slika (`multipart/form-data`).

**Struktura uspješnog odgovora**
```json
{ "data": { ... } }                                   // jedan zapis
{ "data": [ ... ], "meta": { "page": 1, "perPage": 10, "total": 42, "totalPages": 5 } }   // popis
```
**Struktura pogreške** (uvijek ista):
```json
{ "error": { "code": "VALIDATION_ERROR", "message": "Neki podaci nisu ispravni.", "details": { "title": "Polje „Naslov” mora imati najmanje 5 znakova." } } }
```

**Statusni kodovi**

| Kod | Značenje |
|---|---|
| `200` | uspjeh |
| `201` | zapis je stvoren |
| `204` | uspjeh bez tijela (brisanje, odjava) |
| `400` | neispravni podaci (`VALIDATION_ERROR`, `BAD_REQUEST`) – `details` sadrži pogreške po poljima |
| `401` | potrebna prijava (`UNAUTHORIZED`, `INVALID_CREDENTIALS`) |
| `403` | nema ovlasti (`FORBIDDEN`), neispravan CSRF token (`CSRF_INVALID`), deaktiviran račun (`ACCOUNT_DISABLED`) |
| `404` | zapis ne postoji ili nije javno dostupan (`NOT_FOUND`) |
| `405` | metoda nije dopuštena (zaglavlje `Allow`) |
| `409` | sukob s postojećim stanjem (`CONFLICT`) – npr. postojeći e-mail, kategorija sadrži vijesti |
| `415` | tijelo nije JSON |
| `429` | previše zahtjeva (`TOO_MANY_REQUESTS`) |
| `500` | pogreška poslužitelja – bez internih detalja |
| `502` / `503` | vanjski servis vratio neočekivan odgovor / nije dostupan |

**Autentifikacija.** Sesija u kolačiću `KVARTFIX_SID` (`HttpOnly`, `SameSite=Lax`). Svaki zahtjev koji mijenja podatke
(`POST`, `PATCH`, `DELETE`) mora poslati zaglavlje **`X-CSRF-Token`** s tokenom iz `GET /auth/me` (ili iz odgovora prijave).

Primjer s cURL-om:
```bash
B=http://127.0.0.1:8000/api/v1
TOKEN=$(curl -s -c jar -b jar $B/auth/me | sed -E 's/.*"csrfToken":"([a-f0-9]+)".*/\1/')
curl -s -c jar -b jar -X POST $B/auth/prijava -H "X-CSRF-Token: $TOKEN" -H "Content-Type: application/json" \
     -d '{"email":"ana@kvartfix.test","password":"…"}'
# token se nakon prijave mijenja – novi je u odgovoru (data.csrfToken)
```

**Oznake ovlasti** u nastavku: 🌐 javno · 👤 prijavljeni korisnik · 🛠️ referent ili administrator · ✍️ urednik ili administrator · 🔑 administrator

**Straničenje** (svi popisi): `page` (≥ 1, zadano 1), `perPage` (zadano ovisi o popisu, max 50–100).

---

## Autentifikacija i profil

### `GET /auth/me` 🌐
Trenutni korisnik (ili `null`), njegove ovlasti i CSRF token.
```json
{ "data": { "user": { "id": 6, "firstName": "Ana", "lastName": "Primjerić", "displayName": "Ana P.", "email": "ana@kvartfix.test",
  "role": "korisnik", "roleName": "Registrirani korisnik", "isActive": true, "points": 90, … },
  "permissions": ["reports.create"], "csrfToken": "9f3c…" } }
```

### `POST /auth/registracija` 🌐
Tijelo (provjera JSON Schemom [`register.schema.json`](../backend/schemas/register.schema.json), dodatna polja nisu dopuštena):

| Polje | Tip | Pravila |
|---|---|---|
| `email` | string | obavezno, ispravan e-mail, jedinstven |
| `password` | string | obavezno, 8–72 znaka, barem jedno slovo i znamenka |
| `passwordConfirm` | string | obavezno, jednako `password` |
| `firstName`, `lastName` | string | obavezno, 2–60 znakova |
| `neighborhood` | string\|null | do 100 znakova |

Odgovor `201` – kao `/auth/me` (korisnik je odmah prijavljen, uloga je uvijek `korisnik`).
Pogreške: `400` (neispravni podaci ili poslano polje `role`), `409` (e-mail postoji), `429` (više od 10 registracija/h s istog IP-a).

### `POST /auth/prijava` 🌐
`{ "email": "ana@kvartfix.test", "password": "…" }` → `200` kao `/auth/me` (novi ID sesije i novi CSRF token).
Pogreške: `400`, `401 INVALID_CREDENTIALS` (ista poruka za nepostojeći e-mail i pogrešnu lozinku), `403 ACCOUNT_DISABLED`,
`429` (5 neuspjelih pokušaja u 15 minuta).

### `POST /auth/odjava` 👤
`204` – sesija je uništena, kolačić obrisan.

### `PATCH /profil` 👤
`{ "firstName": "Ana", "lastName": "Primjerić", "neighborhood": "Trešnjevka", "emailNotifications": false }` → `200` s korisnikom.
`emailNotifications` (neobavezno) uključuje ili isključuje obavijesti e-poštom (potvrda prijave, promjena statusa).
Druga polja (npr. `role`, `email`) → `400`.

### `PATCH /profil/lozinka` 👤
`{ "currentPassword": "…", "newPassword": "…", "newPasswordConfirm": "…" }` → `200 { "message": "…", "csrfToken": "…" }`.
Sve ostale sesije korisnika se poništavaju. Pogreške: `400` (pogrešna trenutna lozinka, slaba nova lozinka), `401`, `429`.

---

## Vijesti

Javne krajnje točke vraćaju **samo objavljene** vijesti: `status = 'published'` i `published_at <= NOW()`.
Nacrti, povučene i zakazane vijesti ne vide se ni na webu ni kroz API (`404`).

### `GET /vijesti` 🌐
| Parametar | Opis |
|---|---|
| `q` | pretraga naslova, sažetka i sadržaja (do 100 znakova) |
| `kategorija` | ID ili slug kategorije |
| `istaknute` | `1` = samo istaknute |
| `page`, `perPage` | straničenje (zadano 9, max 50) |

```bash
curl "$B/vijesti?kategorija=radovi-i-promet&q=rasvjeta&page=1"
```
```json
{ "data": [ { "id": 5, "title": "Zamjena javne rasvjete LED svjetiljkama na Trešnjevci",
    "slug": "zamjena-javne-rasvjete-led-svjetiljkama-na-tresnjevci", "summary": "…",
    "category": { "id": 2, "name": "Radovi i promet", "slug": "radovi-i-promet" },
    "author": { "id": 4, "name": "Petra Novinić" }, "image": null, "isFeatured": false,
    "publishedAt": "2026-11-27T19:55:31+01:00", "readingMinutes": 1 } ],
  "meta": { "page": 1, "perPage": 9, "total": 1, "totalPages": 1 } }
```

### `GET /vijesti/{id|slug}` 🌐
Detalj s punim sadržajem (`content`, sanitizirani HTML) i do 3 povezane vijesti (`related`). `404` ako ne postoji ili nije objavljena.

### `GET /admin/vijesti` ✍️
Popis za CMS. Urednik vidi **samo vlastite** vijesti, administrator sve. Parametri: `status` (`draft|published|withdrawn`),
`q`, `kategorija`, `page`, `perPage`. Stavke sadrže i `status`, `createdAt`, `updatedAt`, `updatedBy`;
`meta.statusCounts` daje broj po statusu.

### `GET /admin/vijesti/{id}` ✍️
Bilo koja vijest (uključujući nacrte). Urednik – samo vlastita (`403` za tuđu).

### `POST /vijesti` ✍️
Tijelo (JSON Schema [`news.create.schema.json`](../backend/schemas/news.create.schema.json)):

| Polje | Tip | Pravila |
|---|---|---|
| `title` | string | 5–200 |
| `summary` | string | 10–500 |
| `content` | string (HTML) | obavezno; sanitizira se whitelistom; najmanje 20 znakova teksta |
| `categoryId` | integer | postojeća kategorija |
| `status` | string | `draft` (zadano) ili `published` |
| `isFeatured` | boolean | |
| `publishedAt` | string\|null | ISO 8601; budući datum = zakazana objava |

```json
{ "title": "Zatvaranje Savske ceste", "summary": "Zbog radova na tramvajskoj pruzi…", "content": "<p>Od ponedjeljka…</p>", "categoryId": 2, "status": "draft" }
```
Odgovor `201` s vijesti (admin prikaz). Sustav bilježi autora, vrijeme izrade i izmjene. Pogreške: `400`, `401`, `403`.

### `PATCH /vijesti/{id}` ✍️
Djelomična izmjena istih polja + `status: "withdrawn"`. Primjeri:
```json
{ "status": "published" }      // objava (published_at = sada ako nije zadan)
{ "status": "withdrawn" }      // povlačenje iz javnog prikaza
{ "title": "Novi naslov" }     // slug se automatski ažurira
```
Pogreške: `400`, `401`, `403` (urednik i tuđa vijest), `404`.

### `DELETE /vijesti/{id}` ✍️
`204`. Briše vijest i njezinu sliku. (Sučelje traži potvrdu korisnika.) Pogreške: `401`, `403`, `404`.

### `POST /vijesti/{id}/slika` ✍️
`multipart/form-data`, polje `image` (JPG/PNG/WebP, do 5 MB). Postojeća slika se zamjenjuje i briše. `200` s vijesti.
Pogreške: `400` (nedopušten tip, prevelika datoteka, nije slika), `403`, `404`.

### `DELETE /vijesti/{id}/slika` ✍️
`204`. `404` ako vijest nema sliku.

---

## Kategorije vijesti

### `GET /kategorije` 🌐
```json
{ "data": [ { "id": 2, "name": "Radovi i promet", "slug": "radovi-i-promet", "description": "…", "newsCount": 2 } ] }
```
`newsCount` broji samo objavljene vijesti. Za urednike/administratore dodaje se `totalCount`.

### `POST /kategorije` 🔑 · `PATCH /kategorije/{id}` 🔑
`{ "name": "Kultura", "description": "…" }` → `201` / `200`. `400` ako naziv već postoji.

### `DELETE /kategorije/{id}` 🔑
`204`. **`409` ako kategorija sadrži vijesti** – potrebno ih je prije premjestiti ili obrisati (u bazi `ON DELETE RESTRICT`).

---

## Korisnici i uloge

### `GET /korisnici` 🔑
Parametri: `q` (ime, prezime, e-mail), `uloga` (`korisnik|referent|urednik|administrator`), `aktivan` (`1|0`), `page`, `perPage`.

### `PATCH /korisnici/{id}` 🔑
`{ "roleId": 3 }`, `{ "isActive": false }` i/ili `{ "department": "Gradski ured za promet" }` → `200`.
`department` je služba referenta (prazan niz uklanja službu); referent tada prima obavijesti o novim prijavama iz
kategorija te službe i može filtrirati `GET /prijave?sluzba=moja`.
Deaktivacija odmah poništava sve otvorene sesije korisnika. Pogreške: `400`, `403`, `404`,
`409` (administrator ne može deaktivirati sebe ni sebi ukloniti ulogu; mora ostati barem jedan aktivni administrator).

### `GET /uloge` 🔑
Popis uloga s opisima.

### `GET /ljestvica` 🌐
Deset najaktivnijih građana (bodovi, značka). Prikazuje se samo skraćeno ime („Ana P.”).

---

## Prijave problema

### `GET /prijave` 🌐
| Parametar | Opis |
|---|---|
| `q` | pretraga naslova, opisa i adrese |
| `status` | `nova`, `potvrdena`, `u_tijeku`, `rijesena`, `odbijena`, više odvojenih zarezom, ili `otvorene` |
| `kategorija` | ID ili slug |
| `prioritet` | `niska|srednja|visoka|hitna` |
| `sort` | `newest` (zadano), `oldest`, `votes`, `priority`, `updated` |
| `moje=1` | samo prijave prijavljenog korisnika (👤) |
| `dodijeljene=1` | samo prijave dodijeljene meni (🛠️) |
| `bbox` | `minLng,minLat,maxLng,maxLat` – prijave unutar pravokutnika |
| `page`, `perPage` | zadano 12, max 60 |

```json
{ "data": [ { "id": 8, "title": "Slomljena ljuljačka na igralištu", "description": "…", "status": "u_tijeku", "statusLabel": "U tijeku",
    "priority": "visoka", "category": { "id": 8, "name": "Dječja igrališta", "slug": "djecja-igralista", "color": "#ec4899", "icon": "🛝", "department": "Zrinjevac" },
    "location": { "lat": 45.81597, "lng": 15.9832, "address": "Park Ribnjak, Zagreb", "addressSource": "geocoder" },
    "author": { "id": 8, "name": "Maja D." }, "isAnonymous": false, "isOwner": false, "assignedTo": null, "duplicateOf": null,
    "votesCount": 5, "commentsCount": 0, "thumbnail": null, "createdAt": "…", "updatedAt": "…", "resolvedAt": null } ],
  "meta": { "page": 1, "perPage": 12, "total": 22, "totalPages": 2 } }
```
Kod anonimnih prijava `author` je `null` (osim za autora i referente). `assignedTo` vide samo referenti.

`sluzba=moja` 🛠️ – samo prijave iz kategorija za koje je nadležna služba prijavljenog referenta
(`400` ako referentu nije dodijeljena služba).

### `GET /prijave/karta` 🌐
Isti filtri kao popis, lagani zapisi za kartu (do 1500): `id, title, status, priority, lat, lng, votesCount, category`.

### `GET /prijave/blizu` 🌐
Otvorene prijave u radijusu – za upozorenje o duplikatu. Parametri: `lat`, `lng` (obavezno), `radius` (10–2000 m, zadano 150),
`kategorija` (ID), `osim` (ID prijave koju treba izostaviti). Stavke sadrže `distance` u metrima. `400` za neispravne koordinate.

### `GET /prijave/{id}` 🌐
Detalj + `images` (`kind`: `prijava|rjesenje`), `history` (vremenska crta statusa), `followersCount`, `hasVoted`, `isFollowing`,
`allowedTransitions` (za referente), `canEdit`, `canDelete`. `404` ako ne postoji.
`isGuest` označava prijavu bez računa; `reporterEmail` (kontakt građanina) vidi samo referent ili administrator, inače `null`.

### `POST /prijave` 🌐 (prijavljeni korisnik ili građanin bez računa)
Tijelo – JSON Schema [`report.create.schema.json`](../backend/schemas/report.create.schema.json)
(primjeri: [valjan](../backend/schemas/examples/report.valid.json), [nevaljan](../backend/schemas/examples/report.invalid.json)):

| Polje | Tip | Pravila |
|---|---|---|
| `title` | string | 5–150 |
| `description` | string | 10–2000 |
| `categoryId` | integer | aktivna kategorija |
| `lat` / `lng` | number | −90..90 / −180..180 |
| `address` | string\|null | do 255 |
| `addressSource` | `geocoder`\|`manual`\|null | |
| `isAnonymous` | boolean | |
| `reporterEmail` | string | **obavezno bez računa**, ispravna e-pošta; prijavljeni korisnik ga ne šalje (`400`) |
| `reporterName` | string\|null | bez računa, neobavezno, do 80; prikazuje se uz prijavu |

Odgovor `201` (status `nova`; prijavljeni autor automatski prati prijavu i dobiva +10 bodova).
Prijava bez računa u odgovoru dobiva **jednokratni `guestToken`** (za fotografije, vidi niže).
Nakon spremanja: potvrda s brojem prijave na e-poštu autora, poruka na adresu nadležne službe (kategorija)
i obavijest referentima te službe. Pogreške: `400`, `429` (10 prijava/h po korisniku, 5/h po IP adresi bez računa).

Nevaljani primjer → `400`:
```json
{ "error": { "code": "VALIDATION_ERROR", "message": "Neki podaci nisu ispravni.", "details": {
  "description": "Obavezno polje nedostaje.", "title": "Najmanje 5 znakova.", "categoryId": "Očekivani tip: integer.",
  "lat": "Najveća dopuštena vrijednost je 90.", "status": "Polje nije dopušteno." } } }
```

### `PATCH /prijave/{id}` 👤 / 🛠️
- **autor** (samo dok je status `nova`): `title`, `description`, `categoryId`, `lat`, `lng`, `address`, `addressSource`
- **referent/administrator**: `status` + `note`, `priority`, `assignedTo` (ID referenta ili `null`), `duplicateOf` (ID izvorne prijave), `categoryId`

Dopušteni prijelazi statusa:

| Iz | U |
|---|---|
| `nova` | `potvrdena`, `u_tijeku`, `rijesena`, `odbijena` |
| `potvrdena` | `u_tijeku`, `rijesena`, `odbijena` |
| `u_tijeku` | `rijesena`, `potvrdena`, `odbijena` |
| `rijesena` | `u_tijeku` (ponovno otvaranje) |
| `odbijena` | `nova`, `potvrdena` |

```json
{ "status": "u_tijeku", "note": "Ekipa je upućena na lokaciju.", "priority": "visoka", "assignedTo": 2 }
{ "duplicateOf": 1 }    // prijava postaje "odbijena", pratitelji prelaze na izvornu prijavu
```
Promjena statusa (u transakciji) zapisuje povijest, šalje obavijesti pratiteljima i bilježi se u zapisnik.
Nakon spremanja šalje se poruka e-poštom svim pratiteljima koji to žele i građaninu bez računa (ako se nije odjavio).
Pogreške: `400` (nedopušten prijelaz, odbijanje bez razloga, neispravan referent), `401`, `403` (građanin mijenja status;
uređivanje tuđe ili već obrađene prijave), `404`.

### `DELETE /prijave/{id}` 👤 / 🔑
Autor dok je status `nova`, inače samo administrator. `204`.

### `POST /prijave/{id}/slike` 👤 / 🛠️
`multipart/form-data`: `images[]` (jedna ili više datoteka), `kind` = `prijava` (autor dok je prijava otvorena, ili referent)
ili `rjesenje` (samo referent). Najviše 4 po vrsti; JPG/PNG/WebP do 5 MB. `201` s popisom slika.
Bez računa: zaglavlje `X-Report-Token: <guestToken>`, samo `kind=prijava`, dok je prijava `nova` i najviše 2 h nakon slanja.
Pogreške: `400` (tip, veličina, broj), `401` (bez prijave i bez ispravnog tokena), `403`.

### `POST /prijave/{id}/odjava-obavijesti` 🌐
`{ "potpis": "<64 heksadecimalna znaka iz poveznice u poruci>" }` → `200 { "unsubscribed": true }`.
Građanin bez računa isključuje obavijesti e-poštom za tu prijavu. Potpis je HMAC izveden iz tajne koja postoji samo
u bazi, pa se ne može pogoditi. Pogreške: `403` (pogrešan potpis ili prijava s računom), `404`.

### `DELETE /prijave/{id}/slike/{imageId}` 👤 / 🛠️
`204`. Autor smije brisati fotografije svoje prijave dok je `nova`.

### `POST /prijave/{id}/glas` 👤 · `DELETE /prijave/{id}/glas` 👤
„I mene muči”. `200 { "votesCount": 6, "hasVoted": true, "isFollowing": true }`.
`409` za vlastitu prijavu ili zatvorenu prijavu.

### `POST /prijave/{id}/pracenje` 👤 · `DELETE /prijave/{id}/pracenje` 👤
`200 { "isFollowing": true, "followersCount": 4 }`.

### `GET /prijave/{id}/komentari` 🌐
Skriveni komentari vidljivi su samo moderatorima (🛠️).

### `POST /prijave/{id}/komentari` 👤
`{ "body": "Potvrđujem, i dalje je tako.", "isOfficial": false }` → `201`. `isOfficial: true` samo za referente (`403` inače).
`429` – više od 20 komentara u 10 minuta.

### `PATCH /komentari/{id}` 🛠️
`{ "isHidden": true }` – moderacija. `200`.

### `DELETE /komentari/{id}` 👤 / 🛠️
Autor komentara ili moderator. `204`.

### `GET /statistika` 🌐
```json
{ "data": { "total": 22, "open": 13, "byStatus": { "nova": 6, "potvrdena": 3, "u_tijeku": 4, "rijesena": 7, "odbijena": 2 },
  "last30Days": { "created": 14, "resolved": 1 }, "activeCitizens": 5, "avgResolutionHours": 122,
  "byCategory": [ { "id": 1, "name": "Ceste i nogostupi", "total": 4, "open": 3, "resolved": 1, "avgResolutionHours": 70, … } ],
  "monthly": [ { "month": "2026-11", "created": 12, "resolved": 1 } ],
  "topAreas": [ { "area": "Zagreb", "total": 22 } ] } }
```

---

## Kategorije prijava

### `GET /kategorije-prijava` 🌐
Aktivne kategorije s brojem prijava (`reportsCount`, `openCount`). `?sve=1` za administratora uključuje i neaktivne.

### `POST /kategorije-prijava` 🔑 · `PATCH /kategorije-prijava/{id}` 🔑
```json
{ "name": "Javni prijevoz", "description": "Stajališta, nadstrešnice", "color": "#0ea5e9", "icon": "sign",
  "department": "Gradski ured za promet", "departmentEmail": "promet@kvartfix.test", "isActive": true }
```
`color` mora biti `#RRGGBB`; `icon` je naziv ikone iz sučelja (`road`, `lamp`, `bin`, `tree`, `swing`, `drop`, `sign`,
`spray`, `dots`). `departmentEmail` je adresa na koju stiže svaka nova prijava iz kategorije; vidi je samo administrator.
Pogreške: `400`, `403`, `404`.

### `DELETE /kategorije-prijava/{id}` 🔑
`204`; **`409` ako kategorija ima prijava** (umjesto brisanja koristi se `isActive: false`).

---

## Geolokacija (posrednik prema Nominatimu)

### `GET /geo/adresa?lat=&lng=` 🌐
Koordinate → adresa. Odgovor sadrži `fetchedAt` (vrijeme zadnjeg uspješnog dohvaćanja) i `cached`. Vidi [INTEGRACIJA.md](INTEGRACIJA.md).
Pogreške: `400`, `404` (točka bez adrese), `429` (60/min po IP-u), `502`, `503`.

### `GET /geo/pretraga?q=` 🌐
Adresa → do 5 rezultata `{ label, lat, lng, type }` (ograničeno na Hrvatsku). `q` 3–150 znakova.

---

## Obavijesti korisnika

### `GET /notifikacije` 👤
Zadnjih 30 obavijesti + `meta.unread`.

### `PATCH /notifikacije/{id}` 👤
Označava vlastitu obavijest pročitanom. `204`; `404` za tuđu ili nepostojeću.

### `POST /notifikacije/procitaj-sve` 👤
`204`.

---

## Administracija

### `GET /admin/pregled` 🛠️ ✍️ 🔑
Sažetak prilagođen ulozi: `reports` (nove, u obradi, hitne, dodijeljene meni, starije od 7 dana), `news` (po statusu), `users`.

### `GET /admin/referenti` 🛠️
Aktivni referenti i administratori – za dodjelu prijava.

### `GET /admin/aktivnosti` 🔑
Zapisnik aktivnosti (objave, povlačenja, brisanja, promjene statusa i uloga, deaktivacije…) sa straničenjem.
