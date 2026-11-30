<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\RateLimiter;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Services\Geocoder;

/**
 * Posrednik prema vanjskom servisu (Nominatim). Frontend nikad ne zove vanjski servis izravno:
 * backend kontrolira timeout, predmemoriju, ograničenje broja upita i obradu pogrešaka.
 */
final class GeoController
{
    /** GET /api/v1/geo/adresa?lat=&lng= */
    public function reverse(Request $request): Response
    {
        RateLimiter::hit('geo', $request->ip(), 60, 60);
        $v = new Validator(['lat' => $request->query('lat'), 'lng' => $request->query('lng')]);
        $lat = $v->float('lat', 'Geografska širina', -90, 90);
        $lng = $v->float('lng', 'Geografska dužina', -180, 180);
        $v->throwIfFailed();
        return Response::data((new Geocoder())->reverse($lat, $lng));
    }

    /** GET /api/v1/geo/pretraga?q= */
    public function search(Request $request): Response
    {
        RateLimiter::hit('geo', $request->ip(), 60, 60);
        $v = new Validator(['q' => $request->query('q')]);
        $q = $v->string('q', 'Upit', 3, 150);
        $v->throwIfFailed();
        return Response::data((new Geocoder())->search($q));
    }
}
