<?php
declare(strict_types=1);
// php tests/ProductAdminTest.php  (needs scratch MariaDB and GD; see MigratorTest for env vars)
foreach (['Infra/Migrator', 'Infra/MailTransport', 'Infra/MailQueue', 'Core/I18n', 'Core/PasswordPolicy', 'Infra/UserAdmin', 'Infra/ProductSearch', 'Infra/ImageEncoder', 'Infra/PriceAge', 'Infra/ProductAdmin'] as $f) { require __DIR__ . "/../src/$f.php"; }

use Orba\Infra\{Migrator, ProductAdmin, ProductSearch, UserInputException};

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

$tmp = sys_get_temp_dir() . '/orba-prod-test-' . getmypid(); @mkdir($tmp, 0777, true);
$pdo->exec("INSERT INTO organizations (id,name,slug,created_at,updated_at) VALUES ('o1','A','a',NOW(),NOW()),('o2','B','b',NOW(),NOW())");
$pdo->exec("INSERT INTO units_of_measure (id,code,name,symbol) VALUES ('u1','kom','Komad','kom'),('u2','kg','Kilogram','kg')");
$pdo->exec("INSERT INTO product_categories (id,organization_id,name,is_active,created_at) VALUES ('c1','o1','Higijena',1,NOW()),('c2','o1','Piće',1,NOW()),('cx','o2','Tuđa',1,NOW())");
$pdo->exec("INSERT INTO suppliers (id,organization_id,name,fulfilment_mode,is_active,created_at,updated_at) VALUES ('s1','o1','Alfa','delivery',1,NOW(),NOW()),('s2','o1','Beta','delivery',1,NOW(),NOW()),('sx','o2','Tuđ','delivery',1,NOW(),NOW())");
$pdo->exec("INSERT INTO users (id,email,password_hash,full_name,language_preference,is_active,must_change_password,created_at,updated_at) VALUES ('u1','a@x.rs','x','Ana','sr-Latn',1,0,NOW(),NOW())");
$pdo->exec("INSERT INTO memberships (id,organization_id,user_id,status,location_access_scope,created_at,updated_at) VALUES ('mA','o1','u1','active','all',NOW(),NOW())");
$a = new ProductAdmin($pdo, "$tmp/storage");
$base = ['name' => 'Hlor tablete', 'category_id' => 'c1', 'base_unit_id' => 'u1', 'sku' => 'H-1', 'barcode' => '', 'description' => '', 'external_url' => '', 'is_active' => 1];

// ---- create / validation
$id = $a->save('o1', null, null, $base, '1.2.3.4', 'UA');
$p = $a->find('o1', $id);
check('created with fields as given', $p['name'] === 'Hlor tablete' && $p['sku'] === 'H-1' && $p['barcode'] === null && (int)$p['is_active'] === 1 && $p['category_id'] === 'c1');
check('audit product.create written', (int)$one("SELECT COUNT(*) FROM audit_logs WHERE action='product.create' AND entity_id=?", [$id]) === 1);
check('empty name refused', err(fn() => $a->save('o1', null, null, array_merge($base, ['name' => '  ']))) === ['products.error_name']);
check('duplicate name refused, case-insensitive', err(fn() => $a->save('o1', null, null, array_merge($base, ['name' => 'HLOR TABLETE']))) === ['products.error_name_taken']);
check('same name in another organisation is fine', is_string((new ProductAdmin($pdo, "$tmp/storage"))->save('o2', null, null, array_merge($base, ['category_id' => 'cx']))));
check('unknown unit refused', err(fn() => $a->save('o1', null, null, array_merge($base, ['name' => 'X', 'base_unit_id' => 'zz']))) === ['products.error_unit']);
check('category of another organisation refused', err(fn() => $a->save('o1', null, null, array_merge($base, ['name' => 'X', 'category_id' => 'cx']))) === ['products.error_category']);
check('bad URL refused', err(fn() => $a->save('o1', null, null, array_merge($base, ['name' => 'X', 'external_url' => 'javascript:alert(1)']))) === ['products.error_url']);
check('over-long field refused', err(fn() => $a->save('o1', null, null, array_merge($base, ['name' => 'X', 'sku' => str_repeat('a', 81)]))) === ['products.error_long']);
check('nothing was created by the failed attempts', (int)$one("SELECT COUNT(*) FROM products WHERE organization_id='o1'") === 1);

