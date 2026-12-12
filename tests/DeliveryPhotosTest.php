<?php
declare(strict_types=1);
// php tests/DeliveryPhotosTest.php  (needs scratch MariaDB and the GD extension; see MigratorTest for env vars)
foreach (['Infra/Migrator', 'Infra/MailTransport', 'Infra/MailQueue', 'Core/I18n', 'Core/PasswordPolicy', 'Infra/UserAdmin', 'Infra/Needs', 'Infra/Receiving', 'Infra/ImageEncoder', 'Infra/DeliveryPhotos'] as $f) { require __DIR__ . "/../src/$f.php"; }

use Orba\Infra\{DeliveryPhotos, Migrator, Receiving, UserInputException};

$pdo = new PDO(getenv('ORBA_TEST_DSN') ?: 'mysql:unix_socket=/tmp/mdb.sock;dbname=orba_t', getenv('ORBA_TEST_USER') ?: 'root', getenv('ORBA_TEST_PASS') ?: '');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('SET NAMES utf8mb4');
$pdo->exec('SET FOREIGN_KEY_CHECKS=0');
foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t) { $pdo->exec("DROP TABLE `$t`"); }
$pdo->exec('SET FOREIGN_KEY_CHECKS=1');
(new Migrator($pdo, __DIR__ . '/../database/migrations'))->run();

$fail = 0;
function check(string $what, bool $ok): void { global $fail; echo ($ok ? 'ok   ' : 'FAIL ') . $what . "\n"; if (!$ok) { $fail++; } }
function err(callable $f): ?array { try { $f(); } catch (UserInputException $e) { return $e->keys; } return null; }
$one = fn(string $sql, array $a = []) => (function () use ($pdo, $sql, $a) { $s = $pdo->prepare($sql); $s->execute($a); return $s->fetchColumn(); })();

$tmp = sys_get_temp_dir() . '/orba-photo-test-' . getmypid();
@mkdir($tmp, 0777, true);
$mk = function (string $name, int $w, int $h, string $kind = 'jpeg') use ($tmp): array {
    $im = imagecreatetruecolor($w, $h); imagefill($im, 0, 0, imagecolorallocate($im, 200, 30, 30));
    $path = "$tmp/$name"; $kind === 'png' ? imagepng($im, $path) : imagejpeg($im, $path, 90);
    return ['name' => [$name], 'tmp_name' => [$path], 'error' => [UPLOAD_ERR_OK]];
};

$pdo->exec("INSERT INTO organizations (id,name,slug,created_at,updated_at) VALUES ('o1','A','a',NOW(),NOW()),('o2','B','b',NOW(),NOW())");
$pdo->exec("INSERT INTO units_of_measure (id,code,name,symbol) VALUES ('u1','kom','Komad','kom')");
$pdo->exec("INSERT INTO locations (id,organization_id,code,name,is_active,created_at,updated_at) VALUES ('l1','o1','Z','Zvezdara',1,NOW(),NOW()),('l2','o1','V','Voždovac',1,NOW(),NOW())");
$pdo->exec("INSERT INTO users (id,email,password_hash,full_name,language_preference,is_active,must_change_password,created_at,updated_at) VALUES ('u1','a@x.rs','x','Ana','sr-Latn',1,0,NOW(),NOW())");
$pdo->exec("INSERT INTO memberships (id,organization_id,user_id,status,location_access_scope,created_at,updated_at) VALUES ('mA','o1','u1','active','all',NOW(),NOW())");
$pdo->exec("INSERT INTO products (id,organization_id,base_unit_id,name,is_active,created_at,updated_at) VALUES ('p1','o1','u1','Ariel',1,NOW(),NOW())");
$pdo->exec("INSERT INTO suppliers (id,organization_id,name,fulfilment_mode,is_active,created_at,updated_at) VALUES ('s1','o1','Alfa','delivery',1,NOW(),NOW())");
$po = function (string $id) use ($pdo) {
    $pdo->exec("INSERT INTO purchase_orders (id,organization_id,supplier_id,order_number,status,created_by_membership_id,ordered_at,currency,created_at,updated_at) VALUES ('$id','o1','s1','PO-$id','ordered','mA',NOW(),'RSD',NOW(),NOW())");
    $pdo->exec("INSERT INTO purchase_order_items (id,organization_id,purchase_order_id,product_id,quantity,unit_id,created_at) VALUES ('i$id','o1','$id','p1',5,'u1',NOW())");
};

$ph = new DeliveryPhotos($pdo, $tmp . '/storage'); $r = new Receiving($pdo);

