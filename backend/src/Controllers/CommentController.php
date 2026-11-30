<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\HttpException;
use App\Core\Permissions;
use App\Core\RateLimiter;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Repositories\CommentRepository;
use App\Repositories\ReportRepository;
use App\Services\ActivityLog;
use App\Services\Notifier;

final class CommentController
{
    private CommentRepository $comments;

    public function __construct()
    {
        $this->comments = new CommentRepository();
    }

    /** GET /api/v1/prijave/{id}/komentari */
    public function index(Request $request): Response
    {
        $report = (new ReportRepository())->find($request->intParam('id')) ?? throw HttpException::notFound('Prijava ne postoji.');
        $viewer = Auth::user();
        $moderator = Permissions::allows($viewer, 'comments.moderate');
        $rows = $this->comments->forReport((int) $report['id'], $moderator);
        return Response::data(array_map(static fn (array $c) => CommentRepository::toPublic($c, $viewer), $rows));
    }

    /** POST /api/v1/prijave/{id}/komentari  { body, isOfficial? } */
    public function store(Request $request): Response
    {
        $user = Auth::require();
        $report = (new ReportRepository())->find($request->intParam('id')) ?? throw HttpException::notFound('Prijava ne postoji.');
        RateLimiter::hit('comment', (string) $user['id'], 20, 600);

        $v = new Validator($request->json());
        $v->onlyAllowed(['body', 'isOfficial']);
        $body = $v->string('body', 'Komentar', 2, 1000);
        $official = $v->bool('isOfficial', 'Službeni odgovor');
        $v->throwIfFailed();

        if ($official && !Permissions::allows($user, 'reports.manage')) {
            throw HttpException::forbidden('Službene odgovore mogu davati samo komunalni referenti.');
        }
        $id = $this->comments->create((int) $report['id'], (int) $user['id'], $body, $official);
        Notifier::reportFollowers(
            (int) $report['id'],
            $official ? 'official' : 'comment',
            ($official ? 'Službeni odgovor' : 'Novi komentar') . " na prijavi „{$report['title']}”.",
            (int) $user['id']
        );
        return Response::created(CommentRepository::toPublic($this->comments->find($id), $user));
    }

    /** PATCH /api/v1/komentari/{id}  { isHidden } – moderacija */
    public function moderate(Request $request): Response
    {
        $user = Auth::requirePermission('comments.moderate');
        $comment = $this->comments->find($request->intParam('id')) ?? throw HttpException::notFound('Komentar ne postoji.');
        $v = new Validator($request->json());
        $v->onlyAllowed(['isHidden']);
        if (!$v->has('isHidden')) {
            $v->addError('isHidden', 'Polje „isHidden” je obavezno.');
        }
        $hidden = $v->bool('isHidden', 'Skriveno');
        $v->throwIfFailed();
        $this->comments->setHidden((int) $comment['id'], $hidden);
        ActivityLog::record($hidden ? 'comment.hide' : 'comment.show', 'comment', (int) $comment['id']);
        return Response::data(CommentRepository::toPublic($this->comments->find((int) $comment['id']), $user));
    }

    /** DELETE /api/v1/komentari/{id} – autor ili moderator */
    public function destroy(Request $request): Response
    {
        $user = Auth::require();
        $comment = $this->comments->find($request->intParam('id')) ?? throw HttpException::notFound('Komentar ne postoji.');
        $isAuthor = (int) $comment['user_id'] === (int) $user['id'];
        if (!$isAuthor && !Permissions::allows($user, 'comments.moderate')) {
            throw HttpException::forbidden('Možete obrisati samo vlastiti komentar.');
        }
        $this->comments->delete((int) $comment['id']);
        if (!$isAuthor) {
            ActivityLog::record('comment.delete', 'comment', (int) $comment['id'], mb_substr($comment['body'], 0, 100));
        }
        return Response::noContent();
    }
}
