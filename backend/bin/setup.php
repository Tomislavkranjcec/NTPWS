<?php
declare(strict_types=1);

/**
 * Izrada baze i testnih podataka.
 *
 *   php backend/bin/setup.php                       -> nasumične lozinke (ispisuju se na kraju)
 *   php backend/bin/setup.php --password=Demo1234   -> ista lozinka za sve testne račune
 *   php backend/bin/setup.php --schema-only         -> samo tablice i uloge, bez testnih podataka
 *
 * Svi testni podaci su izmišljeni (domena @kvartfix.test).
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../src/bootstrap.php';

use App\Core\Config;

$options = getopt('', ['password::', 'schema-only']);
$schemaOnly = isset($options['schema-only']);
$fixedPassword = isset($options['password']) && is_string($options['password']) ? $options['password'] : null;

// 1) baza
$dsn = sprintf('mysql:host=%s;port=%d;charset=utf8mb4', Config::get('db.host'), (int) Config::get('db.port'));
$pdo = new PDO($dsn, (string) Config::get('db.user'), (string) Config::get('db.pass'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$dbName = (string) Config::get('db.name');
if (!preg_match('/^[A-Za-z0-9_]+$/', $dbName)) {
    fwrite(STDERR, "Neispravan naziv baze.\n");
    exit(1);
}
$pdo->exec("CREATE DATABASE IF NOT EXISTS `{$dbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$pdo->exec("USE `{$dbName}`");

// 2) shema
$sql = (string) file_get_contents(__DIR__ . '/../database/schema.sql');
$sql = preg_replace('/^\s*--.*$/m', '', $sql) ?? '';
foreach (array_filter(array_map('trim', explode(';', $sql))) as $statement) {
    $pdo->exec($statement);
}
echo "✔ Tablice su izrađene u bazi '{$dbName}'.\n";
// shema već sadrži sve migracije – označi ih primijenjenima
$markMigration = $pdo->prepare('INSERT INTO schema_migrations (name) VALUES (?)');
foreach (glob(__DIR__ . '/../database/migrations/*.sql') ?: [] as $migrationFile) {
    $markMigration->execute([basename($migrationFile)]);
}

// 3) uloge (potrebne i bez testnih podataka)
$roles = [
    ['korisnik', 'Registrirani korisnik', 'Prijavljuje probleme, glasa, komentira i upravlja vlastitim profilom.'],
    ['referent', 'Komunalni referent', 'Obrađuje prijave: mijenja status i prioritet, dodjeljuje, daje službene odgovore.'],
    ['urednik', 'Urednik', 'Izrađuje i uređuje vlastite vijesti i obavijesti.'],
    ['administrator', 'Administrator', 'Upravlja svim vijestima, kategorijama, prijavama, korisnicima i ulogama.'],
];
$stmt = $pdo->prepare('INSERT INTO roles (code, name, description) VALUES (?, ?, ?)');
foreach ($roles as $r) {
    $stmt->execute($r);
}
$roleId = array_column($pdo->query('SELECT id, code FROM roles')->fetchAll(PDO::FETCH_ASSOC), 'id', 'code');
echo "✔ Uloge: " . implode(', ', array_keys($roleId)) . "\n";

if ($schemaOnly) {
    echo "Gotovo (bez testnih podataka). Prvog administratora dodajte ručno.\n";
    exit(0);
}

// ---------------------------------------------------------------------------
// 4) testni podaci
// ---------------------------------------------------------------------------
mt_srand(2025);
$credentials = [];
$password = static function (string $role) use ($fixedPassword, &$credentials): string {
    $plain = $fixedPassword ?? ('Kf-' . bin2hex(random_bytes(4)) . '7');
    $credentials[$role] ??= $plain;
    return password_hash($fixedPassword ?? $credentials[$role], PASSWORD_DEFAULT);
};

$users = [
    // email, ime, prezime, uloga, kvart, aktivan
    ['admin@kvartfix.test', 'Ivana', 'Admirović', 'administrator', 'Donji grad', 1],
    ['referent@kvartfix.test', 'Marko', 'Cestić', 'referent', 'Trnje', 1],
    ['referent2@kvartfix.test', 'Lucija', 'Zelenko', 'referent', 'Maksimir', 1],
    ['urednik@kvartfix.test', 'Petra', 'Novinić', 'urednik', 'Črnomerec', 1],
    ['urednik2@kvartfix.test', 'Tomislav', 'Pisarić', 'urednik', 'Trešnjevka', 1],
    ['ana@kvartfix.test', 'Ana', 'Primjerić', 'korisnik', 'Trešnjevka', 1],
    ['luka@kvartfix.test', 'Luka', 'Testić', 'korisnik', 'Maksimir', 1],
    ['maja@kvartfix.test', 'Maja', 'Demić', 'korisnik', 'Novi Zagreb', 1],
    ['ivan@kvartfix.test', 'Ivan', 'Probić', 'korisnik', 'Donji grad', 1],
    ['sara@kvartfix.test', 'Sara', 'Uzorić', 'korisnik', 'Trnje', 1],
    ['deaktiviran@kvartfix.test', 'Dario', 'Blokić', 'korisnik', 'Dubrava', 0],
];
$stmt = $pdo->prepare('INSERT INTO users (role_id, email, password_hash, first_name, last_name, neighborhood, is_active, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
$userId = [];
foreach ($users as $i => [$email, $first, $last, $role, $hood, $active]) {
    $stmt->execute([$roleId[$role], $email, $password($role), $first, $last, $hood, $active, date('Y-m-d H:i:s', strtotime('-' . (200 - $i * 10) . ' days'))]);
    $userId[$email] = (int) $pdo->lastInsertId();
}
$citizens = ['ana@kvartfix.test', 'luka@kvartfix.test', 'maja@kvartfix.test', 'ivan@kvartfix.test', 'sara@kvartfix.test'];
echo '✔ Korisnici: ' . count($users) . "\n";

// --- kategorije vijesti
$newsCats = [
    ['Obavijesti grada', 'obavijesti-grada', 'Službene obavijesti gradske uprave.'],
    ['Radovi i promet', 'radovi-i-promet', 'Radovi na cestama, regulacija prometa i zatvaranja.'],
    ['Komunalne akcije', 'komunalne-akcije', 'Akcije čišćenja, odvoz glomaznog otpada, sadnja.'],
    ['Okoliš', 'okolis', 'Zelene površine, kvaliteta zraka i recikliranje.'],
    ['Arhiva', 'arhiva', 'Kategorija bez vijesti – može se obrisati (demonstracija pravila brisanja).'],
];
$stmt = $pdo->prepare('INSERT INTO news_categories (name, slug, description) VALUES (?, ?, ?)');
foreach ($newsCats as $c) {
    $stmt->execute($c);
}
$newsCatId = array_column($pdo->query('SELECT id, slug FROM news_categories')->fetchAll(PDO::FETCH_ASSOC), 'id', 'slug');

// --- vijesti
$p = static fn (string ...$paras) => '<p>' . implode('</p><p>', $paras) . '</p>';
$news = [
    ['obavijesti-grada', 'urednik@kvartfix.test', 'Pokrenuta aplikacija KvartFix za prijavu komunalnih problema',
     'Građani od danas mogu prijaviti rupe na cesti, neispravnu rasvjetu ili divlje odlagalište u nekoliko klikova i pratiti rješavanje.',
     $p('Grad je pokrenuo novu aplikaciju <strong>KvartFix</strong> kojom građani mogu prijaviti komunalne probleme izravno nadležnim službama.', 'Prijava se izrađuje odabirom lokacije na karti, a adresa se automatski popunjava. Uz prijavu je moguće priložiti do četiri fotografije.', '<em>Svaka prijava dobiva status</em> koji možete pratiti: nova, potvrđena, u tijeku, riješena ili odbijena. O svakoj promjeni dobit ćete obavijest.'),
     'published', 1, '-40 days'],
    ['radovi-i-promet', 'urednik@kvartfix.test', 'Obnova kolnika u Ulici kneza Branimira od ponedjeljka',
     'Zbog obnove kolnika promet će se odvijati jednim prometnim trakom u trajanju od tri tjedna.',
     $p('Od ponedjeljka počinju radovi na obnovi kolnika u Ulici kneza Branimira, na dionici između Draškovićeve i Šubićeve ulice.', 'Promet će se odvijati jednim trakom u svakom smjeru. Molimo vozače za strpljenje i poštivanje privremene signalizacije.', '<h3>Obilazni pravci</h3><ul><li>Vukovarska ulica</li><li>Ulica grada Vukovara – Heinzelova</li></ul>'),
     'published', 0, '-20 days'],
    ['komunalne-akcije', 'urednik2@kvartfix.test', 'Odvoz glomaznog otpada po kvartovima – raspored za ovaj mjesec',
     'Objavljen je raspored besplatnog odvoza glomaznog otpada. Otpad iznesite večer prije termina.',
     $p('Besplatan odvoz glomaznog otpada organizira se po kvartovima prema rasporedu u nastavku.', '<strong>Napomena:</strong> ne odlažite građevinski otpad, gume ni opasni otpad – oni se predaju u reciklažna dvorišta.', 'Ako primijetite da otpad nije odvezen u predviđenom terminu, prijavite to kroz KvartFix u kategoriji „Otpad i čistoća”.'),
     'published', 1, '-12 days'],
    ['okolis', 'urednik2@kvartfix.test', 'Sadnja 300 novih stabala u parkovima i drvoredima',
     'Jesenska sadnja obuhvaća parkove u Maksimiru, Trnju i Novom Zagrebu.',
     $p('U sklopu jesenske akcije bit će zasađeno 300 novih stabala, uglavnom javora, lipa i koprivića.', 'Građani mogu predložiti lokacije za sadnju prijavom u kategoriji „Zelene površine”.'),
     'published', 0, '-6 days'],
    ['radovi-i-promet', 'urednik@kvartfix.test', 'Zamjena javne rasvjete LED svjetiljkama na Trešnjevci',
     'Do kraja godine zamijenit će se više od 1200 svjetiljki, što smanjuje potrošnju energije za 60 %.',
     $p('Zamjena javne rasvjete nastavlja se u kvartu Trešnjevka. Nove LED svjetiljke troše znatno manje energije i bolje osvjetljavaju pješačke prijelaze.', 'Neispravnu rasvjetu i dalje prijavite kroz aplikaciju – prijave pomažu da se prioritetno obrade najkritičnije lokacije.'),
     'published', 0, '-3 days'],
    ['obavijesti-grada', 'urednik2@kvartfix.test', 'Kako napisati dobru prijavu problema?',
     'Nekoliko savjeta kako da vaša prijava bude riješena što brže.',
     $p('Dobra prijava sadrži točnu lokaciju, kratak i jasan naslov te opis problema.', '<ol><li>Označite točnu lokaciju na karti</li><li>Priložite fotografiju</li><li>Provjerite je li problem već prijavljen – ako jest, glasajte „I mene muči”</li></ol>'),
     'published', 0, '-1 days'],
    ['komunalne-akcije', 'urednik@kvartfix.test', 'Velika proljetna akcija čišćenja (nacrt)',
     'Nacrt vijesti o proljetnoj akciji čišćenja – još nije objavljen.',
     $p('Ova vijest je nacrt i ne smije biti vidljiva posjetiteljima ni kroz javni API.'),
     'draft', 0, null],
    ['okolis', 'urednik2@kvartfix.test', 'Mjerenje kvalitete zraka – privremeno povučeno',
     'Vijest je povučena iz javnog prikaza radi ispravka podataka.',
     $p('Ova vijest je povučena i ne smije biti javno dostupna.'),
     'withdrawn', 0, '-30 days'],
    ['obavijesti-grada', 'urednik@kvartfix.test', 'Najava: novi modul za prijavu problema s javnim prijevozom',
     'Zakazana objava – vijest postaje javna tek u zadanom trenutku.',
     $p('Ova vijest ima datum objave u budućnosti i postat će vidljiva automatski.'),
     'published', 0, '+5 days'],
];
$stmt = $pdo->prepare('INSERT INTO news (category_id, author_id, title, slug, summary, content, status, is_featured, published_at, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
foreach ($news as [$cat, $author, $title, $summary, $content, $status, $featured, $when]) {
    $published = $when ? date('Y-m-d H:i:s', strtotime($when)) : null;
    $created = $published && strtotime($when) < time() ? $published : date('Y-m-d H:i:s', strtotime('-2 days'));
    $stmt->execute([$newsCatId[$cat], $userId[$author], $title, App\Support\Str::slug($title), $summary, $content, $status, $featured, $published, $created]);
}
echo '✔ Vijesti: ' . count($news) . " (objavljene, nacrt, povučena, zakazana)\n";

// --- kategorije prijava
$reportCats = [
    // naziv, slug, opis, boja, ikona (iz seta ikona sučelja), nadležna služba, adresa službe (izmišljena, domena .test)
    ['Ceste i nogostupi', 'ceste-i-nogostupi', 'Rupe, oštećeni rubnjaci, ulegnuća.', '#ef4444', 'road', 'Gradski ured za promet', 'promet@kvartfix.test'],
    ['Javna rasvjeta', 'javna-rasvjeta', 'Neispravne ili oštećene svjetiljke.', '#f59e0b', 'lamp', 'Gradska plinara – rasvjeta', 'rasvjeta@kvartfix.test'],
    ['Otpad i čistoća', 'otpad-i-cistoca', 'Divlja odlagališta, prepuni kontejneri.', '#10b981', 'bin', 'Čistoća', 'cistoca@kvartfix.test'],
    ['Zelene površine', 'zelene-povrsine', 'Parkovi, drveće, travnjaci.', '#22c55e', 'tree', 'Zrinjevac', 'zrinjevac@kvartfix.test'],
    ['Prometna signalizacija', 'prometna-signalizacija', 'Znakovi, semafori, oznake na kolniku.', '#3b82f6', 'sign', 'Gradski ured za promet', 'promet@kvartfix.test'],
    ['Vodovod i odvodnja', 'vodovod-i-odvodnja', 'Puknuća, začepljene šahte, poplave.', '#06b6d4', 'drop', 'Vodoopskrba i odvodnja', 'vodovod@kvartfix.test'],
    ['Vandalizam i grafiti', 'vandalizam-i-grafiti', 'Oštećena javna imovina.', '#a855f7', 'spray', 'Komunalno redarstvo', 'redarstvo@kvartfix.test'],
    ['Dječja igrališta', 'djecja-igralista', 'Oštećene sprave, sigurnost igrališta.', '#ec4899', 'swing', 'Zrinjevac', 'zrinjevac@kvartfix.test'],
    ['Ostalo', 'ostalo', 'Problemi koji ne pripadaju drugim kategorijama.', '#64748b', 'dots', 'Gradska uprava', 'uprava@kvartfix.test'],
];
$stmt = $pdo->prepare('INSERT INTO report_categories (name, slug, description, color, icon, department, department_email) VALUES (?, ?, ?, ?, ?, ?, ?)');
foreach ($reportCats as $c) {
    $stmt->execute($c);
}
$repCatId = array_column($pdo->query('SELECT id, slug FROM report_categories')->fetchAll(PDO::FETCH_ASSOC), 'id', 'slug');

// --- prijave (izmišljene, oko centra Zagreba)
$samples = [
    ['ceste-i-nogostupi', 'Duboka rupa na kolniku', 'Rupa promjera oko pola metra, opasna za bicikliste i skutere. Najgore je noću kad se ne vidi.', 'Ilica 120, Zagreb', 45.8128, 15.9603],
    ['javna-rasvjeta', 'Ne radi ulična rasvjeta u cijelom bloku', 'Već tjedan dana ne svijetli pet uzastopnih stupova. Ulica je potpuno mračna.', 'Ozaljska ulica 45, Zagreb', 45.8005, 15.9530],
    ['otpad-i-cistoca', 'Divlje odlagalište uz potok', 'Netko je odložio građevinski otpad i stari namještaj uz obalu potoka.', 'Bukovačka cesta, Zagreb', 45.8270, 16.0180],
    ['zelene-povrsine', 'Polomljena grana visi nad stazom', 'Nakon nevremena velika grana visi nad pješačkom stazom u parku i mogla bi pasti.', 'Park Maksimir, Zagreb', 45.8235, 16.0170],
    ['prometna-signalizacija', 'Semafor za pješake ne radi', 'Zeleno svjetlo za pješake se ne pali, ljudi prelaze na crveno.', 'Savska cesta 30, Zagreb', 45.8020, 15.9640],
    ['vodovod-i-odvodnja', 'Začepljena šahta – poplava kod svake kiše', 'Kod svake jače kiše voda se zadržava na raskrižju i ulazi u podrume.', 'Vukovarska ulica 70, Zagreb', 45.8000, 15.9850],
    ['vandalizam-i-grafiti', 'Grafiti na zidu škole', 'Zid osnovne škole išaran je uvredljivim grafitima.', 'Trg Ivana Kukuljevića, Zagreb', 45.8180, 15.9930],
    ['djecja-igralista', 'Slomljena ljuljačka na igralištu', 'Lanac ljuljačke je pukao, a ostaci vise na visini djece.', 'Park Ribnjak, Zagreb', 45.8160, 15.9830],
    ['ceste-i-nogostupi', 'Oštećen nogostup – izdignute ploče', 'Korijenje je izdignulo ploče nogostupa, starije osobe se spotiču.', 'Maksimirska cesta 50, Zagreb', 45.8180, 16.0010],
    ['javna-rasvjeta', 'Svjetiljka treperi cijelu noć', 'Svjetiljka na pješačkom prijelazu stalno treperi.', 'Ulica grada Vukovara 200, Zagreb', 45.8010, 15.9980],
    ['otpad-i-cistoca', 'Kontejneri za plastiku stalno prepuni', 'Kontejneri se ne prazne dovoljno često, otpad je razbacan po pločniku.', 'Trešnjevački trg, Zagreb', 45.8040, 15.9550],
    ['ceste-i-nogostupi', 'Ulegnuće kolnika na tramvajskoj stanici', 'Kolnik se ulegnuo uz tramvajsku stanicu, voda se skuplja.', 'Savska cesta 80, Zagreb', 45.7970, 15.9620],
    ['zelene-povrsine', 'Neodržavan travnjak uz dječje igralište', 'Trava je visoka preko pola metra, ima krpelja.', 'Siget, Zagreb', 45.7780, 15.9700],
    ['prometna-signalizacija', 'Srušen prometni znak STOP', 'Znak STOP leži na tlu nakon prometne nezgode.', 'Avenija Dubrovnik 15, Zagreb', 45.7790, 15.9780],
    ['vodovod-i-odvodnja', 'Curi voda iz hidranta', 'Iz hidranta danima curi voda.', 'Heinzelova ulica 40, Zagreb', 45.8080, 16.0040],
    ['ostalo', 'Napušteni automobil bez tablica', 'Automobil bez registarskih oznaka stoji na parkiralištu mjesecima.', 'Ulica Ivana Lučića, Zagreb', 45.7950, 15.9710],
    ['javna-rasvjeta', 'Mračan pothodnik', 'U pothodniku ne radi niti jedna svjetiljka, nesigurno je navečer.', 'Glavni kolodvor – pothodnik, Zagreb', 45.8050, 15.9780],
    ['ceste-i-nogostupi', 'Rupa na biciklističkoj stazi', 'Na biciklističkoj stazi je rupa koja može izazvati pad.', 'Ulica Hrvatske bratske zajednice, Zagreb', 45.7960, 15.9790],
    ['otpad-i-cistoca', 'Odbačene gume uz cestu', 'Desetak automobilskih guma odbačeno uz rub ceste.', 'Žitnjak, Zagreb', 45.8000, 16.0600],
    ['djecja-igralista', 'Oštri rubovi na toboganu', 'Metalni rub tobogana je oštećen i oštar.', 'Park mladenaca, Zagreb', 45.7900, 15.9500],
    ['zelene-povrsine', 'Suho stablo uz školu', 'Stablo je potpuno suho i naginje se prema školskom dvorištu.', 'Kustošija, Zagreb', 45.8250, 15.9330],
    ['vandalizam-i-grafiti', 'Razbijena klupa na šetnici', 'Drvena klupa je razbijena, čavli vire.', 'Jarun, Zagreb', 45.7840, 15.9230],
];
// status, prioritet, starost u danima, trajanje rješavanja u satima
$scenarios = [
    ['rijesena', 'visoka', 95, 70], ['rijesena', 'srednja', 80, 120], ['rijesena', 'hitna', 60, 20],
    ['u_tijeku', 'visoka', 25, null], ['potvrdena', 'srednja', 12, null], ['nova', 'srednja', 2, null],
    ['rijesena', 'niska', 120, 300], ['nova', 'srednja', 1, null], ['u_tijeku', 'srednja', 18, null],
    ['odbijena', 'niska', 40, null], ['potvrdena', 'visoka', 9, null], ['nova', 'hitna', 0, null],
    ['rijesena', 'srednja', 45, 96], ['u_tijeku', 'hitna', 5, null], ['nova', 'srednja', 3, null],
    ['rijesena', 'niska', 150, 200], ['potvrdena', 'srednja', 15, null], ['nova', 'srednja', 4, null],
    ['rijesena', 'srednja', 30, 48], ['nova', 'visoka', 1, null], ['u_tijeku', 'visoka', 11, null],
    ['nova', 'niska', 6, null],
];

// usmjeravanje: referent pripada službi; nova prijava iz njezinih kategorija stiže njemu
$setDepartment = $pdo->prepare('UPDATE users SET department = ? WHERE email = ?');
$setDepartment->execute(['Gradski ured za promet', 'referent@kvartfix.test']);
$setDepartment->execute(['Zrinjevac', 'referent2@kvartfix.test']);

$officerId = $userId['referent@kvartfix.test'];
$officer2 = $userId['referent2@kvartfix.test'];
$insReport = $pdo->prepare('INSERT INTO reports (user_id, category_id, assigned_to, title, description, latitude, longitude, address, address_source, status, priority, is_anonymous, created_at, updated_at, resolved_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
$insHist = $pdo->prepare('INSERT INTO report_status_history (report_id, old_status, new_status, note, changed_by, created_at) VALUES (?, ?, ?, ?, ?, ?)');
$insSub = $pdo->prepare('INSERT IGNORE INTO report_subscriptions (report_id, user_id) VALUES (?, ?)');
$insVote = $pdo->prepare('INSERT IGNORE INTO report_votes (report_id, user_id, created_at) VALUES (?, ?, ?)');
$insComment = $pdo->prepare('INSERT INTO report_comments (report_id, user_id, body, is_official, created_at) VALUES (?, ?, ?, ?, ?)');
$insNotif = $pdo->prepare('INSERT INTO notifications (user_id, report_id, type, message, is_read, created_at) VALUES (?, ?, ?, ?, ?, ?)');
$addPoints = $pdo->prepare('UPDATE users SET points = points + ? WHERE id = ?');

$labels = ['nova' => 'Nova', 'potvrdena' => 'Potvrđena', 'u_tijeku' => 'U tijeku', 'rijesena' => 'Riješena', 'odbijena' => 'Odbijena'];
$reportIds = [];
foreach ($samples as $i => [$cat, $title, $desc, $address, $lat, $lng]) {
    [$status, $prio, $ageDays, $resolveHours] = $scenarios[$i % count($scenarios)];
    $author = $userId[$citizens[$i % count($citizens)]];
    $created = strtotime("-{$ageDays} days -" . mt_rand(1, 10) . ' hours');
    $resolved = $status === 'rijesena' ? $created + $resolveHours * 3600 : null;
    $assigned = in_array($status, ['potvrdena', 'u_tijeku', 'rijesena'], true) ? ($i % 2 ? $officerId : $officer2) : null;
    $anonymous = $i % 7 === 3 ? 1 : 0;
    $lat += (mt_rand(-20, 20) / 100000);
    $lng += (mt_rand(-20, 20) / 100000);

    $insReport->execute([$author, $repCatId[$cat], $assigned, $title, $desc, $lat, $lng, $address, 'geocoder', $status, $prio, $anonymous,
        date('Y-m-d H:i:s', $created), date('Y-m-d H:i:s', $resolved ?? $created + 3600), $resolved ? date('Y-m-d H:i:s', $resolved) : null]);
    $rid = (int) $pdo->lastInsertId();
    $reportIds[] = $rid;

    // povijest statusa (put do trenutnog statusa)
    $path = match ($status) {
        'nova' => ['nova'],
        'potvrdena' => ['nova', 'potvrdena'],
        'u_tijeku' => ['nova', 'potvrdena', 'u_tijeku'],
        'rijesena' => ['nova', 'potvrdena', 'u_tijeku', 'rijesena'],
        'odbijena' => ['nova', 'odbijena'],
    };
    $notes = [
        'nova' => 'Prijava je zaprimljena.',
        'potvrdena' => 'Problem je potvrđen na terenu.',
        'u_tijeku' => 'Ekipa je upućena na lokaciju.',
        'rijesena' => 'Problem je otklonjen. Hvala na prijavi!',
        'odbijena' => 'Lokacija nije u nadležnosti grada – proslijeđeno Hrvatskim cestama.',
    ];
    $end = $resolved ?? max($created + 3600, time() - 3600);
    $prev = null;
    foreach ($path as $step => $s) {
        $t = $created + (int) (($end - $created) * ($step / max(1, count($path) - 1)));
        $insHist->execute([$rid, $prev, $s, $notes[$s], $s === 'nova' ? $author : ($assigned ?? $officerId), date('Y-m-d H:i:s', $t)]);
        if ($prev !== null) {
            $insNotif->execute([$author, $rid, 'status', "Prijava „{$title}” sada ima status: {$labels[$s]}.", $step < count($path) - 1 ? 1 : 0, date('Y-m-d H:i:s', $t)]);
        }
        $prev = $s;
    }
    $insSub->execute([$rid, $author]);
    $addPoints->execute([10 + ($status === 'rijesena' ? 20 : 0), $author]);

    // glasovi "I mene muči"
    $voters = array_values(array_filter($citizens, static fn ($e) => $userId[$e] !== $author));
    $voteCount = mt_rand(0, count($voters));
    for ($k = 0; $k < $voteCount; $k++) {
        $insVote->execute([$rid, $userId[$voters[$k]], date('Y-m-d H:i:s', $created + 7200 * ($k + 1))]);
        $insSub->execute([$rid, $userId[$voters[$k]]]);
    }
    $pdo->prepare('UPDATE reports SET votes_count = (SELECT COUNT(*) FROM report_votes WHERE report_id = ?) WHERE id = ?')->execute([$rid, $rid]);

    // komentari
    if ($i % 3 === 0) {
        $insComment->execute([$rid, $userId[$voters[0]], 'Potvrđujem, i ja svaki dan prolazim tuda. Stvarno je opasno.', 0, date('Y-m-d H:i:s', $created + 86400)]);
    }
    if (in_array($status, ['u_tijeku', 'rijesena'], true)) {
        $insComment->execute([$rid, $assigned ?? $officerId, 'Poštovani, prijava je proslijeđena nadležnoj službi. Radovi su planirani u najkraćem roku.', 1, date('Y-m-d H:i:s', $created + 2 * 86400)]);
    }
}
echo '✔ Prijave: ' . count($reportIds) . " (s poviješću statusa, glasovima, komentarima i obavijestima)\n";

// jedan duplikat za demonstraciju
$pdo->prepare("UPDATE reports SET duplicate_of = ?, status = 'odbijena' WHERE id = ?")->execute([$reportIds[0], $reportIds[count($reportIds) - 1]]);

// zapisnik aktivnosti
$pdo->prepare("INSERT INTO activity_log (user_id, action, entity_type, entity_id, details, ip_address) VALUES (?, 'system.seed', 'database', NULL, 'Učitani testni podaci', '127.0.0.1')")->execute([$userId['admin@kvartfix.test']]);

// ---------------------------------------------------------------------------
echo "\n=== Testni računi (samo za lokalnu demonstraciju – ne objavljivati) ===\n";
foreach ($users as [$email, , , $role, , $active]) {
    printf("  %-28s %-14s lozinka: %s%s\n", $email, $role, $fixedPassword ?? $credentials[$role], $active ? '' : '  (DEAKTIVIRAN)');
}
echo "\nGotovo.\n";
