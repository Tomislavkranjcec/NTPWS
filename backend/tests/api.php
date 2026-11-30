<?php
declare(strict_types=1);

/**
 * Integracijski testovi API-ja – scenariji iz uputa (poglavlje 13).
 * Pokretanje (poslužitelj mora raditi, baza napunjena s --password=Demo1234):
 *   php backend/tests/api.php [http://127.0.0.1:8000] [lozinka]
 *
 * Test stvara vlastite zapise (korisnik, vijest, prijava) i na kraju ih briše gdje je moguće.
 */

require __DIR__ . '/lib.php';

$BASE = rtrim($argv[1] ?? 'http://127.0.0.1:8000', '/') . '/api/v1';
$PASS = $argv[2] ?? 'Demo1234';

final class Client
{
    private string $jar;
    public ?string $csrf = null;

    public function __construct(private string $base)
    {
        $this->jar = tempnam(sys_get_temp_dir(), 'kf');
        $this->csrf = $this->req('GET', '/auth/me')['body']['data']['csrfToken'] ?? null;
    }

    /** @return array{status:int, body:mixed, headers:string} */
    public function req(string $method, string $path, mixed $json = null, ?array $multipart = null, bool $csrf = true): array
    {
        $ch = curl_init($this->base . $path);
        $headers = ['Accept: application/json'];
        if ($csrf && $method !== 'GET' && $this->csrf) {
            $headers[] = 'X-CSRF-Token: ' . $this->csrf;
        }
        $opts = [
            CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true,
            CURLOPT_COOKIEJAR => $this->jar, CURLOPT_COOKIEFILE => $this->jar, CURLOPT_TIMEOUT => 20,
        ];
        if ($json !== null) {
            $headers[] = 'Content-Type: application/json';
            $opts[CURLOPT_POSTFIELDS] = is_string($json) ? $json : json_encode($json);
        } elseif ($multipart !== null) {
            $opts[CURLOPT_POSTFIELDS] = $multipart;
        }
        $opts[CURLOPT_HTTPHEADER] = $headers;
        curl_setopt_array($ch, $opts);
        $raw = (string) curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $hsize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        $body = substr($raw, $hsize);
        $decoded = json_decode($body, true);
        return ['status' => $status, 'body' => $decoded ?? $body, 'headers' => substr($raw, 0, $hsize)];
    }

    public function login(string $email, string $password): int
    {
        $r = $this->req('POST', '/auth/prijava', ['email' => $email, 'password' => $password]);
        if (isset($r['body']['data']['csrfToken'])) {
            $this->csrf = $r['body']['data']['csrfToken'];
        }
        return $r['status'];
    }
}

$guest = new Client($BASE);

section('Javni pristup');
$r = $guest->req('GET', '/vijesti?perPage=50');
check('popis vijesti 200 + Content-Type JSON', $r['status'] === 200 && str_contains(strtolower($r['headers']), 'content-type: application/json'));
$statuses = array_unique(array_map(fn ($n) => $n['status'] ?? 'published', $r['body']['data']));
check('javni popis ne sadrži polje status (ni nacrte)', !isset($r['body']['data'][0]['status']));
check('straničenje – meta', isset($r['body']['meta']['totalPages'], $r['body']['meta']['total']));
$r = $guest->req('GET', '/vijesti?q=' . urlencode('nepostojeći-pojam-xyz'));
check('pretraga bez rezultata -> 200 i prazan popis', $r['status'] === 200 && $r['body']['data'] === []);
$r = $guest->req('GET', '/vijesti?kategorija=radovi-i-promet');
check('filtriranje po kategoriji', $r['status'] === 200 && array_reduce($r['body']['data'], fn ($c, $n) => $c && $n['category']['slug'] === 'radovi-i-promet', true));
$r = $guest->req('GET', '/vijesti/7');
check('neobjavljena (nacrt) vijest -> 404', $r['status'] === 404);
$r = $guest->req('GET', '/vijesti/najava-novi-modul-za-prijavu-problema-s-javnim-prijevozom');
check('zakazana (buduća) vijest -> 404', $r['status'] === 404);
$r = $guest->req('GET', '/prijave/999999');
check('nepostojeći zapis -> 404', $r['status'] === 404 && ($r['body']['error']['code'] ?? '') === 'NOT_FOUND');
$r = $guest->req('GET', '/kategorije?format=xml');
check('XML format (?format=xml)', $r['status'] === 200 && str_contains(strtolower($r['headers']), 'application/xml'));

