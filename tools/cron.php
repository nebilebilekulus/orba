<?php
declare(strict_types=1);
// cPanel cron every 15 minutes: php /path/to/tools/cron.php
// Sends queued e-mail. Config only from config/config.php.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$root = dirname(__DIR__);
require $root . '/src/Core/Config.php';
require $root . '/src/Core/Db.php';
require $root . '/src/Infra/MailTransport.php';
require $root . '/src/Infra/SmtpTransport.php';
require $root . '/src/Infra/MailQueue.php';
use Orba\Core\{Config, Db};
use Orba\Infra\{MailQueue, SmtpTransport};

Config::load($root);
$smtp = Config::get('smtp');
if (!is_array($smtp) || ($smtp['host'] ?? '') === '') { fwrite(STDERR, "smtp not configured\n"); exit(0); }
$lock = fopen(sys_get_temp_dir() . '/orba-cron.lock', 'c');
if (!flock($lock, LOCK_EX | LOCK_NB)) { exit(0); } // previous run still going
$r = (new MailQueue(Db::pdo()))->process(new SmtpTransport($smtp));
echo date('c') . " sent={$r['sent']} retry={$r['retry']} failed={$r['failed']}\n";