// ---- update
$a->save('o1', 'mA', $id, array_merge($base, ['name' => 'Hlor  tablete 1kg', 'category_id' => 'c2', 'is_active' => 1]), '', '');
$p = $a->find('o1', $id);
check('update stores new name (spaces collapsed) and category', $p['name'] === 'Hlor tablete 1kg' && $p['category_id'] === 'c2');
$aud = json_decode((string)$one("SELECT before_data FROM audit_logs WHERE action='product.update' AND entity_id=?", [$id]), true);
check('audit has only the changed fields (before)', $aud === ['category_id' => 'c1', 'name' => 'Hlor tablete']);
$cnt = (int)$one("SELECT COUNT(*) FROM audit_logs WHERE action='product.update'");
$a->save('o1', 'mA', $id, array_merge($base, ['name' => 'Hlor tablete 1kg', 'category_id' => 'c2']));
check('saving with no change writes no audit row', (int)$one("SELECT COUNT(*) FROM audit_logs WHERE action='product.update'") === $cnt);
check('product of another organisation: not found', err(fn() => $a->save('o2', null, $id, array_merge($base, ['name' => 'Zzz', 'category_id' => 'cx']))) === ['products.error_not_found']);
$a->save('o1', null, $id, array_merge($base, ['name' => 'Hlor tablete 1kg', 'category_id' => 'c2', 'is_active' => 0]));
check('deactivate keeps the row (never deleted)', (int)$one('SELECT is_active FROM products WHERE id=?', [$id]) === 0 && (int)$one("SELECT COUNT(*) FROM products WHERE id=?", [$id]) === 1);
$a->save('o1', null, $id, array_merge($base, ['name' => 'Hlor tablete 1kg', 'category_id' => 'c2', 'is_active' => 1]));

// ---- list
$id2 = $a->save('o1', null, null, array_merge($base, ['name' => 'Kafa', 'category_id' => 'c2', 'sku' => '', 'is_active' => 1]));
$id3 = $a->save('o1', null, null, array_merge($base, ['name' => 'Sapun', 'category_id' => null, 'sku' => '', 'is_active' => 0]));
check('list: all 3, active first', ($r = $a->list('o1', '', null, 'all'))['total'] === 3 && $r['rows'][2]['name'] === 'Sapun');
check('list: only active', $a->list('o1', '', null, 'active')['total'] === 2 && $a->list('o1', '', null, 'inactive')['total'] === 1);
check('list: by name, accent-insensitive', array_column($a->list('o1', 'pic', null, 'all')['rows'], 'name') === [] && array_column($a->list('o1', 'kafa', null, 'all')['rows'], 'name') === ['Kafa']);
check('list: by category and "no category"', $a->list('o1', '', 'c2', 'all')['total'] === 2 && array_column($a->list('o1', '', '-', 'all')['rows'], 'name') === ['Sapun']);
check('list: LIKE wildcards are literal', $a->list('o1', '%', null, 'all')['total'] === 0);
check('list: pagination', count($a->list('o1', '', null, 'all', 2, 0)['rows']) === 2 && count($a->list('o1', '', null, 'all', 2, 2)['rows']) === 1);

