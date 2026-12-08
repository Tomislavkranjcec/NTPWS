<?php
declare(strict_types=1);

use App\Controllers\AdminController;
use App\Controllers\AuthController;
use App\Controllers\CommentController;
use App\Controllers\GeoController;
use App\Controllers\NewsCategoryController;
use App\Controllers\NewsController;
use App\Controllers\NotificationController;
use App\Controllers\ReportCategoryController;
use App\Controllers\ReportController;
use App\Controllers\UserController;
use App\Core\Response;
use App\Core\Router;

/** @var Router $router */
$v = '/api/v1';

$router->get($v, static fn () => Response::data([
    'name' => 'KvartFix API', 'version' => 'v1', 'docs' => '/docs/API.md',
    'formats' => ['application/json', 'application/xml (?format=xml)'],
]));

// --- Autentifikacija i profil -------------------------------------------
$router->get($v . '/auth/me', [AuthController::class, 'me']);
$router->post($v . '/auth/registracija', [AuthController::class, 'register']);
$router->post($v . '/auth/prijava', [AuthController::class, 'login']);
$router->post($v . '/auth/odjava', [AuthController::class, 'logout']);
$router->patch($v . '/profil', [AuthController::class, 'updateProfile']);
$router->patch($v . '/profil/lozinka', [AuthController::class, 'changePassword']);

// --- Vijesti (javno + CMS) ------------------------------------------------
$router->get($v . '/vijesti', [NewsController::class, 'index']);
$router->post($v . '/vijesti', [NewsController::class, 'store']);
$router->get($v . '/vijesti/{id}', [NewsController::class, 'show']);
$router->patch($v . '/vijesti/{id}', [NewsController::class, 'update']);
$router->delete($v . '/vijesti/{id}', [NewsController::class, 'destroy']);
$router->post($v . '/vijesti/{id}/slika', [NewsController::class, 'uploadImage']);
$router->delete($v . '/vijesti/{id}/slika', [NewsController::class, 'deleteImage']);
$router->get($v . '/admin/vijesti', [NewsController::class, 'adminIndex']);
$router->get($v . '/admin/vijesti/{id}', [NewsController::class, 'adminShow']);

// --- Kategorije vijesti --------------------------------------------------
$router->get($v . '/kategorije', [NewsCategoryController::class, 'index']);
$router->post($v . '/kategorije', [NewsCategoryController::class, 'store']);
$router->patch($v . '/kategorije/{id}', [NewsCategoryController::class, 'update']);
$router->delete($v . '/kategorije/{id}', [NewsCategoryController::class, 'destroy']);

// --- Korisnici (administrator) -------------------------------------------
$router->get($v . '/korisnici', [UserController::class, 'index']);
$router->patch($v . '/korisnici/{id}', [UserController::class, 'update']);
$router->get($v . '/uloge', [UserController::class, 'roles']);
$router->get($v . '/ljestvica', [UserController::class, 'leaderboard']);

// --- Prijave komunalnih problema -----------------------------------------
$router->get($v . '/prijave', [ReportController::class, 'index']);
$router->post($v . '/prijave', [ReportController::class, 'store']);
$router->get($v . '/prijave/karta', [ReportController::class, 'map']);
$router->get($v . '/prijave/blizu', [ReportController::class, 'nearby']);
$router->get($v . '/prijave/{id}', [ReportController::class, 'show']);
$router->patch($v . '/prijave/{id}', [ReportController::class, 'update']);
$router->delete($v . '/prijave/{id}', [ReportController::class, 'destroy']);
$router->post($v . '/prijave/{id}/slike', [ReportController::class, 'uploadImages']);
$router->delete($v . '/prijave/{id}/slike/{imageId}', [ReportController::class, 'deleteImage']);
$router->post($v . '/prijave/{id}/glas', [ReportController::class, 'vote']);
$router->delete($v . '/prijave/{id}/glas', [ReportController::class, 'unvote']);
$router->post($v . '/prijave/{id}/pracenje', [ReportController::class, 'follow']);
$router->delete($v . '/prijave/{id}/pracenje', [ReportController::class, 'unfollow']);
$router->post($v . '/prijave/{id}/odjava-obavijesti', [ReportController::class, 'unsubscribe']);
$router->get($v . '/prijave/{id}/komentari', [CommentController::class, 'index']);
$router->post($v . '/prijave/{id}/komentari', [CommentController::class, 'store']);
$router->patch($v . '/komentari/{id}', [CommentController::class, 'moderate']);
$router->delete($v . '/komentari/{id}', [CommentController::class, 'destroy']);
$router->get($v . '/statistika', [ReportController::class, 'stats']);

// --- Kategorije prijava --------------------------------------------------
$router->get($v . '/kategorije-prijava', [ReportCategoryController::class, 'index']);
$router->post($v . '/kategorije-prijava', [ReportCategoryController::class, 'store']);
$router->patch($v . '/kategorije-prijava/{id}', [ReportCategoryController::class, 'update']);
$router->delete($v . '/kategorije-prijava/{id}', [ReportCategoryController::class, 'destroy']);

// --- Vanjski servis (Nominatim) kroz backend -----------------------------
$router->get($v . '/geo/adresa', [GeoController::class, 'reverse']);
$router->get($v . '/geo/pretraga', [GeoController::class, 'search']);

// --- Obavijesti korisnika ------------------------------------------------
$router->get($v . '/notifikacije', [NotificationController::class, 'index']);
$router->post($v . '/notifikacije/procitaj-sve', [NotificationController::class, 'markAllRead']);
$router->patch($v . '/notifikacije/{id}', [NotificationController::class, 'markRead']);

// --- Administracija ------------------------------------------------------
$router->get($v . '/admin/pregled', [AdminController::class, 'dashboard']);
$router->get($v . '/admin/referenti', [AdminController::class, 'officers']);
$router->get($v . '/admin/aktivnosti', [AdminController::class, 'activity']);
