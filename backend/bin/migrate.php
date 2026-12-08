<?php
declare(strict_types=1);

/**
 * Primjena migracija na postojeću bazu (bez brisanja podataka).
 *
 *   php backend/bin/migrate.php
 *
 * Migracije su SQL datoteke u database/migrations, primjenjuju se abecednim redom
 * i bilježe u tablici schema_migrations, pa se svaka izvršava samo jednom.
 * Nova instalacija (setup.php) sve postojeće migracije odmah označi primijenjenima.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../src/bootstrap.php';

use App\Core\Config;

$dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', Config::get('db.host'), (int) Config::get('db.port'), Config::get('db.name'));
$pdo = new PDO($dsn, (string) Config::get('db.user'), (string) Config::get('db.pass'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

$pdo->exec('CREATE TABLE IF NOT EXISTS schema_migrations (
    name       VARCHAR(190) NOT NULL,
    applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');

$applied = $pdo->query('SELECT name FROM schema_migrations')->fetchAll(PDO::FETCH_COLUMN);
$files = glob(__DIR__ . '/../database/migrations/*.sql') ?: [];
sort($files);

$count = 0;
foreach ($files as $file) {
    $name = basename($file);
    if (in_array($name, $applied, true)) {
        continue;
    }
    $sql = preg_replace('/^\s*--.*$/m', '', (string) file_get_contents($file)) ?? '';
    // DDL u MySQL-u nije transakcijski – migracija se izvršava naredbu po naredbu
    foreach (array_filter(array_map('trim', explode(';', $sql))) as $statement) {
        $pdo->exec($statement);
    }
    $pdo->prepare('INSERT INTO schema_migrations (name) VALUES (?)')->execute([$name]);
    echo "✔ {$name}\n";
    $count++;
}
echo $count === 0 ? "Baza je već ažurna.\n" : "Primijenjeno migracija: {$count}\n";