// ---- aliases
$a->setAliases('o1', 'mA', $id, ['hlor', ' Tablete za bazen ', 'HLOR', '']);
check('aliases stored once each with normalised form', $a->find('o1', $id)['aliases'] === ['hlor', 'Tablete za bazen'] && (string)$one("SELECT normalized_alias FROM product_search_aliases WHERE alias='Tablete za bazen'") === 'tablete za bazen');
$s = new ProductSearch($pdo);
check('quick search finds the product by its alias', in_array($id, array_column($s->search('o1', 'tablete za', 'sr-Latn'), 'id'), true));
check('too many aliases refused', err(fn() => $a->setAliases('o1', null, $id, array_map(fn($i) => "a$i", range(1, 21)))) === ['products.error_aliases'] && count($a->find('o1', $id)['aliases']) === 2);
$a->setAliases('o1', null, $id, []);
check('empty list clears the aliases', $a->find('o1', $id)['aliases'] === []);
check('aliases on a product of another organisation: not found', err(fn() => $a->setAliases('o2', null, $id, ['x'])) === ['products.error_not_found']);

// ---- supplier links
$link = fn(array $o) => array_merge(['id' => '', 'supplier_id' => 's1', 'order_unit_id' => 'u1', 'units_per_order_unit' => '1', 'supplier_sku' => '', 'supplier_product_name' => '', 'is_preferred' => '', 'is_active' => '1'], $o);
$a->saveLinks('o1', 'mA', $id, [$link(['is_preferred' => '1']), $link(['supplier_id' => 's2', 'units_per_order_unit' => '12,5'])]);
$L = array_column($a->find('o1', $id)['links'], null, 'supplier_id');
check('two links created; the first is the primary supplier', count($L) === 2 && (int)$L['s1']['is_preferred'] === 1 && (int)$L['s2']['is_preferred'] === 0 && (float)$L['s2']['units_per_order_unit'] === 12.5);
$a->saveLinks('o1', null, $id, [$link(['id' => $L['s2']['id'], 'is_preferred' => '1'])]);
$L = array_column($a->find('o1', $id)['links'], null, 'supplier_id');
check('choosing another primary supplier clears the old one; unmentioned link kept', (int)$L['s2']['is_preferred'] === 1 && (int)$L['s1']['is_preferred'] === 0 && (int)$L['s1']['is_active'] === 1);
$a->saveLinks('o1', null, $id, [$link(['id' => $L['s2']['id'], 'is_preferred' => '1', 'is_active' => ''])]);
$L = array_column($a->find('o1', $id)['links'], null, 'supplier_id');
check('unticking "active" deactivates the link and drops the primary mark; row stays', (int)$L['s2']['is_active'] === 0 && (int)$L['s2']['is_preferred'] === 0 && count($L) === 2);
check('two primary suppliers in one submit refused', err(fn() => $a->saveLinks('o1', null, $id, [$link(['is_preferred' => '1']), $link(['supplier_id' => 's2', 'is_preferred' => '1'])])) === ['products.error_preferred']);
check('same supplier twice in one submit refused', err(fn() => $a->saveLinks('o1', null, $id, [$link([]), $link([])])) === ['products.error_link_dup']);
check('supplier of another organisation refused', err(fn() => $a->saveLinks('o1', null, $id, [$link(['supplier_id' => 'sx'])])) === ['products.error_supplier']);
check('bad units-per-order refused', err(fn() => $a->saveLinks('o1', null, $id, [$link(['units_per_order_unit' => '0'])])) === ['products.error_units_per']);
check('link id from another product refused', err(fn() => $a->saveLinks('o1', null, $id2, [$link(['id' => $L['s1']['id']])])) === ['products.error_link']);
check('an empty "add" row is ignored', ($a->saveLinks('o1', null, $id, [$link(['supplier_id' => '', 'order_unit_id' => ''])]) ?? true) && count($a->find('o1', $id)['links']) === 2);
check('links audited', (int)$one("SELECT COUNT(*) FROM audit_logs WHERE action='product.links' AND entity_id=?", [$id]) >= 3);

