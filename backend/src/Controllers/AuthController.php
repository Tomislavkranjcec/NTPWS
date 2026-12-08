<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\HttpException;
use App\Core\Permissions;
use App\Core\RateLimiter;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Repositories\UserRepository;
use App\Support\JsonSchemaValidator;

final class AuthController
{
    private UserRepository $users;

    public function __construct()
    {
        $this->users = new UserRepository();
    }

    /** GET /api/v1/auth/me – trenutni korisnik i CSRF token za sljedeće zahtjeve. */
    public function me(Request $request): Response
    {
        $user = Auth::user();
        return Response::data([
            'user'        => $user ? UserRepository::toPublic($user) : null,
            'permissions' => $user ? Permissions::forRole($user['role']) : [],
            'csrfToken'   => Csrf::token(),
        ]);
    }

    /** POST /api/v1/auth/register */
    public function register(Request $request): Response
    {
        RateLimiter::hit('register', $request->ip(), 10, 3600);

        // 1) strukturna provjera JSON Schemom
        $schemaErrors = JsonSchemaValidator::validateFile($request->jsonRaw(), dirname(__DIR__, 2) . '/schemas/register.schema.json');
        if ($schemaErrors !== []) {
            throw HttpException::validation(self::schemaToFields($schemaErrors));
        }

        // 2) poslovna pravila
        $data = $request->json();
        $v = new Validator($data);
        $email = $v->email('email');
        $password = $v->password('password');
        $first = $v->string('firstName', 'Ime', 2, 60);
        $last = $v->string('lastName', 'Prezime', 2, 60);
        $neighborhood = $v->string('neighborhood', 'Kvart', 0, 100, required: false);
        if (($data['passwordConfirm'] ?? null) !== ($data['password'] ?? null)) {
            $v->addError('passwordConfirm', 'Lozinke se ne podudaraju.');
        }
        $v->throwIfFailed();

        if ($this->users->emailExists($email)) {
            throw HttpException::conflict('Račun s tom e-mail adresom već postoji.', ['email' => 'Račun s tom e-mail adresom već postoji.']);
        }

        // Registracijom se UVIJEK dodjeljuje osnovna uloga – klijent je ne može odabrati
        $id = $this->users->create($email, password_hash($password, PASSWORD_DEFAULT), $first, $last, $neighborhood, Permissions::ROLE_USER);
        $user = $this->users->findById($id);
        Auth::login($user);

        return Response::created([
            'user'        => UserRepository::toPublic($user),
            'permissions' => Permissions::forRole($user['role']),
            'csrfToken'   => Csrf::token(),
        ]);
    }

    /** POST /api/v1/auth/login */
    public function login(Request $request): Response
    {
        $data = $request->json();
        $v = new Validator($data);
        $email = $v->email('email');
        $password = $v->string('password', 'Lozinka', 1, 200, trim: false);
        $v->throwIfFailed();

        // max 5 neuspjelih pokušaja po IP+email u 15 minuta
        $identity = $request->ip() . '|' . $email;
        RateLimiter::hit('login', $identity, 5, 900);

        $user = $this->users->findByEmail($email);
        // isti odgovor za nepostojeći e-mail i pogrešnu lozinku (ne otkriva postojanje računa)
        if ($user === null || !password_verify($password, $user['password_hash'])) {
            throw new HttpException(401, 'INVALID_CREDENTIALS', 'Pogrešan e-mail ili lozinka.');
        }
        if (!$user['is_active']) {
            throw new HttpException(403, 'ACCOUNT_DISABLED', 'Račun je deaktiviran. Obratite se administratoru.');
        }
        if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
            $this->users->updatePassword((int) $user['id'], password_hash($password, PASSWORD_DEFAULT));
            $user = $this->users->findById((int) $user['id']);
        }

        RateLimiter::clear('login', $identity);
        $this->users->touchLogin((int) $user['id']);
        Auth::login($user);

        return Response::data([
            'user'        => UserRepository::toPublic($user),
            'permissions' => Permissions::forRole($user['role']),
            'csrfToken'   => Csrf::token(),
        ]);
    }

    /** POST /api/v1/auth/logout */
    public function logout(Request $request): Response
    {
        Auth::logout();
        return Response::noContent();
    }

    /** PATCH /api/v1/profil */
    public function updateProfile(Request $request): Response
    {
        $user = Auth::require();
        $v = new Validator($request->json());
        $v->onlyAllowed(['firstName', 'lastName', 'neighborhood', 'emailNotifications']);
        $first = $v->string('firstName', 'Ime', 2, 60);
        $last = $v->string('lastName', 'Prezime', 2, 60);
        $neighborhood = $v->string('neighborhood', 'Kvart', 0, 100, required: false);
        $emailNotifications = $v->has('emailNotifications') ? $v->bool('emailNotifications', 'Obavijesti e-poštom') : null;
        $v->throwIfFailed();

        $this->users->updateProfile((int) $user['id'], $first, $last, $neighborhood);
        if ($emailNotifications !== null) {
            $this->users->setEmailNotifications((int) $user['id'], $emailNotifications);
        }
        return Response::data(UserRepository::toPublic($this->users->findById((int) $user['id'])));
    }

    /** PATCH /api/v1/profil/lozinka */
    public function changePassword(Request $request): Response
    {
        $user = Auth::require();
        RateLimiter::hit('password', (string) $user['id'], 10, 900);

        $data = $request->json();
        $v = new Validator($data);
        $current = $v->string('currentPassword', 'Trenutna lozinka', 1, 200, trim: false);
        $new = $v->password('newPassword', 'Nova lozinka');
        if (($data['newPasswordConfirm'] ?? null) !== ($data['newPassword'] ?? null)) {
            $v->addError('newPasswordConfirm', 'Lozinke se ne podudaraju.');
        }
        $v->throwIfFailed();

        if (!password_verify($current, $user['password_hash'])) {
            throw HttpException::validation(['currentPassword' => 'Trenutna lozinka nije ispravna.']);
        }
        if (password_verify($new, $user['password_hash'])) {
            throw HttpException::validation(['newPassword' => 'Nova lozinka mora se razlikovati od trenutne.']);
        }

        $this->users->updatePassword((int) $user['id'], password_hash($new, PASSWORD_DEFAULT));
        // nova lozinka poništava sve ostale sesije; ova sesija dobiva novi ID i pečat
        $fresh = $this->users->findById((int) $user['id']);
        Auth::login($fresh);
        return Response::data(['message' => 'Lozinka je promijenjena.', 'csrfToken' => Csrf::token()]);
    }

    /** Pretvara "/email" iz JSON Scheme u ključ polja "email". */
    public static function schemaToFields(array $errors): array
    {
        $out = [];
        foreach ($errors as $path => $message) {
            $out[ltrim((string) $path, '/') ?: '_body'] = $message;
        }
        return $out;
    }
}