// ---- policy
check('default policy is "recommended"', $ph->policy('o1', 'l1') === 'recommended');
$ph->setPolicies('o1', [['org', '', 'required'], ['location', 'l2', 'off']]);
check('organisation policy applies', $ph->policy('o1', 'l1') === 'required');
check('location policy beats organisation', $ph->policy('o1', 'l2') === 'off');
$ph->setPolicies('o1', [['location', 'l2', ''], ['location', 'zz', 'required'], ['org', '', 'bogus']]);
check('empty value inherits again; unknown location and bad value are ignored', $ph->policy('o1', 'l2') === 'required' && count($ph->policies('o1')) === 1);
check('another organisation is not affected', $ph->policy('o2', 'l1') === 'recommended');
$ph->setPolicies('o1', [['org', '', '']]);

// ---- storing
$big = $mk('big.jpg', 3200, 2400);
$d = $ph->store('o1', $big, false);
check('one file stored, resized to 1600 px on the long side', count($d) === 1 && $d[0]['width'] === 1600 && $d[0]['height'] === 1200);
check('file exists under storage/delivery-photos/<org>/', is_file("$tmp/storage/delivery-photos/o1/{$d[0]['file']}") && $d[0]['bytes'] > 0);
$small = $ph->store('o1', $mk('s.png', 400, 300, 'png'), false);
check('small PNG is kept at size and re-encoded as JPEG', $small[0]['width'] === 400 && str_ends_with($small[0]['file'], '.jpg') && getimagesize("$tmp/storage/delivery-photos/o1/{$small[0]['file']}")[2] === IMAGETYPE_JPEG);
file_put_contents("$tmp/fake.jpg", '<?php echo 1; ?>');
check('a non-image is refused (type)', err(fn() => $ph->store('o1', ['name' => ['fake.jpg'], 'tmp_name' => ["$tmp/fake.jpg"], 'error' => [UPLOAD_ERR_OK]], false)) === ['receiving.error_photo_type']);
check('PHP ini size error maps to the size message', err(fn() => $ph->store('o1', ['name' => ['x'], 'tmp_name' => [''], 'error' => [UPLOAD_ERR_INI_SIZE]], false)) === ['receiving.error_photo_size']);
check('other upload error maps to the upload message', err(fn() => $ph->store('o1', ['name' => ['x'], 'tmp_name' => [''], 'error' => [UPLOAD_ERR_PARTIAL]], false)) === ['receiving.error_photo_upload']);
check('"no file" entries are skipped', $ph->store('o1', ['name' => [''], 'tmp_name' => [''], 'error' => [UPLOAD_ERR_NO_FILE]], false) === []);
check('a file not uploaded through HTTP is refused when checking is on', err(fn() => $ph->store('o1', $mk('h.jpg', 10, 10))) === ['receiving.error_photo_upload']);
$four = ['name' => ['a', 'b', 'c', 'd'], 'tmp_name' => array_fill(0, 4, $big['tmp_name'][0]), 'error' => array_fill(0, 4, UPLOAD_ERR_OK)];
check('more than 3 files refused', err(fn() => $ph->store('o1', $four, false)) === ['receiving.error_photo_many']);
$before = count(glob("$tmp/storage/delivery-photos/o1/*"));
check('a bad file in the batch removes the good ones already written', err(fn() => $ph->store('o1', ['name' => ['a', 'b'], 'tmp_name' => [$big['tmp_name'][0], "$tmp/fake.jpg"], 'error' => [0, 0]], false)) === ['receiving.error_photo_type'] && count(glob("$tmp/storage/delivery-photos/o1/*")) === $before);
$ph->discard($small, 'o1');
check('discard removes the file', !is_file("$tmp/storage/delivery-photos/o1/{$small[0]['file']}"));

// ---- receiving with the policy
$po('A'); $po('B'); $po('C');
check('required + no photo: refused, nothing recorded', err(fn() => $r->receive('o1', 'mA', 'A', 'l1', null, [], [], false, ['l1'], 'k1', [], 'required')) === ['receiving.error_photo_required'] && (int)$one('SELECT COUNT(*) FROM deliveries') === 0 && $one("SELECT status FROM purchase_orders WHERE id='A'") === 'ordered');
$res = $r->receive('o1', 'mA', 'A', 'l1', 'OT-1', [], [], false, ['l1'], 'k1', $d, 'required');
check('required + photo: recorded with the photo row', $res['photos'] === 1 && !$res['duplicate'] && (int)$one('SELECT COUNT(*) FROM delivery_photos WHERE delivery_id = ?', [$res['delivery_id']]) === 1);
$res2 = $r->receive('o1', 'mA', 'B', 'l1', null, [], [], false, ['l1'], 'k2', [], 'recommended');
check('recommended + no photo: accepted without photo', $res2['photos'] === 0 && $one("SELECT status FROM purchase_orders WHERE id='B'") === 'received');
$res3 = $r->receive('o1', 'mA', 'C', 'l1', null, [], [], false, ['l1'], 'k3', [], 'off');
check('off: accepted', $res3['photos'] === 0);
$dup = $r->receive('o1', 'mA', 'A', 'l1', 'OT-1', [], [], false, ['l1'], 'k1', $d, 'required');
check('same idempotency key: duplicate, no second photo row', $dup['duplicate'] === true && $dup['delivery_id'] === $res['delivery_id'] && (int)$one('SELECT COUNT(*) FROM delivery_photos') === 1);

