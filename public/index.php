<?php
declare(strict_types=1);

use Orba\Core\{Auth, Config, Csrf, Db, I18n, Session};
use Orba\Http\{AccountController, ApprovalController, CatalogController, NeedController, NeedSettingsController, OrderController, ProductController, ReceivingController, ReportController, RoleController, Router, SupplierController, UserController, View};
use Orba\Infra\{MailProbe, Migrator, NeedsReset, ProcuraActiveChain, ProcuraCompare, ProcuraImporter};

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
Auth::refresh();
$locale = (string)(Session::get('locale') ?? Auth::user()['locale'] ?? Config::get('default_locale', 'sr-Latn'));
if (isset($_GET['lang']) && in_array($_GET['lang'], I18n::LOCALES, true)) { $locale = $_GET['lang']; Session::put('locale', $locale); }
I18n::init($root . '/lang', $locale);
View::$dir = $root . '/templates';

// U-06: a temporary password must be replaced before anything else is reachable.
$path = rtrim(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/', '/') ?: '/';
if (Auth::user() && Auth::mustChangePassword() && !in_array($path, ['/account/password', '/logout'], true)) { View::redirect('/account/password'); }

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
    $rows = (new \Orba\Infra\UserAdmin(Db::pdo()))->search($org);
    $stats = [
        'users' => count(array_filter($rows, fn($u) => (int)$u['is_active'] === 1)),
        'never' => count(array_filter($rows, fn($u) => $u['last_login_at'] === null && (int)$u['is_active'] === 1)),
        'unverified' => count(array_filter($rows, fn($u) => $u['email_verified_at'] === null && (int)$u['is_active'] === 1)),
    ];
    View::render('dashboard/index', ['stats' => $stats, 'active' => 'dashboard']);
});
$r->get('/users', static fn() => UserController::index());
$r->get('/users/new', static fn() => UserController::create());
$r->post('/users', static fn() => UserController::store());
$r->get('/users/{id}', static fn(array $p) => UserController::edit($p));
$r->post('/users/{id}', static fn(array $p) => UserController::update($p));
$r->post('/users/{id}/reset', static fn(array $p) => UserController::reset($p));
$r->post('/users/{id}/deactivate', static fn(array $p) => UserController::setActive($p, false));
$r->post('/users/{id}/activate', static fn(array $p) => UserController::setActive($p, true));
$r->get('/products', static fn() => ProductController::index());
$r->get('/products/link', static fn() => ProductController::linkPage());
$r->get('/products/group', static fn() => ProductController::groupPage());
$r->post('/products/group', static fn() => ProductController::groupSave());
$r->post('/products/link', static fn() => ProductController::linkSave());
$r->get('/products/new', static fn() => ProductController::create());
$r->post('/products', static fn() => ProductController::store());
$r->get('/products/{id}', static fn(array $p) => ProductController::edit($p));
$r->post('/products/{id}', static fn(array $p) => ProductController::update($p));
$r->post('/products/{id}/attributes', static fn(array $p) => ProductController::attributes($p));
$r->post('/products/{id}/aliases', static fn(array $p) => ProductController::aliases($p));
$r->post('/products/{id}/price', static fn(array $p) => ProductController::price($p));
$r->post('/products/{id}/stock-rules', static fn(array $p) => ProductController::stockRules($p));
$r->post('/products/{id}/links', static fn(array $p) => ProductController::links($p));
$r->post('/products/{id}/image', static fn(array $p) => ProductController::image($p));
$r->get('/categories', static fn() => ProductController::categories());
$r->post('/categories', static fn() => ProductController::saveCategories());
$r->get('/roles', static fn() => RoleController::index());
$r->get('/roles/new', static fn() => RoleController::create());
$r->post('/roles', static fn() => RoleController::store());
$r->get('/roles/{id}', static fn(array $p) => RoleController::edit($p));
$r->post('/roles/{id}', static fn(array $p) => RoleController::update($p));
$r->get('/roles/{id}/catalog', static fn(array $p) => RoleController::catalog($p));
$r->post('/roles/{id}/catalog', static fn(array $p) => RoleController::saveCatalog($p));
$r->get('/needs', static fn() => NeedController::index());
$r->get('/needs/new', static fn() => NeedController::create());
$r->post('/needs', static fn() => NeedController::store());
$r->post('/needs/{id}/cancel', static fn(array $p) => NeedController::cancel($p));
$r->post('/needs/{id}/add', static fn(array $p) => NeedController::add($p));
$r->get('/orders', static fn() => OrderController::index());
$r->get('/shopping', static fn() => OrderController::shopping());
$r->post('/orders/supplier', static fn() => OrderController::supplier());
$r->post('/orders/hold', static fn() => OrderController::hold());
$r->post('/orders/place', static fn() => OrderController::place());
$r->get('/receiving', static fn() => ReceivingController::index());
$r->post('/receiving/delivery/{id}/photo', static fn(array $p) => ReceivingController::addPhoto($p));
$r->post('/receiving/{id}', static fn(array $p) => ReceivingController::receive($p));
$r->get('/settings/needs', static fn() => NeedSettingsController::show());
$r->post('/settings/needs', static fn() => NeedSettingsController::save());
$r->get('/settings/price-age', static fn() => NeedSettingsController::priceAge());
$r->post('/settings/price-age', static fn() => NeedSettingsController::savePriceAge());
$r->get('/settings/password', static fn() => NeedSettingsController::password());
$r->post('/settings/password', static fn() => NeedSettingsController::savePassword());
$r->post('/settings/receiving', static fn() => NeedSettingsController::saveReceiving());
$r->get('/settings/approvals', static fn() => ApprovalController::settings());
$r->post('/settings/approvals', static fn() => ApprovalController::saveSettings());
$r->get('/reports', static fn() => ReportController::index());
$r->get('/approvals', static fn() => ApprovalController::index());
$r->post('/approvals/{id}', static fn(array $p) => ApprovalController::decide($p));
$r->get('/suppliers', static fn() => SupplierController::index());
$r->get('/suppliers/new', static fn() => SupplierController::create());
$r->post('/suppliers/new', static fn() => SupplierController::store());
$r->post('/suppliers/merge', static fn() => SupplierController::merge());
$r->post('/suppliers/apply-confirmed', static fn() => SupplierController::applyConfirmed());
$r->get('/suppliers/{id}', static fn(array $p) => SupplierController::edit($p));
$r->post('/suppliers/{id}', static fn(array $p) => SupplierController::update($p));
$r->get('/catalog/quick', static fn() => CatalogController::quick());
$r->get('/catalog/search', static fn() => CatalogController::search());
$r->get('/media/delivery/{id}', static fn(array $p) => ReceivingController::photo($p));
$r->get('/media/product/{id}', static fn(array $p) => CatalogController::thumb($p));
$r->get('/account', static fn() => AccountController::show());
$r->post('/account', static fn() => AccountController::save());
$r->get('/account/password', static fn() => AccountController::passwordForm());
$r->post('/account/password', static fn() => AccountController::passwordSave());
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
        try { $report = (new ProcuraActiveChain(Db::pdo()))->analyze($file); } catch (Throwable $e) { $error = $e->getMessage(); }
    }
    View::render('system/import', ['files' => $dumps(), 'selected' => $file ? basename($file) : null, 'report' => $report, 'error' => $error ?? Session::flash('error'), 'done' => Session::flash('done'), 'active' => 'system']);
});
$r->get('/system/compare', static function () use ($dumps, $pickDump, $requireSystem): void {
    $requireSystem();
    $report = null; $error = null; $file = $pickDump();
    if ($file !== null) {
        try { $report = (new ProcuraCompare(Db::pdo()))->compare($file); } catch (Throwable $e) { $error = $e->getMessage(); }
    }
    View::render('system/compare', ['files' => $dumps(), 'selected' => $file ? basename($file) : null, 'report' => $report, 'error' => $error, 'active' => 'system']);
});
$r->post('/system/import', static function () use ($requireLogin, $requirePost, $pickDump, $requireSystem): void {
    $requireSystem(); $requirePost();
    $file = $pickDump();
    if ($file === null || ($_POST['confirm_backup'] ?? '') !== '1' || trim((string)($_POST['confirm_word'] ?? '')) !== 'UVOZ') {
        Session::flash('error', t('import.confirm_required')); View::redirect('/system/import');
    }
    try {
        $u = Auth::user();
        $rep = (new ProcuraActiveChain(Db::pdo()))->run($file, $u['membership_id'] ?? null, $_SERVER['REMOTE_ADDR'] ?? null, (string)($_SERVER['HTTP_USER_AGENT'] ?? ''));
        $i = $rep['imported'];
        Session::flash('done', t('chain.done', ['r' => $i['requisitions'], 'i' => $i['requisition_items'], 'p' => $i['purchase_orders'], 'd' => $i['deliveries']]));
    } catch (Throwable $e) { Session::flash('error', $e->getMessage()); }
    View::redirect('/system/import');
});
$r->get('/system/reset-needs', static function () use ($requireSystem): void {
    $requireSystem();
    $reset = new NeedsReset(Db::pdo());
    View::render('system/reset_needs', ['preview' => $reset->preview(), 'blocked' => $reset->blocked(), 'error' => Session::flash('error'), 'done' => Session::flash('done'), 'active' => 'system']);
});
$r->post('/system/reset-needs', static function () use ($requireSystem, $requirePost, $root): void {
    $requireSystem(); $requirePost();
    if (($_POST['confirm_backup'] ?? '') !== '1' || trim((string)($_POST['confirm_word'] ?? '')) !== 'OBRISI') {
        Session::flash('error', t('chain.reset_confirm_required')); View::redirect('/system/reset-needs');
    }
    try {
        $u = Auth::user();
        $d = (new NeedsReset(Db::pdo(), $root . '/storage'))->run($u['membership_id'] ?? null, $_SERVER['REMOTE_ADDR'] ?? null, (string)($_SERVER['HTTP_USER_AGENT'] ?? ''));
        Session::flash('done', t('chain.reset_done', ['r' => $d['requisitions'], 'i' => $d['requisition_items'], 'p' => $d['purchase_orders'], 'd' => $d['deliveries']]));
    } catch (Throwable $e) { Session::flash('error', $e->getMessage()); }
    View::redirect('/system/reset-needs');
});

$r->dispatch($_SERVER['REQUEST_METHOD'], $_SERVER['REQUEST_URI'] ?? '/');