// ---- bulk link ("connect products")
$b1 = $a->save('o1', null, null, array_merge($base, ['name' => 'Bulk1', 'sku' => '', 'category_id' => 'c1']));
$b2 = $a->save('o1', null, null, array_merge($base, ['name' => 'Bulk2', 'sku' => '', 'category_id' => 'c1', 'base_unit_id' => 'u2']));
$b3 = $a->save('o1', null, null, array_merge($base, ['name' => 'Bulk3', 'sku' => '', 'category_id' => 'c1']));
$unl = fn() => array_column($a->list('o1', 'Bulk', null, 'active', 50, 0, 'none')['rows'], 'name');
check('filter "no supplier" lists the unlinked products', $unl() === ['Bulk1', 'Bulk2', 'Bulk3'] && $a->unlinkedCount('o1') >= 3);
$res = $a->bulkLink('o1', 'mA', [$b1, $b2], 's1', false, '1.1.1.1', 'UA');
check('two products linked; each uses its own base unit, 1 per unit, primary by default', $res === ['added' => 2, 'reactivated' => 0, 'unchanged' => 0, 'primary' => 0]
    && $one('SELECT order_unit_id FROM product_suppliers WHERE product_id=? AND supplier_id=?', [$b2, 's1']) === 'u2' && (int)$one('SELECT is_preferred FROM product_suppliers WHERE product_id=? AND supplier_id=?', [$b1, 's1']) === 1);
check('they leave the "no supplier" list; filter by supplier finds them', $unl() === ['Bulk3'] && array_column($a->list('o1', 'Bulk', null, 'active', 50, 0, 's1')['rows'], 'name') === ['Bulk1', 'Bulk2']);
$res = $a->bulkLink('o1', null, [$b1, $b3], 's2', false);
check('a second supplier is added but does not take over the primary mark', $res['added'] === 2 && (int)$one('SELECT is_preferred FROM product_suppliers WHERE product_id=? AND supplier_id=?', [$b1, 's2']) === 0 && (int)$one('SELECT is_preferred FROM product_suppliers WHERE product_id=? AND supplier_id=?', [$b3, 's2']) === 1);
$res = $a->bulkLink('o1', null, [$b1], 's2', true);
check('"make primary" moves the mark and clears the old one', $res['primary'] === 1 && (int)$one('SELECT is_preferred FROM product_suppliers WHERE product_id=? AND supplier_id=?', [$b1, 's1']) === 0 && (int)$one('SELECT COUNT(*) FROM product_suppliers WHERE product_id=? AND is_preferred=1', [$b1]) === 1);
$res = $a->bulkLink('o1', null, [$b1], 's2', true);
check('repeating is harmless (unchanged)', $res === ['added' => 0, 'reactivated' => 0, 'unchanged' => 1, 'primary' => 0]);
$pdo->exec("UPDATE product_suppliers SET is_active = 0, is_preferred = 0 WHERE product_id = '$b3' AND supplier_id = 's2'");
$res = $a->bulkLink('o1', null, [$b3], 's2', false);
check('an inactive link is switched back on (and becomes primary when there is none)', $res['reactivated'] === 1 && (int)$one('SELECT is_active FROM product_suppliers WHERE product_id=? AND supplier_id=?', [$b3, 's2']) === 1 && (int)$one('SELECT is_preferred FROM product_suppliers WHERE product_id=? AND supplier_id=?', [$b3, 's2']) === 1);
check('nothing chosen refused', err(fn() => $a->bulkLink('o1', null, [], 's1', false)) === ['products.error_bulk_none']);
check('supplier of another organisation refused', err(fn() => $a->bulkLink('o1', null, [$b1], 'sx', false)) === ['products.error_supplier']);
$before = (int)$one('SELECT COUNT(*) FROM product_suppliers');
check('unknown product refused and nothing changed', err(fn() => $a->bulkLink('o1', null, [$b1, 'nope'], 's1', false)) === ['products.error_not_found'] && (int)$one('SELECT COUNT(*) FROM product_suppliers') === $before);
$pdo->exec("UPDATE suppliers SET is_active = 0 WHERE id = 's2'");
check('inactive supplier refused', err(fn() => $a->bulkLink('o1', null, [$b1], 's2', false)) === ['products.error_supplier']);
check('bulk link audited', (int)$one("SELECT COUNT(*) FROM audit_logs WHERE action='product.links' AND after_data LIKE '%bulk_supplier_id%'") >= 4);

