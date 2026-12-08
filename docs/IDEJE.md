# Ideje za daljnji razvoj

Već ugrađeno (iznad obaveznog dijela): JSON + XML, zapisnik aktivnosti, ograničavanje broja zahtjeva, predmemorija,
otkrivanje duplikata, glasovi, praćenje i obavijesti, fotografije prije/poslije, zakazana objava vijesti,
javna statistika, gamifikacija, tamna tema.

Prijedlozi u nastavku poredani su po omjeru vrijednosti i truda.

## Brzo izvedivo (1–2 dana)

1. ~~**E-mail obavijesti**~~ – **ugrađeno** (potvrda prijave, promjena statusa, poruka službi; isključivanje u profilu).
   Preostaje: izbor „odmah / dnevni sažetak” i slanje iz reda poruka umjesto unutar zahtjeva.
2. **OpenAPI/Swagger dokumentacija** – `docs/openapi.yaml` + Swagger UI na `/api/docs`. Bonus iz uputa.
3. **GitHub Actions** – na svaki push: lint PHP-a, `unit.php`, MariaDB servis + `api.php`, `npm run build`. Bonus iz uputa.
4. **Vremenska prognoza uz radove** (Open-Meteo, bez ključa) – na vijestima o radovima prikaz prognoze za datum radova;
   na prijavama „Vodovod i odvodnja” upozorenje kad se najavljuje jaka kiša.
5. **QR kod za prijavu** – svaka prijava dobiva QR kod (npr. za naljepnicu na oštećenom stupu rasvjete);
   skeniranjem se otvara prijava i glasa „I mene muči”.
6. **Izvoz podataka** – CSV/GeoJSON izvoz prijava za administraciju i otvorene podatke grada.

## Srednje (3–5 dana)

7. **AI kategorizacija i provjera fotografije** – pri slanju prijave AI predlaže kategoriju i prioritet iz opisa i slike,
   upozorava na neprimjeren sadržaj ili lica/registracije na fotografiji (zamućivanje). Poziv ide kroz backend;
   ključ ostaje u `config.php`.
8. **„Moj kvart” pretplata** – korisnik nacrta područje na karti (ili odabere četvrt) i dobiva obavijesti o svim novim
   prijavama i radovima u njemu.
9. **SLA i eskalacija** – svaka kategorija ima rok rješavanja (npr. rasvjeta 3 dana); prijave koje probiju rok
   označavaju se crveno i eskaliraju voditelju službe; javna statistika pokazuje postotak riješenih u roku.
10. **Toplinska karta (heatmap)** – gustoća prijava po kategorijama i razdobljima; pomaže planirati obnovu cesta.
11. **Ocjena rješenja** – nakon statusa „Riješena” autor ocjenjuje rješenje (1–5) i može ponovno otvoriti prijavu
    ako problem nije stvarno riješen.
12. **Dvofaktorska autentifikacija (TOTP)** za referente i administratore. Bonus iz uputa.

## Veće (tjedan+)

13. **PWA i offline prijava** – instalacija na mobitel, fotografiranje kamerom, spremanje prijave bez signala i
    slanje kad se veza vrati; push obavijesti.
14. **Javni podaci i integracije** – uvoz radova iz gradskog GIS-a, prikaz zatvorenih ulica, API ključevi za
    vanjske partnere (komunalna poduzeća) s vlastitim ograničenjima.
15. **Verzioniranje vijesti** – povijest izmjena s usporedbom (diff) i vraćanjem prethodne verzije. Bonus iz uputa.
16. **Docker okruženje** – `docker compose up` podiže PHP-FPM, Nginx, MariaDB i Mailpit. Bonus iz uputa.
17. **Višejezičnost** (hr/en) za strance i turiste.
