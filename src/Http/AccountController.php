<?php
declare(strict_types=1);
namespace Orba\Http;

use Orba\Core\{Auth, Csrf, Db, I18n, Session};
use Orba\Infra\{MailQueue, Notifier, UserAdmin, UserInputException};

/** /account: own language, phone, notification preferences (U-12) and password change (U-06/U-07). */
final class AccountController
{
    private static function user(bool $post = false): array
    {
        $u = Auth::user();
        if (!$u) { View::redirect('/login'); }
        if ($post && !Csrf::valid($_POST['_csrf'] ?? null)) { http_response_code(419); exit(t('app.csrf_failed')); }
        return $u;
    }

    private static function ctx(): array { return [$_SERVER['REMOTE_ADDR'] ?? '', (string)($_SERVER['HTTP_USER_AGENT'] ?? '')]; }

    public static function show(): void
    {
        $u = self::user();
        $pdo = Db::pdo();
        $st = $pdo->prepare('SELECT full_name, email, phone, language_preference FROM users WHERE id = ?');
        $st->execute([$u['id']]);
        $row = $st->fetch();
        $n = new Notifier($pdo, new MailQueue($pdo));
        $prefs = [];
        foreach (array_keys(Notifier::EVENTS) as $ev) { $prefs[$ev] = $n->channelsFor($u['id'], $ev); }
        View::render('account/index', ['row' => $row, 'prefs' => $prefs, 'events' => array_keys(Notifier::EVENTS), 'locales' => I18n::LOCALES,
            'done' => Session::flash('done'), 'errors' => [], 'active' => 'account']);
    }

    public static function save(): void
    {
        $u = self::user(true);
        $pdo = Db::pdo(); [$ip, $ua] = self::ctx();
        try {
            (new UserAdmin($pdo))->updateProfile($u['organization_id'], $u['membership_id'], $u['id'], (string)($_POST['phone'] ?? ''), (string)($_POST['language'] ?? 'sr-Latn'), $ip, $ua);
        } catch (UserInputException $e) {
            Session::flash('done', t_err($e->keys[0])); View::redirect('/account');
        }
        $n = new Notifier($pdo, new MailQueue($pdo));
        $sent = (array)($_POST['prefs'] ?? []);
        foreach (array_keys(Notifier::EVENTS) as $ev) { $n->setPreference($u['id'], $ev, 'email', !empty($sent[$ev]['email'])); }
        Session::put('locale', (string)($_POST['language'] ?? 'sr-Latn'));
        Session::flash('done', t('account.saved'));
        View::redirect('/account');
    }

    public static function passwordForm(): void
    {
        self::user();
        View::render('account/password', ['errors' => [], 'forced' => Auth::mustChangePassword(), 'active' => 'account']);
    }

    public static function passwordSave(): void
    {
        $u = self::user(true);
        [$ip, $ua] = self::ctx();
        try {
            (new UserAdmin(Db::pdo()))->changePassword($u['organization_id'], $u['membership_id'], $u['id'], (string)($_POST['current'] ?? ''), (string)($_POST['new'] ?? ''), (string)($_POST['confirm'] ?? ''), $ip, $ua);
        } catch (UserInputException $e) {
            http_response_code(422);
            View::render('account/password', ['errors' => $e->keys, 'forced' => Auth::mustChangePassword(), 'active' => 'account']);
            return;
        }
        $u['must_change'] = false; Session::put('user', $u);
        session_regenerate_id(true);
        Session::flash('done', t('account.pw_changed'));
        View::redirect('/account');
    }
}
