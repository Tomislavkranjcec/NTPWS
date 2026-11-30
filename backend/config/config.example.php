<?php
/**
 * Primjer konfiguracije. Kopirati u config.php i prilagoditi.
 * config.php je u .gitignore i NE smije se commitati.
 */
return [
    'app' => [
        'name'  => 'KvartFix',
        // 'dev' prikazuje više detalja u logu; javni odgovori nikad ne sadrže interne detalje
        'env'   => 'dev',
        'url'   => 'http://localhost:8000',
        'timezone' => 'Europe/Zagreb',
    ],

    'db' => [
        'host'    => '127.0.0.1',
        'port'    => 3306,
        'name'    => 'kvartfix',
        'user'    => 'root',
        'pass'    => '',
        'charset' => 'utf8mb4',
    ],

    'session' => [
        'name'     => 'KVARTFIX_SID',
        // na javnoj HTTPS instalaciji obavezno true
        'secure'   => false,
        'lifetime' => 0,
    ],

    'uploads' => [
        'dir'       => __DIR__ . '/../storage/uploads',
        'max_bytes' => 5 * 1024 * 1024,
        'max_per_report' => 4,
    ],

    // Vanjski servis: OpenStreetMap Nominatim (geokodiranje, bez API ključa)
    // https://operations.osmfoundation.org/policies/nominatim/
    'geocoder' => [
        'base_url'   => 'https://nominatim.openstreetmap.org',
        'user_agent' => 'KvartFix/1.0 (studentski projekt NTPWS)',
        // e-mail za kontakt prema politici Nominatima (preporučeno, nije obavezno)
        'contact_email' => '',
        'timeout'    => 5,
        'cache_ttl'  => 60 * 60 * 24 * 30,
        // Ograničenje pretrage na područje (Hrvatska)
        'countrycodes' => 'hr',
        // 'live' = stvarni pozivi; 'fail' = simulira nedostupan servis;
        // 'malformed' = simulira odgovor bez očekivanih polja (za demonstraciju obrade pogrešaka)
        'mode'       => 'live',
    ],

    // Početni centar karte (Zagreb)
    'map' => [
        'center_lat' => 45.8150,
        'center_lng' => 15.9819,
        'zoom'       => 13,
    ],
];
