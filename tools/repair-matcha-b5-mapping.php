<?php
declare(strict_types=1);

// Preview by default. Fixes one Shopee variant identity and the reported order;
// preserves the original marketplace SKU, print history, and shared A5 mapping.
if (PHP_SAPI !== 'cli') { http_response_code(403); exit("CLI only\n"); }
$root = dirname(__DIR__);
foreach (['Database','ShopeeSkuIdentity','HostPathResolver','PrintService'] as $class) require_once $root.'/src/'.$class.'.php';
$config = require $root.'/config.php';
$db = Database::mysql($config['mysql']);
$identity = '52754028188:365382710247';
$sku = 'LMATBLINB5';
$order = '261202T29B25W9';
$find = $db->prepare('SELECT * FROM data_mappings WHERE sku_id=?');
$find->execute([$sku]); $mapping = $find->fetch();
if (!$mapping || $mapping['paper'] !== 'B5' || $mapping['variant_1'] !== 'B' || $mapping['variant_2'] !== 'LIN'
    || (int)$mapping['page_from'] !== 3 || (int)$mapping['page_to'] !== 4
    || basename($mapping['file_path']) !== 'MATCHA B5 B.pdf' || !is_file($mapping['file_path'])) {
    throw new RuntimeException('Expected Matcha B B5 line PDF/settings unavailable.');
}
$aliasKey = 'shopee:'.$identity;
$aliasQuery = $db->prepare('SELECT * FROM mapping_aliases WHERE alias_key=?');
$aliasQuery->execute([$aliasKey]); $alias = $aliasQuery->fetch();
if ($alias && (int)$alias['mapping_id'] !== (int)$mapping['id']) throw new RuntimeException('Identity already mapped elsewhere.');
$lineQuery = $db->prepare('SELECT * FROM order_process WHERE order_sn=? AND order_item_id=?');
$lineQuery->execute([$order,$identity]); $line = $lineQuery->fetch();
if (!$line || $line['model_name'] !== 'Matcha B-Croissant,B5 Garis (26 Lubang)'
    || $line['model_sku'] !== 'BLINA5' || !in_array($line['item_key'], ['LMATBLINA5',$sku], true)) {
    throw new RuntimeException('Reported order identity changed.');
}
$apply = in_array('--apply', $argv, true);
echo json_encode(['apply'=>$apply,'order'=>$order,'old_key'=>$line['item_key'],'new_key'=>$sku,'paper'=>$mapping['paper'],'pdf'=>basename($mapping['file_path']),'already_marked_printed'=>(bool)$line['printed']], JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR).PHP_EOL;
if (!$apply) exit;
$dir = $root.'/storage/sku-repairs';
if (!is_dir($dir) && !mkdir($dir,0775,true)) throw new RuntimeException('Cannot create backup directory.');
$backup = $dir.'/matcha-b5-before-'.gmdate('Ymd-His').'-'.bin2hex(random_bytes(3)).'.json';
if (file_put_contents($backup,json_encode(['alias'=>$alias,'line'=>$line,'mapping'=>$mapping],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR),LOCK_EX) === false) throw new RuntimeException('Backup failed.');
$db->beginTransaction();
try {
    $db->prepare('INSERT IGNORE INTO mapping_aliases(alias_key,mapping_id) VALUES(?,?)')->execute([$aliasKey,$mapping['id']]);
    if (ShopeeSkuIdentity::itemKey($db,$identity,'LMATBLINA5') !== $sku) throw new RuntimeException('Future sync identity check failed.');
    $update = $db->prepare('UPDATE order_process SET item_key=? WHERE id=? AND item_key=?');
    $update->execute([$sku,$line['id'],$line['item_key']]);
    $lineQuery->execute([$order,$identity]); $after = $lineQuery->fetch();
    $expected = array_replace($line,['item_key'=>$sku]);
    if ($after !== $expected) throw new RuntimeException('Order verification failed.');
    // Verify the same resolver used when opening/printing an order item.
    $service = new PrintService($db);
    $resolve = new ReflectionMethod(PrintService::class,'resolveMapping');
    $resolved = $resolve->invoke($service,$after);
    if (($resolved['sku_id'] ?? '') !== $sku || ($resolved['paper'] ?? '') !== 'B5') throw new RuntimeException('Print mapping verification failed.');
    $db->commit();
} catch (Throwable $error) { if ($db->inTransaction()) $db->rollBack(); throw $error; }
foreach (['order-mapping-cache.json','order-file-availability-cache.json'] as $file) if (is_file($root.'/storage/'.$file)) unlink($root.'/storage/'.$file);
echo json_encode(['ok'=>true,'backup'=>$backup,'verified_pdf'=>$resolved['file_path']],JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR).PHP_EOL;
