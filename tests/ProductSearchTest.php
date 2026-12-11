<?php
declare(strict_types=1);
// php tests/ProductSearchTest.php  (needs scratch MariaDB; see MigratorTest for env vars)
require __DIR__ . '/../src/Infra/Migrator.php';
require __DIR__ . '/../src/Infra/ProductSearch.php';
require __DIR__ . '/../src/Infra/ProductThumbs.php';

use Orba\Infra\{Migrator, ProductSearch, ProductThumbs};

$pdo = new PDO(getenv('ORBA_TEST_DSN') ?: 'mysql:unix_socket=/tmp/mdb.sock;dbname=orba_t', getenv('ORBA_TEST_USER') ?: 'root', getenv('ORBA_TEST_PASS') ?: '');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('SET NAMES utf8mb4'); // same as the application connection (Db::pdo), so UTF-8 fixtures are stored once, not double-encoded
$pdo->exec('SET FOREIGN_KEY_CHECKS=0');
foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t) { $pdo->exec("DROP TABLE `$t`"); }
$pdo->exec('SET FOREIGN_KEY_CHECKS=1');
(new Migrator($pdo, __DIR__ . '/../database/migrations'))->run();

$fail = 0;
function check(string $what, bool $ok): void { global $fail; echo ($ok ? 'ok   ' : 'FAIL ') . $what . "\n"; if (!$ok) { $fail++; } }

$pdo->exec("INSERT INTO organizations (id,name,slug,created_at,updated_at) VALUES ('o1','A','a',NOW(),NOW()),('o2','B','b',NOW(),NOW())");
$pdo->exec("INSERT INTO units_of_measure (id,code,name,symbol) VALUES ('u1','kom','Komad','kom')");
$pdo->exec("INSERT INTO product_categories (id,organization_id,name,created_at) VALUES ('c1','o1','Higijena',NOW()),('c2','o1','Pice',NOW())");
$mk = fn($id, $org, $name, $cat = null, $img = null, $active = 1) => $pdo->prepare("INSERT INTO products (id,organization_id,category_id,base_unit_id,name,image_path,is_active,created_at,updated_at) VALUES (?,?,?,'u1',?,?,?,NOW(),NOW())")->execute([$id, $org, $cat, $name, $img, $active]);
$mk('p1', 'o1', 'Ariel prašak', 'c1', 'p1.png'); $mk('p2', 'o1', 'Hlor 100% čist', 'c1'); $mk('p3', 'o2', 'Ariel tuđ');
$mk('p4', 'o1', 'Đubrivo', 'c2'); $mk('p5', 'o1', 'Stari Ariel', 'c1', null, 0); $mk('p6', 'o1', 'Sredstvo za veš Ariel', 'c1'); $mk('p7', 'o1', 'Arapska kafa', 'c2');
$pdo->exec("INSERT INTO product_search_aliases (id,organization_id,product_id,alias,normalized_alias,created_at) VALUES ('a1','o1','p1','veš prašak','vesprasak',NOW())");
$pdo->exec("INSERT INTO translations (organization_id,entity_type,entity_id,locale,name,status,created_at,updated_at) VALUES ('o1','product','p1','ne','एरियल पाउडर','approved',NOW(),NOW())");

$s = new ProductSearch($pdo);
$ids = fn(array $r) => array_column($r, 'id');

