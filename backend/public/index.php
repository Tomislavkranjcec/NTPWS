<?php
declare(strict_types=1);

/**
 * Jedina ulazna točka aplikacije (front controller).
 *  /api/v1/*   -> REST API
 *  /media/*    -> prenesene slike (iz storage/, izvan javnog direktorija)
 *  ostalo      -> React aplikacija (build u public/dist)
 */

use App\Core\Csrf;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;
use App\Core\Session;
use App\Services\ImageStorage;

require __DIR__ . '/../src/bootstrap.php';

$uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';

// PHP ugrađeni poslužitelj: statičke datoteke builda poslužuje izravno
if (PHP_SAPI === 'cli-server' && str_starts_with($uri, '/dist/') && is_file(__DIR__ . $uri)) {
    return false;
}

// --- Slike ------------------------------------------------------------------
if (str_starts_with($uri, '/media/')) {
    $name = substr($uri, 7);
    // samo naziv koji generira aplikacija: 32 heks znaka + dopuštena ekstenzija (nema ../)
    if (!preg_match('/^[a-f0-9]{32}\.(jpg|png|webp)$/', $name) || !is_file(ImageStorage::dir() . '/' . $name)) {
        http_response_code(404);
        exit;
    }
    $types = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];
    header('Content-Type: ' . $types[pathinfo($name, PATHINFO_EXTENSION)]);
    header('X-Content-Type-Options: nosniff');
    header('Content-Security-Policy: default-src \'none\'');
    header('Cache-Control: public, max-age=604800, immutable');
    header('Content-Length: ' . filesize(ImageStorage::dir() . '/' . $name));
    readfile(ImageStorage::dir() . '/' . $name);
    exit;
}

// --- API --------------------------------------------------------------------
if ($uri === '/api' || str_starts_with($uri, '/api/')) {
    $request = Request::fromGlobals();
    try {
        Session::start();
        Csrf::verify($request);
        $router = new Router();
        require __DIR__ . '/../src/routes.php';
        $response = $router->dispatch($request);
    } catch (HttpException $e) {
        $response = Response::error($e->status, $e->errorCode, $e->getMessage(), $e->details);
    } catch (PDOException $e) {
        // detalji (SQL, putanje) samo u logu
        error_log('[DB] ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
        $response = Response::error(500, 'SERVER_ERROR', 'Došlo je do pogreške na poslužitelju. Pokušajte ponovno kasnije.');
    } catch (Throwable $e) {
        error_log('[APP] ' . get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
        $response = Response::error(500, 'SERVER_ERROR', 'Došlo je do pogreške na poslužitelju. Pokušajte ponovno kasnije.');
    }
    $response->asXml($request->wantsXml())->send();
    exit;
}

// --- React SPA ------------------------------------------------------------
$spa = __DIR__ . '/dist/index.html';
if (is_file($spa)) {
    header('Content-Type: text/html; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    readfile($spa);
    exit;
}
header('Content-Type: text/plain; charset=utf-8');
echo "KvartFix API radi na /api/v1. Frontend: pokrenite 'npm run dev' u direktoriju frontend/ ili 'npm run build'.";
