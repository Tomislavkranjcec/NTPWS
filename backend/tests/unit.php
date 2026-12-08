<?php
declare(strict_types=1);

/**
 * Jedinični testovi ključne logike (bez HTTP-a).
 *   php backend/tests/unit.php
 * Geocoder testovi koriste bazu (predmemorija), ali NE zovu vanjski servis.
 */

require __DIR__ . '/../src/bootstrap.php';
require __DIR__ . '/lib.php';

use App\Core\Config;
use App\Core\HttpException;
use App\Core\Permissions;
use App\Core\Response;
use App\Core\Validator;
use App\Services\Geocoder;
use App\Services\Mailer;
use App\Services\ReportMailer;
use App\Support\HtmlSanitizer;
use App\Support\JsonSchemaValidator;
use App\Support\Str;

$schemas = __DIR__ . '/../schemas';

section('JSON Schema – nova prijava');
$valid = json_decode((string) file_get_contents("$schemas/examples/report.valid.json"));
$invalid = json_decode((string) file_get_contents("$schemas/examples/report.invalid.json"));
$errors = JsonSchemaValidator::validateFile($valid, "$schemas/report.create.schema.json");
check('valjani primjer prolazi', $errors === [], json_encode($errors, JSON_UNESCAPED_UNICODE));
$errors = JsonSchemaValidator::validateFile($invalid, "$schemas/report.create.schema.json");
check('nevaljani primjer ne prolazi', $errors !== []);
check('prijavljuje nedostajući opis', isset($errors['/description']));
check('prijavljuje prekratak naslov', isset($errors['/title']));
check('prijavljuje pogrešan tip kategorije', isset($errors['/categoryId']));
check('prijavljuje lat izvan raspona', isset($errors['/lat']));
check('odbija nedopušteno polje status', isset($errors['/status']));

section('JSON Schema – registracija');
$reg = json_decode('{"email":"a@b.hr","password":"Lozinka1","passwordConfirm":"Lozinka1","firstName":"Ana","lastName":"Anić","role":"administrator"}');
$errors = JsonSchemaValidator::validateFile($reg, "$schemas/register.schema.json");
check('polje role nije dopušteno pri registraciji', isset($errors['/role']));

section('Sanitizacija HTML-a');
$dirty = '<p onclick="x()">Tekst</p><script>alert(1)</script><img src=x onerror=alert(1)><a href="javascript:alert(1)">a</a><a href="https://grad.hr">b</a><iframe src="//evil"></iframe><h2 style="color:red">N</h2>';
$clean = HtmlSanitizer::clean($dirty);
check('uklanja <script> i sadržaj', !str_contains($clean, 'script') && !str_contains($clean, 'alert'));
check('uklanja on* atribute', !str_contains($clean, 'onclick') && !str_contains($clean, 'onerror'));
check('uklanja javascript: poveznice', !str_contains($clean, 'javascript'));
check('uklanja <iframe> i <img>', !str_contains($clean, 'iframe') && !str_contains($clean, '<img'));
check('uklanja style atribut', !str_contains($clean, 'style'));
check('zadržava dopuštene oznake', str_contains($clean, '<p>Tekst</p>') && str_contains($clean, '<h2>N</h2>'));
check('https poveznica dobiva rel="noopener…"', str_contains($clean, 'href="https://grad.hr"') && str_contains($clean, 'noopener'));

section('Validator');
$v = new Validator(['email' => 'NIJE', 'title' => 'ab', 'n' => '12x', 'status' => 'krivo', 'pw' => 'samoslova']);
$v->email('email');
$v->string('title', 'Naslov', 5, 10);
$v->int('n', 'Broj');
$v->in('status', 'Status', ['a', 'b']);
$v->password('pw');
$v->string('missing', 'Obavezno');
$e = $v->errors();
check('neispravan e-mail', isset($e['email']));
check('prekratak tekst', isset($e['title']));
check('nije cijeli broj', isset($e['n']));
check('nedopuštena vrijednost', isset($e['status']));
check('lozinka bez znamenke', isset($e['pw']));
check('obavezno polje', isset($e['missing']));
$v2 = new Validator(['email' => '  Ana@Primjer.HR ', 'n' => '42']);
check('e-mail se normalizira u mala slova', $v2->email('email') === 'ana@primjer.hr');
check('broj iz stringa', $v2->int('n', 'Broj') === 42);
try {
    (new Validator(['role' => 'x']))->onlyAllowed(['email']) ;
    $v3 = new Validator(['role' => 'x']);
    $v3->onlyAllowed(['email']);
    $v3->throwIfFailed();
    check('onlyAllowed baca iznimku', false);
} catch (HttpException $ex) {
    check('onlyAllowed odbija nepredviđena polja (400)', $ex->status === 400 && isset($ex->details['role']));
}

section('Pomoćne funkcije');
check('slug s hrvatskim znakovima', Str::slug('Čišćenje šetnice – Đurđevac!') === 'ciscenje-setnice-djurdjevac');
check('LIKE escape', Str::like('50%_off') === '%50\\%\\_off%');