check('one character gives nothing', $s->search('o1', 'a', 'sr-Latn') === []);
check('empty and blank give nothing', $s->search('o1', '', 'sr-Latn') === [] && $s->search('o1', '   ', 'sr-Latn') === []);
$r = $s->search('o1', 'ar', 'sr-Latn');
check('"ar" order: name-prefix ties by length then source, then word-prefix', $ids($r) === ['p7', 'p1', 'p6']);
check('name-prefix hits rank before word-prefix hits', end($r)['id'] === 'p6');
check('inactive product is not offered', !in_array('p5', $ids($r), true));
check('other organisation is not offered', !in_array('p3', $ids($r), true));
check('diacritics ignored: "pras" finds "prašak"', in_array('p1', $ids($s->search('o1', 'pras', 'sr-Latn')), true));
check('diacritics typed: "čist" finds "čist"', in_array('p2', $ids($s->search('o1', 'čist', 'sr-Latn')), true));
check('upper case ignored', in_array('p1', $ids($s->search('o1', 'ARIEL', 'sr-Latn')), true));
check('multi-word: "hlor cist"', $ids($s->search('o1', 'hlor cist', 'sr-Latn')) === ['p2']);
check('order of words does not matter: "cist hlor"', $ids($s->search('o1', 'cist hlor', 'sr-Latn')) === ['p2']);
check('đ typed as dj: "dju" finds Đubrivo', $ids($s->search('o1', 'dju', 'sr-Latn')) === ['p4']);
check('alias match: "ves pra" finds p1', in_array('p1', $ids($s->search('o1', 'ves pra', 'sr-Latn')), true));
check('alias hit ranks below a name word-prefix hit: "ves" gives p6 then p1', $ids($s->search('o1', 'ves', 'sr-Latn')) === ['p6', 'p1']);
check('no match gives empty list', $s->search('o1', 'zzz', 'sr-Latn') === []);
check('"%" is literal, not a wildcard', $s->search('o1', '%%', 'sr-Latn') === []);

$ne = $s->search('o1', 'एरि', 'ne');
check('Devanagari prefix finds the product', $ids($ne) === ['p1']);
check('Nepali viewer gets the translated name, Serbian kept as source', $ne[0]['name'] === 'एरियल पाउडर' && $ne[0]['source'] === 'Ariel prašak' && $ne[0]['translated'] === true);
$srv = $s->search('o1', 'एरि', 'sr-Latn');
check('Serbian viewer finds it by the Nepali name but sees the Serbian name', $ids($srv) === ['p1'] && $srv[0]['name'] === 'Ariel prašak' && $srv[0]['translated'] === false);
$en = $s->search('o1', 'ariel', 'en');
check('viewer without own translation falls back to the Serbian name', $en[0]['name'] === 'Ariel prašak');
check('has_image reflects image_path', $s->search('o1', 'ariel p', 'sr-Latn')[0]['has_image'] === true && $s->search('o1', 'hlor', 'sr-Latn')[0]['has_image'] === false);
check('limit is respected', count($s->search('o1', 'ar', 'sr-Latn', 1)) === 1);
check('category restriction (R-05 hook): only c2', $ids($s->search('o1', 'ar', 'sr-Latn', 8, ['c2'])) === ['p7']);
check('empty category list shows nothing', $s->search('o1', 'ar', 'sr-Latn', 8, []) === []);
check('search is read-only: product row unchanged', (string)$pdo->query("SELECT name FROM products WHERE id='p1'")->fetchColumn() === 'Ariel prašak');

// Thumbnails
$tmp = sys_get_temp_dir() . '/orba_thumbs_' . bin2hex(random_bytes(4));
mkdir($tmp . '/product-images', 0777, true);
$im = imagecreatetruecolor(400, 200); imagefill($im, 0, 0, imagecolorallocate($im, 200, 30, 30)); imagepng($im, $tmp . '/product-images/p1.png');
$th = new ProductThumbs($pdo, $tmp);
$f = $th->resolve('o1', 'p1');
check('thumbnail is produced as JPEG', $f !== null && $f['mime'] === 'image/jpeg' && is_file($f['path']));
[$w, $h] = getimagesize($f['path']);
check('thumbnail is at most 96 px and keeps proportions', $w === 96 && $h === 48);
check('thumbnail is cached on second call', $th->resolve('o1', 'p1')['path'] === $f['path']);
check('other organisation gets nothing', $th->resolve('o2', 'p1') === null);
check('product without image gets nothing', $th->resolve('o1', 'p2') === null);
check('missing file gets nothing', $th->resolve('o1', 'p4') === null);
$pdo->exec("UPDATE products SET image_path='../../etc/passwd' WHERE id='p2'");
check('path traversal is neutralised (basename)', $th->resolve('o1', 'p2') === null);
array_map('unlink', glob($tmp . '/cache/product-thumbs/*') ?: []); @rmdir($tmp . '/cache/product-thumbs'); @rmdir($tmp . '/cache'); @unlink($tmp . '/product-images/p1.png'); @rmdir($tmp . '/product-images'); @rmdir($tmp);

echo $fail === 0 ? "ALL OK\n" : "$fail FAILED\n";
exit($fail === 0 ? 0 : 1);
