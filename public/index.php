<?php
declare(strict_types=1);

use Orba\Core\{Auth, Config, Csrf, Db, I18n, Session};
use Orba\Http\{Router, Users, View};
use Orba\Infra\{MailProbe, Migrator, ProcuraImporter};

$root = dirname(__DIR__);
spl_autoload_register(static function (string $class) use ($root): void {
    if (str_starts_with($class, 'Orba\\')) {
        $file = $root . '/src/' . str_replace('\\', '/', substr($class, 5)) . '.php';
        if (is_file($file)) { require $file; }
    }
});
require $root . '/src/helpers.php';
Config::load($root);
date_default_timezone_set((string)Config::get('timezone', 'Europe/Belgrade'));
Session::start();
$locale = (string)(Session::get('locale') ?? Auth::user()['locale'] ?? Config::get('default_locale', 'sr-Latn'));
if (isset($_GET['lang']) && in_array($_GET['lang'], I18n::LOCALES, true)) { $locale = $_GET['lang']; Session::put('locale', $locale); }
I18n::init($root . '/lang', $locale);
View::$dir = $root . '/templates';

$requirePost = static function (): void {
    if (!Csrf::valid($_POST['_csrf'] ?? null)) { http_response_code(419); exit(t('app.csrf_failed')); }
};
$requireLogin = static function (): void { if (!Auth::user()) { View::redirect('/login'); } };

$requireSystem = static function (): void {
    if (Auth::setupAccess()) { return; }
    if (!Auth::user()) { View::redirect('/login'); }
    if (!Auth::isSuperAdmin()) { http_response_code(403); exit(t('app.forbidden')); }
};
$r = new Router();
$r->get('/login', static function (): void { View::render('auth/login', ['error' => Session::flash('error')], 'layout/plain'); });
$r->post('/login', static function () use ($requirePost): void {
    $requirePost();
    $res = Auth::attempt((string)($_POST['email'] ?? ''), (string)($_POST['password'] ?? ''), $_SERVER['REMOTE_ADDR'] ?? '');
    if (!$res['ok']) { Session::flash('error', t('auth.error_' . $res['error'])); View::redirect('/login'); }
    View::redirect('/');
});
$r->post('/logout', static function () use ($requirePost): void { $requirePost(); Session::destroy(); View::redirect('/login'); });
$r->get('/', static function () use ($requireLogin): void {
    $requireLogin();
    $org = Auth::user()['organization_id'];
    $rows = Users::list($org);
    $stats = [
        'users' => count(array_filter($rows, fn($u) => (int)$u['is_active'] === 1)),
        'never' => count(array_filter($rows, fn($u) => $u['last_login_at'] === null && (int)$u['is_active'] === 1)),
        'unverified' => count(array_filter($rows, fn($u) => $u['email_verified_at'] === null && (int)$u['is_active'] === 1)),
    ];
    View::render('dashboard/index', ['stats' => $stats, 'active' => 'dashboard']);
});
$r->get('/users', static function () use ($requireLogin): void {
    $requireLogin();
    if (!Auth::can('users.manage')) { http_response_code(403); exit(t('app.forbidden')); }
    View::render('users/index', ['users' => Users::list(Auth::user()['organization_id']), 'active' => 'users']);
});
$migrator = static fn(): Migrator => new Migrator(Db::pdo(), dirname(__DIR__) . '/database/migrations');
$r->get('/system/migrations', static function () use ($requireLogin, $migrator, $requireSystem): void {
    $requireSystem();
    View::render('system/migrations', ['status' => $migrator()->status(), 'done' => Session::flash('done'), 'error' => Session::flash('error'), 'active' => 'system']);
});
$r->post('/system/migrations', static function () use ($requireLogin, $requirePost, $migrator, $requireSystem): void {
    $requireSystem(); $requirePost();
    if (($_POST['confirm_backup'] ?? '') !== '1') { Session::flash('error', t('system.backup_required')); View::redirect('/system/migrations'); }
    try { $applied = $migrator()->run(); Session::flash('done', t('system.applied', ['n' => count($applied)])); }
    catch (Throwable $e) { Session::flash('error', $e->getMessage()); }
    View::redirect('/system/migrations');
});

$requireAdmin = static function () use ($requireLogin): void {
    $requireLogin();
    if (!Auth::isSuperAdmin()) { http_response_code(403); exit(t('app.forbidden')); }
};
$smtpCfg = static fn() => Config::get('smtp');
$r->get('/system/mail', static function () use ($requireAdmin, $smtpCfg): void {
    $requireAdmin();
    $c = $smtpCfg();
    View::render('system/mail', ['to' => Auth::user()['email'], 'configured' => is_array($c) && ($c['host'] ?? '') !== '', 'done' => Session::flash('done'), 'error' => Session::flash('error'), 'active' => 'system']);
});
$r->post('/system/mail', static function () use ($requireAdmin, $requirePost, $smtpCfg): void {
    $requireAdmin(); $requirePost();
    $u = Auth::user();
    $res = MailProbe::send($smtpCfg(), $u['email'], $u['name'] ?? null, t('mail.subject'), t('mail.body'));
    if ($res['ok']) { Session::flash('done', t('mail.sent', ['to' => $u['email']])); }
    else { Session::flash('error', t('mail.failed', ['reason' => $res['error'] === 'not_configured' ? t('mail.not_configured') : $res['error']])); }
    View::redirect('/system/mail');
});

$importDir = $root . '/storage/import';
$dumps = static function () use ($importDir): array { $f = glob($importDir . '/*.sql') ?: []; sort($f); return array_map('basename', $f); };
$pickDump = static function () use ($dumps, $importDir): ?string {
    $n = basename((string)($_POST['file'] ?? $_GET['file'] ?? ''));
    return in_array($n, $dumps(), true) ? $importDir . '/' . $n : null;
};
$r->get('/system/import', static function () use ($requireLogin, $dumps, $pickDump, $requireSystem): void {
    $requireSystem();
    $report = null; $error = null; $file = $pickDump();
    if ($file !== null) {
        try { $report = (new ProcuraImporter(Db::pdo()))->dryRun($file); } catch (Throwable $e) { $error = $e->getMessage(); }
    }
    View::render('system/import', ['files' => $dumps(), 'selected' => $file ? basename($file) : null, 'report' => $report, 'error' => $error ?? Session::flash('error'), 'done' => Session::flash('done'), 'active' => 'system']);
});
$r->post('/system/import', static function () use ($requireLogin, $requirePost, $pickDump, $requireSystem): void {
    $requireSystem(); $requirePost();
    $file = $pickDump();
    if ($file === null || ($_POST['confirm_backup'] ?? '') !== '1' || trim((string)($_POST['confirm_word'] ?? '')) !== 'UVOZ') {
        Session::flash('error', t('import.confirm_required')); View::redirect('/system/import');
    }
    try { $rep = (new ProcuraImporter(Db::pdo()))->run($file); Session::flash('done', t('import.done', ['n' => count($rep['tables'])])); }
    catch (Throwable $e) { Session::flash('error', $e->getMessage()); }
    View::redirect('/system/import');
});

$r->dispatch($_SERVER['REQUEST_METHOD'], $_SERVER['REQUEST_URI'] ?? '/');