// ---- picture
$im = imagecreatetruecolor(2000, 1000); imagejpeg($im, "$tmp/big.jpg", 90);
$a->setImage('o1', 'mA', $id, ['error' => UPLOAD_ERR_OK, 'tmp_name' => "$tmp/big.jpg"], false);
$img = (string)$one('SELECT image_path FROM products WHERE id=?', [$id]);
check('picture stored as JPEG, long side 800', is_file("$tmp/storage/product-images/$img") && getimagesize("$tmp/storage/product-images/$img")[0] === 800);
file_put_contents("$tmp/x.jpg", 'not an image');
check('non-image refused, picture unchanged', err(fn() => $a->setImage('o1', null, $id, ['error' => UPLOAD_ERR_OK, 'tmp_name' => "$tmp/x.jpg"], false)) === ['products.error_image_type'] && (string)$one('SELECT image_path FROM products WHERE id=?', [$id]) === $img);
check('no file chosen refused', err(fn() => $a->setImage('o1', null, $id, ['error' => UPLOAD_ERR_NO_FILE, 'tmp_name' => ''], false)) === ['products.error_image_none']);
check('oversize (ini) refused', err(fn() => $a->setImage('o1', null, $id, ['error' => UPLOAD_ERR_INI_SIZE, 'tmp_name' => ''], false)) === ['products.error_image_size']);
check('picture is audited', (int)$one("SELECT COUNT(*) FROM audit_logs WHERE action='product.image'") === 1);

// ---- categories
$cid = $a->saveCategory('o1', 'mA', null, ' Čišćenje ', null, true);
check('category created', count($a->categories('o1')) === 3 && in_array('Čišćenje', array_column($a->categories('o1'), 'name'), true));
check('duplicate category name refused', err(fn() => $a->saveCategory('o1', null, null, 'čišćenje', null, true)) === ['products.error_cat_taken']);
check('empty category name refused', err(fn() => $a->saveCategory('o1', null, null, '', null, true)) === ['products.error_cat_name']);
$sub = $a->saveCategory('o1', null, null, 'Deterdženti', $cid, true);
check('parent is stored', array_column($a->categories('o1'), 'parent_id', 'id')[$sub] === $cid);
check('cycle refused', err(fn() => $a->saveCategory('o1', null, $cid, 'Čišćenje', $sub, true)) === ['products.error_cat_cycle'] && err(fn() => $a->saveCategory('o1', null, $cid, 'Čišćenje', $cid, true)) === ['products.error_cat_cycle']);
check('parent of another organisation refused', err(fn() => $a->saveCategory('o1', null, null, 'Nova', 'cx', true)) === ['products.error_category']);
$a->saveCategory('o1', null, $cid, 'Čišćenje i higijena', null, false);
$row = array_column($a->categories('o1'), null, 'id')[$cid];
check('rename and deactivate; the group stays with its product count', $row['name'] === 'Čišćenje i higijena' && $row['is_active'] === 0 && $row['products'] === 0);
check('categories audited', (int)$one("SELECT COUNT(*) FROM audit_logs WHERE action IN ('category.create','category.update')") === 3);