// ---- later additions, serving, listing
$new = $ph->store('o1', $mk('late.jpg', 800, 600), false);
check('photo can be added later to a receipt without one', $ph->addLater('o1', 'mA', $res2['delivery_id'], $new) === 1 && (int)$one('SELECT COUNT(*) FROM delivery_photos WHERE delivery_id = ?', [$res2['delivery_id']]) === 1);
$more = $ph->store('o1', $mk('m.jpg', 100, 100), false);
check('adding nothing is an error', err(fn() => $ph->addLater('o1', 'mA', $res2['delivery_id'], [])) === ['receiving.error_photo_none']);
$three = array_merge($ph->store('o1', $mk('m1.jpg', 100, 100), false), $ph->store('o1', $mk('m2.jpg', 100, 100), false), $more);
check('limit of 3 per receipt enforced when adding later; files discarded', err(fn() => $ph->addLater('o1', 'mA', $res2['delivery_id'], $three)) === ['receiving.error_photo_many'] && !is_file("$tmp/storage/delivery-photos/o1/{$more[0]['file']}"));
check('unknown delivery: not found, file discarded', err(fn() => $ph->addLater('o1', 'mA', 'nope', $new)) === ['receiving.error_not_found']);
$pid = $one('SELECT id FROM delivery_photos WHERE delivery_id = ?', [$res['delivery_id']]);
check('resolve returns the file for its own organisation', is_file((string)$ph->resolve('o1', $pid)));
check('resolve refuses another organisation', $ph->resolve('o2', $pid) === null && $ph->resolve('o1', 'nope') === null);
$list = $ph->recent('o1', null);
check('recent lists 3 receipts, newest first, with photo ids', count($list) === 3 && array_sum(array_map(fn($x) => count($x['photos']), $list)) === 2);
check('recent honours location scope', count($ph->recent('o1', ['l1'])) === 3 && $ph->recent('o1', ['l2']) === [] && $ph->recent('o1', []) === []);
check('recent shows who received it and the supplier', $list[0]['receiver'] === 'Ana' && $list[0]['supplier'] === 'Alfa');

// ---- goods for resale need a confirmation (R-10)
$po('D'); $po('E');
$pdo->exec("INSERT INTO product_attributes (organization_id, product_id, indicative_price, for_resale, updated_at) VALUES ('o1','p1',NULL,1,NOW())");
check('lines carry the resale flag', $r->lines('o1', 'D')[0]['resale'] === true);
check('resale goods without confirmation: refused, nothing recorded', err(fn() => $r->receive('o1', 'mA', 'D', 'l1', null, [], [], false, ['l1'], 'kD1')) === ['receiving.error_resale'] && $one("SELECT status FROM purchase_orders WHERE id='D'") === 'ordered' && (int)$one("SELECT COUNT(*) FROM deliveries WHERE purchase_order_id='D'") === 0);
$rd = $r->receive('o1', 'mA', 'D', 'l1', null, [], [], false, ['l1'], 'kD2', [], 'off', true);
check('with the confirmation it is received and audited', $rd['closed'] === true && (int)$one("SELECT COUNT(*) FROM audit_logs WHERE action='delivery.resale_confirmed' AND entity_id=?", [$rd['delivery_id']]) === 1);
$pdo->exec("UPDATE product_attributes SET for_resale = 0");
$re = $r->receive('o1', 'mA', 'E', 'l1', null, [], [], false, ['l1'], 'kE1', [], 'off');
check('ordinary goods need no confirmation and leave no audit row', $re['closed'] === true && (int)$one("SELECT COUNT(*) FROM audit_logs WHERE action='delivery.resale_confirmed'") === 1);

array_map('unlink', glob("$tmp/storage/delivery-photos/o1/*") ?: []);
echo $fail === 0 ? "\nALL OK\n" : "\n$fail FAILED\n";
exit($fail === 0 ? 0 : 1);
