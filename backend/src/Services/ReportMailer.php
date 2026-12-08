<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Database;
use App\Repositories\ReportRepository;

/**
 * Poruke e-poštom o prijavama: potvrda primitka, promjena statusa i nova prijava za nadležnu službu.
 * Zatvara petlju povratne informacije – građanin ne mora ništa provjeravati, sustav mu se sam javi.
 */
final class ReportMailer
{
    /** Potvrda primitka s brojem prijave (registrirani korisnik ili građanin bez računa). */
    public static function confirmation(array $report, string $to): void
    {
        $no = self::no((int) $report['id']);
        $body = "Poštovani,\n\n"
            . "vaša prijava je zaprimljena i ima broj {$no}.\n\n"
            . "Problem: {$report['title']}\n"
            . "Kategorija: {$report['category_name']}\n"
            . 'Nadležna služba: ' . ($report['category_department'] ?: '—') . "\n"
            . 'Adresa: ' . ($report['address'] ?: 'označena na karti') . "\n\n"
            . "Stanje prijave možete pratiti ovdje:\n" . self::link((int) $report['id']) . "\n\n"
            . "Javit ćemo vam se e-poštom svaki put kad se status promijeni – ne morate nikoga zvati.\n"
            . self::footer($report);
        Mailer::send($to, "Prijava {$no} je zaprimljena", $body);
    }

    /** Promjena statusa: svim pratiteljima koji žele e-poštu (osim onoga tko je promijenio) i građaninu bez računa. */
    public static function statusChanged(array $report, string $newStatus, string $note, ?int $actorId): int
    {
        $no = self::no((int) $report['id']);
        $label = ReportRepository::STATUS_LABELS[$newStatus] ?? $newStatus;
        $explain = [
            'potvrdena' => 'Služba je potvrdila problem.',
            'u_tijeku'  => 'Služba radi na rješavanju problema.',
            'rijesena'  => 'Služba je označila problem riješenim. Hvala što ste ga prijavili!',
            'odbijena'  => 'Služba je odbila prijavu.',
            'nova'      => 'Prijava je ponovno otvorena.',
        ][$newStatus] ?? '';
        $body = "Poštovani,\n\n"
            . "prijava {$no} „{$report['title']}” sada ima status: {$label}.\n"
            . ($explain !== '' ? $explain . "\n" : '')
            . ($note !== '' ? "\nNapomena službe: {$note}\n" : '')
            . "\nPrijava: " . self::link((int) $report['id']) . "\n";

        $sent = 0;
        foreach (self::followerEmails((int) $report['id'], $actorId) as $email) {
            $sent += (int) Mailer::send($email, "Prijava {$no}: {$label}", $body . self::footer(null));
        }
        if (!empty($report['reporter_email']) && (int) ($report['reporter_notify'] ?? 0) === 1) {
            $sent += (int) Mailer::send((string) $report['reporter_email'], "Prijava {$no}: {$label}", $body . self::footer($report));
        }
        return $sent;
    }

    /** Nova prijava stiže na adresu nadležne službe (ako je zadana u kategoriji). */
    public static function newForDepartment(array $report, ?string $departmentEmail): void
    {
        if ($departmentEmail === null || $departmentEmail === '') {
            return;
        }
        $no = self::no((int) $report['id']);
        $body = "Nova prijava za službu: " . ($report['category_department'] ?: $report['category_name']) . "\n\n"
            . "Broj: {$no}\n"
            . "Problem: {$report['title']}\n"
            . "Kategorija: {$report['category_name']}\n"
            . 'Adresa: ' . ($report['address'] ?: '—') . "\n"
            . "Koordinate: {$report['latitude']}, {$report['longitude']}\n\n"
            . "Opis:\n{$report['description']}\n\n"
            . "Obrada prijave: " . self::link((int) $report['id']) . "\n"
            . "Promjenom statusa u aplikaciji građanin automatski dobiva obavijest.\n";
        Mailer::send($departmentEmail, "Nova prijava {$no}: {$report['title']}", $body);
    }

    /** Potpis odjave: HMAC s tajnom koja postoji samo u bazi (sažetak tokena prijave). */
    public static function unsubscribeSignature(array $report): ?string
    {
        if (empty($report['reporter_token_hash'])) {
            return null;
        }
        return hash_hmac('sha256', 'odjava|' . (int) $report['id'], (string) $report['reporter_token_hash']);
    }

    // ---------------------------------------------------------------------

    /** @return list<string> */
    private static function followerEmails(int $reportId, ?int $exceptUserId): array
    {
        return array_column(Database::get()->fetchAll(
            'SELECT u.email FROM report_subscriptions s JOIN users u ON u.id = s.user_id
             WHERE s.report_id = :r AND u.is_active = 1 AND u.email_notifications = 1 AND u.id <> :ex',
            ['r' => $reportId, 'ex' => $exceptUserId ?? 0]
        ), 'email');
    }

    private static function footer(?array $guestReport): string
    {
        $text = "\n—\nKvartFix · prijava i praćenje komunalnih problema\n";
        if ($guestReport !== null && ($sig = self::unsubscribeSignature($guestReport)) !== null) {
            return $text . "Ne želite više obavijesti o ovoj prijavi? " . self::base() . '/prijave/' . (int) $guestReport['id'] . "/odjava?potpis={$sig}\n";
        }
        return $text . "Obavijesti e-poštom možete isključiti u svom profilu.\n";
    }

    private static function link(int $id): string
    {
        return self::base() . '/prijave/' . $id;
    }

    private static function base(): string
    {
        return rtrim((string) (Config::get('app.frontend_url') ?? Config::get('app.url', 'http://localhost:8000')), '/');
    }

    private static function no(int $id): string
    {
        return str_pad((string) $id, 4, '0', STR_PAD_LEFT);
    }
}