section('Pristup bez prijave');
check('administracija bez prijave -> 401', $guest->req('GET', '/admin/pregled')['status'] === 401);
check('korisnici bez prijave -> 401', $guest->req('GET', '/korisnici')['status'] === 401);
check('POST vijesti bez prijave -> 401', $guest->req('POST', '/vijesti', ['title' => 'x'])['status'] === 401);
check('zahtjev bez CSRF tokena -> 403', $guest->req('POST', '/auth/prijava', ['email' => 'a@b.hr', 'password' => 'x'], null, false)['status'] === 403);

section('Registracija i prijava');
$email = 'test' . bin2hex(random_bytes(4)) . '@kvartfix.test';
$c = new Client($BASE);
$r = $c->req('POST', '/auth/registracija', ['email' => 'krivo', 'password' => 'a', 'passwordConfirm' => 'b', 'firstName' => 'A', 'lastName' => 'B']);
check('registracija s nevaljanim podacima -> 400 + pogreške po poljima', $r['status'] === 400 && isset($r['body']['error']['details']['email']));
$r = $c->req('POST', '/auth/registracija', ['email' => 'ana@kvartfix.test', 'password' => 'Lozinka123', 'passwordConfirm' => 'Lozinka123', 'firstName' => 'Ana', 'lastName' => 'Dupla']);
check('postojeći e-mail -> 409', $r['status'] === 409);
$r = $c->req('POST', '/auth/registracija', ['email' => $email, 'password' => 'Lozinka123', 'passwordConfirm' => 'Lozinka123', 'firstName' => 'Test', 'lastName' => 'Korisnik', 'role' => 'administrator']);
check('pokušaj registracije s ulogom -> 400', $r['status'] === 400);
$r = $c->req('POST', '/auth/registracija', ['email' => $email, 'password' => 'Lozinka123', 'passwordConfirm' => 'Lozinka123', 'firstName' => 'Test', 'lastName' => 'Korisnik']);
check('valjana registracija -> 201, uloga korisnik', $r['status'] === 201 && $r['body']['data']['user']['role'] === 'korisnik');
$c->csrf = $r['body']['data']['csrfToken'] ?? $c->csrf;
$myId = $r['body']['data']['user']['id'] ?? 0;

$w = new Client($BASE);
check('pogrešna lozinka -> 401', $w->login($email, 'Kriva123') === 401);
check('ispravna lozinka -> 200', $w->login($email, 'Lozinka123') === 200);

section('Korisnik pokušava povećati ovlasti');
$r = $c->req('PATCH', "/korisnici/{$myId}", ['roleId' => 4]);
check('promjena vlastite uloge -> 403', $r['status'] === 403);
$r = $c->req('PATCH', '/profil', ['firstName' => 'Test', 'lastName' => 'Korisnik', 'role' => 'administrator']);
check('ubacivanje uloge kroz profil -> 400', $r['status'] === 400);
check('korisnik ne može stvarati vijesti -> 403', $c->req('POST', '/vijesti', ['title' => 'Naslov vijesti', 'summary' => 'Sažetak vijesti', 'content' => '<p>dovoljno dugačak sadržaj vijesti</p>', 'categoryId' => 1])['status'] === 403);

section('Prijave problema (API)');
$r = $c->req('POST', '/prijave', json_decode((string) file_get_contents(__DIR__ . '/../schemas/examples/report.invalid.json'), true));
check('nevaljana prijava (JSON Schema) -> 400', $r['status'] === 400 && count($r['body']['error']['details']) >= 3);
$r = $c->req('POST', '/prijave', '{neispravan json');
check('neispravan JSON -> 400', $r['status'] === 400);
$r = $c->req('POST', '/prijave', json_decode((string) file_get_contents(__DIR__ . '/../schemas/examples/report.valid.json'), true));
check('valjana prijava -> 201', $r['status'] === 201 && $r['body']['data']['status'] === 'nova');
$reportId = $r['body']['data']['id'] ?? 0;
check('korisnik ne mijenja status -> 403', $c->req('PATCH', "/prijave/{$reportId}", ['status' => 'rijesena'])['status'] === 403);
check('glas za vlastitu prijavu -> 409', $c->req('POST', "/prijave/{$reportId}/glas")['status'] === 409);