// ---- group names: only ACTIVE groups must be unique; an untouched old duplicate never blocks the form (update 28)
$pdo->exec("INSERT INTO product_categories (id,organization_id,name,is_active,created_at) VALUES ('nA','o1','NUTRINO',1,NOW()),('nB','o1','NUTRINO',0,NOW()),('nC','o1','DUPL',1,NOW()),('nD','o1','dupl',1,NOW())");
$auditBefore = (int)$one("SELECT COUNT(*) FROM audit_logs WHERE action IN ('category.create','category.update')");
$allOk = true;
foreach ($a->categories('o1') as $g) { try { $a->saveCategory('o1', 'mA', $g['id'], $g['name'], $g['parent_id'], (bool)$g['is_active']); } catch (UserInputException $e) { $allOk = false; echo "  blocked: {$g['name']}\n"; } }
check('saving the whole list unchanged passes even with old duplicates', $allOk);
check('...and writes nothing', (int)$one("SELECT COUNT(*) FROM audit_logs WHERE action IN ('category.create','category.update')") === $auditBefore);
check('new active group with the name of an active one is refused', err(fn() => $a->saveCategory('o1', null, null, 'nutrino', null, true)) === ['products.error_cat_taken']);
check('inactive group can be renamed although a same-named active one exists', err(fn() => $a->saveCategory('o1', null, 'nB', 'NUTRINO stara', null, false)) === null);
check('active group can take the name of an inactive one', err(fn() => $a->saveCategory('o1', null, 'nC', 'NUTRINO stara', null, true)) === null);
check('renaming an active group to another active name is refused', err(fn() => $a->saveCategory('o1', null, 'nC', 'Nutrino', null, true)) === ['products.error_cat_taken']);
$a->saveCategory('o1', null, 'nB', 'NUTRINO', null, false);
check('switching an inactive group on is refused while an active one has the name', err(fn() => $a->saveCategory('o1', null, 'nB', 'NUTRINO', null, true)) === ['products.error_cat_taken']);
check('changing only the parent of a legacy duplicate is allowed', err(fn() => $a->saveCategory('o1', null, 'nD', 'dupl', 'c1', true)) === null);

// bulk group
$g1 = $a->saveCategory('o1', null, null, 'Bulk grupa', null, true);
$pids = $pdo->query("SELECT id FROM products WHERE organization_id='o1' ORDER BY name LIMIT 2")->fetchAll(PDO::FETCH_COLUMN);
$r1 = $a->bulkCategory('o1', 'mA', $pids, $g1, '1.1.1.1', 'UA');
check('bulk group: all moved', $r1 === ['changed' => count($pids), 'unchanged' => 0] && (int)$one("SELECT COUNT(*) FROM products WHERE category_id=?", [$g1]) === count($pids));
check('bulk group: second run changes nothing', $a->bulkCategory('o1', 'mA', $pids, $g1) === ['changed' => 0, 'unchanged' => count($pids)]);
check('bulk group: old group audited', (int)$one("SELECT COUNT(*) FROM audit_logs WHERE action='product.update' AND after_data LIKE '%\"bulk\":true%'") === count($pids));
check('bulk group: none ticked / foreign or unknown group / foreign product refused',
    err(fn() => $a->bulkCategory('o1', null, [], $g1)) === ['products.error_bulk_none']
    && err(fn() => $a->bulkCategory('o1', null, $pids, 'nope')) === ['products.error_category']
    && err(fn() => $a->bulkCategory('o2', null, $pids, '')) === ['products.error_not_found']);
check('bulk group: inactive group refused', err(fn() => $a->bulkCategory('o1', null, $pids, $cid)) === ['products.error_category']);
$a->bulkCategory('o1', null, [$pids[0]], '');
check('bulk group: empty group removes it; ungrouped count follows', $one("SELECT category_id FROM products WHERE id=?", [$pids[0]]) === null && $a->ungroupedCount('o1') >= 1);

array_map('unlink', glob("$tmp/storage/product-images/*") ?: []);
echo $fail === 0 ? "\nALL OK\n" : "\n$fail FAILED\n";
exit($fail === 0 ? 0 : 1);