section('Ovlasti');
$user = ['role' => 'korisnik', 'is_active' => 1];
$editor = ['role' => 'urednik', 'is_active' => 1];
$officer = ['role' => 'referent', 'is_active' => 1];
$admin = ['role' => 'administrator', 'is_active' => 1];
check('korisnik ne može stvarati vijesti', !Permissions::allows($user, 'news.create'));
check('urednik može stvarati vijesti', Permissions::allows($editor, 'news.create'));
check('urednik ne može uređivati tuđe vijesti', !Permissions::allows($editor, 'news.edit_any'));
check('urednik ne upravlja korisnicima', !Permissions::allows($editor, 'users.manage'));
check('referent obrađuje prijave', Permissions::allows($officer, 'reports.manage'));
check('referent ne upravlja korisnicima', !Permissions::allows($officer, 'users.manage'));
check('administrator upravlja korisnicima', Permissions::allows($admin, 'users.manage'));
check('deaktivirani administrator nema ovlasti', !Permissions::allows(['role' => 'administrator', 'is_active' => 0], 'users.manage'));
check('posjetitelj nema ovlasti', !Permissions::allows(null, 'reports.create'));

section('XML odgovor');
$xml = Response::toXml(['data' => [['id' => 1, 'name' => 'A & B <x>'], ['id' => 2, 'name' => null]], 'meta' => ['ok' => true]]);
$doc = new DOMDocument();
check('XML je dobro oblikovan', @$doc->loadXML($xml, LIBXML_NONET) === true);
check('posebni znakovi su escapirani', str_contains($xml, 'A &amp; B &lt;x&gt;'));

section('E-pošta (Mailer)');
$msg = Mailer::build("gradjanin@kvartfix.test", "Prijava 0024: U tijeku\r\nBcc: napadac@example.com", "Čćžšđ – status je promijenjen.");
[$head, $body] = explode("\r\n\r\n", $msg, 2);
check('ubacivanje zaglavlja kroz naslov je onemogućeno', !preg_match('/^Bcc:/mi', $head));
check('naslov s dijakriticima kodiran je kao UTF-8', str_contains($head, 'Subject: ') && preg_match('/^Subject: (=\?UTF-8\?B\?|Prijava)/m', $head) === 1);
check('tijelo je ispravno base64 kodiran UTF-8', str_contains(base64_decode(str_replace("\r\n", '', $body)), 'Čćžšđ – status'));
$dir = sys_get_temp_dir() . '/kf-mail-' . bin2hex(random_bytes(3));
Config::set('mail.transport', 'log');
Config::set('mail.log_dir', $dir);
check('način rada „log” sprema poruku', Mailer::send('gradjanin@kvartfix.test', 'Test', 'Tijelo') && count(glob($dir . '/*.eml') ?: []) === 1);
check('neispravna adresa se ne šalje', Mailer::send("x\r\n@", 'Test', 'Tijelo') === false);
array_map('unlink', glob($dir . '/*.eml') ?: []);
@rmdir($dir);
$report = ['id' => 24, 'reporter_token_hash' => hash('sha256', 'tajna')];
$sig = ReportMailer::unsubscribeSignature($report);
check('potpis odjave je stalan za istu prijavu', $sig !== null && $sig === ReportMailer::unsubscribeSignature($report));
check('potpis odjave ovisi o prijavi', $sig !== ReportMailer::unsubscribeSignature(['id' => 25] + $report));
check('prijava s računom nema potpis odjave', ReportMailer::unsubscribeSignature(['id' => 24, 'reporter_token_hash' => null]) === null);

section('Vanjski servis (Nominatim) – obrada pogrešaka');
$lat = 45.0 + mt_rand(1, 9999) / 100000; // nasumična točka da se ne pogodi predmemorija
Config::set('geocoder.mode', 'fail');
try {
    (new Geocoder())->reverse($lat, 15.5);
    check('nedostupan servis -> 503', false);
} catch (HttpException $ex) {
    check('nedostupan servis -> 503 s razumljivom porukom', $ex->status === 503 && $ex->getMessage() !== '');
}
Config::set('geocoder.mode', 'malformed');
try {
    (new Geocoder())->reverse($lat, 15.5);
    check('neočekivana struktura -> 502', false);
} catch (HttpException $ex) {
    check('odgovor bez očekivanih polja -> 502', $ex->status === 502);
}
Config::set('geocoder.base_url', 'http://10.255.255.1');
Config::set('geocoder.timeout', 1);
Config::set('geocoder.mode', 'live');
$t = microtime(true);
try {
    (new Geocoder())->reverse($lat, 15.5);
    check('istek vremena -> 503', false);
} catch (HttpException $ex) {
    check('istek vremena (timeout 1 s) -> 503', $ex->status === 503 && microtime(true) - $t < 4);
}

summary();