$tmp = tempnam(sys_get_temp_dir(), 'kf') . '.jpg';
file_put_contents($tmp, '<?php echo "hack"; ?>');
$r = $c->req('POST', "/prijave/{$reportId}/slike", null, ['kind' => 'prijava', 'images[]' => new CURLFile($tmp, 'image/jpeg', 'slika.jpg')]);
check('prijenos nedopuštene datoteke (PHP kao .jpg) -> 400', $r['status'] === 400);
$png = tempnam(sys_get_temp_dir(), 'kf') . '.png';
file_put_contents($png, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='));
$r = $c->req('POST', "/prijave/{$reportId}/slike", null, ['kind' => 'prijava', 'images[]' => new CURLFile($png, 'image/png', 'slika.png')]);
check('prijenos ispravne slike -> 201', $r['status'] === 201);
$r = $c->req('POST', "/prijave/{$reportId}/slike", null, ['kind' => 'rjesenje', 'images[]' => new CURLFile($png, 'image/png', 'slika.png')]);
check('građanin ne dodaje fotografiju rješenja -> 403', $r['status'] === 403);

section('Komunalni referent');
$rf = new Client($BASE);
$rf->login('referent@kvartfix.test', $PASS);
$r = $rf->req('PATCH', "/prijave/{$reportId}", ['status' => 'odbijena']);
check('odbijanje bez razloga -> 400', $r['status'] === 400 && isset($r['body']['error']['details']['note']));
$r = $rf->req('PATCH', "/prijave/{$reportId}", ['status' => 'u_tijeku', 'note' => 'Ekipa je na terenu.', 'priority' => 'visoka']);
check('promjena statusa -> 200', $r['status'] === 200 && $r['body']['data']['status'] === 'u_tijeku');
$r = $c->req('GET', '/notifikacije');
check('autor dobiva obavijest o promjeni statusa', str_contains(json_encode($r['body']['data'][0] ?? [], JSON_UNESCAPED_UNICODE), 'U tijeku'));
$r = $rf->req('PATCH', "/prijave/{$reportId}", ['status' => 'nova']);
check('nedopušten prijelaz statusa -> 400', $r['status'] === 400);
check('referent nema pristup korisnicima -> 403', $rf->req('GET', '/korisnici')['status'] === 403);

section('Urednik i vijesti');
$ed = new Client($BASE);
$ed->login('urednik@kvartfix.test', $PASS);
$r = $ed->req('PATCH', '/vijesti/3', ['title' => 'Tuđa vijest – pokušaj izmjene']);
check('urednik mijenja tuđu vijest -> 403', $r['status'] === 403);
$r = $ed->req('POST', '/vijesti', ['title' => 'Testna vijest', 'summary' => 'Sažetak testne vijesti', 'content' => '<p>Sadržaj testne vijesti dovoljno dugačak.</p><script>alert(1)</script>', 'categoryId' => 1]);
check('stvaranje vijesti (nacrt) -> 201', $r['status'] === 201 && $r['body']['data']['status'] === 'draft');
check('HTML je sanitiziran', !str_contains($r['body']['data']['content'] ?? '', 'script'));
$newsId = $r['body']['data']['id'] ?? 0;
$slug = $r['body']['data']['slug'] ?? '';
check('nacrt nije javno dostupan -> 404', $guest->req('GET', "/vijesti/{$slug}")['status'] === 404);
$r = $ed->req('PATCH', "/vijesti/{$newsId}", ['status' => 'published']);
check('objava vijesti -> 200', $r['status'] === 200 && $r['body']['data']['status'] === 'published');
check('objavljena vijest javno dostupna -> 200', $guest->req('GET', "/vijesti/{$slug}")['status'] === 200);
$ed->req('PATCH', "/vijesti/{$newsId}", ['status' => 'withdrawn']);
check('povučena vijest nije javno dostupna -> 404', $guest->req('GET', "/vijesti/{$newsId}")['status'] === 404);
$r = $ed->req('DELETE', "/vijesti/{$newsId}");
check('brisanje vijesti -> 204 bez tijela', $r['status'] === 204 && $r['body'] === '');
check('kategorije ne može brisati urednik -> 403', $ed->req('DELETE', '/kategorije/1')['status'] === 403);

section('Administrator');
$ad = new Client($BASE);
$ad->login('admin@kvartfix.test', $PASS);
check('brisanje kategorije s vijestima -> 409', $ad->req('DELETE', '/kategorije/1')['status'] === 409);
$r = $ad->req('PATCH', "/korisnici/{$myId}", ['isActive' => false]);
check('deaktivacija korisnika -> 200', $r['status'] === 200 && $r['body']['data']['isActive'] === false);
check('deaktivirani korisnik u otvorenoj sesiji -> 401', $c->req('GET', '/notifikacije')['status'] === 401);
check('deaktivirani korisnik se ne može prijaviti -> 403', (new Client($BASE))->login($email, 'Lozinka123') === 403);
$r = $ad->req('DELETE', "/prijave/{$reportId}");
check('administrator briše prijavu -> 204', $r['status'] === 204);

section('Vanjski servis kroz vlastiti API');
$r = $guest->req('GET', '/geo/adresa?lat=999&lng=15');
check('nevaljane koordinate -> 400', $r['status'] === 400);

@unlink($tmp);
@unlink($png);
summary();
