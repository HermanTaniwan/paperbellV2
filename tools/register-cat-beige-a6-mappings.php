<?php
declare(strict_types=1);

// Preview by default. Only registers mappings; never submits print jobs.
if (PHP_SAPI !== 'cli') { http_response_code(403); exit("CLI only\n"); }
$root = dirname(__DIR__);
foreach (['Database','OAuthVault','MarketplaceOAuthService','ShopeeStockService','ShopeeSkuIdentity','HostPathResolver','PrintService'] as $class) require_once $root.'/src/'.$class.'.php';
$config = require $root.'/config.php';
$db = Database::mysql($config['mysql']);
$catalog = (new ShopeeStockService($db, new MarketplaceOAuthService($db, new OAuthVault($config['oauth']['key_file']), $config['oauth'])))->imageCatalog(29128119463);
if (($catalog['item']['item_sku'] ?? '') !== 'PCAT') throw new RuntimeException('Cat product identity changed.');
$models = [];
foreach ($catalog['models']['model'] ?? [] as $model) {
    if (!str_ends_with($model['model_sku'], 'A6')) continue;
    if (isset($models[$model['model_sku']])) throw new RuntimeException('Duplicate A6 model SKU.');
    $models[$model['model_sku']] = $model;
}
// Both PDFs inspected visually: yearly 1, monthly 2-4, weekly 5-7,
// daily 8-10, blank 11-15, line 16-20, dots 21-25, grid 26-30.
$pages = ['BUN'=>[1,30], 'YEA'=>[1,1], 'MON'=>[2,2], 'WEE'=>[5,5], 'DAY'=>[8,8], 'BLA'=>[11,11], 'LIN'=>[16,16], 'DOT'=>[21,21], 'GRI'=>[26,26]];
if (count($models) !== count($pages)) throw new RuntimeException('Expected nine Cat A6 models.');
$designs = ['CAT'=>['Cat',30]];
// Beige has no Shopee A6 models yet. Its pack quantity must be explicit.
foreach ($argv as $arg) if (preg_match('/^--beige-copies=(20|30)$/D', $arg, $match)) $designs['BEI'] = ['Beige',(int)$match[1]];
$find = $db->prepare('SELECT * FROM data_mappings WHERE sku_id=?');
$aliasFind = $db->prepare('SELECT * FROM mapping_aliases WHERE alias_key=?');
$plan = []; $before = []; $files = [];
foreach ($designs as $code => [$design,$copies]) {
    $path = 'G:/My Drive/Paperbell/Print/Journal/BUNDLING/'.$design.' A6 BUNDLING.pdf';
    if (!is_file($path) || file_get_contents($path, false, null, 0, 5) !== '%PDF-') throw new RuntimeException('PDF unavailable: '.$path);
    $process = proc_open([$config['printing']['python'],$root.'/tools/pdf_info.py',$path],[1=>['pipe','w'],2=>['pipe','w']],$pipes,null,null,['bypass_shell'=>true]);
    if (!is_resource($process)) throw new RuntimeException('Cannot inspect PDF.');
    $info = stream_get_contents($pipes[1]); $error = stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]);
    if (proc_close($process) !== 0 || (json_decode($info,true)['pages'] ?? 0) !== 30) throw new RuntimeException('Expected 30 PDF pages. '.$error);
    $files[] = ['path'=>$path,'sha256'=>hash_file('sha256',$path)];
    foreach ($pages as $type => [$from,$to]) {
        $find->execute(['P'.$code.'XX'.$type.'A5']); $template = $find->fetch();
        if (!$template || $template['paper'] !== 'A5' || $template['duplex'] !== 'N') throw new RuntimeException('Expected simplex A5 template unavailable.');
        $sku = 'P'.$code.'XX'.$type.'A6';
        $name = explode(',', $template['variation_name'])[0].',A6 (6 Lubang)';
        if ($code === 'CAT' && ($models['XX'.$type.'A6']['model_name'] ?? '') !== $name) throw new RuntimeException('Cat A6 name/SKU mismatch.');
        $row = $template; unset($row['id'],$row['imported_at']);
        $row = array_replace($row,['sku_id'=>$sku,'variation_name'=>$name,'paper'=>'PERSONAL','printer'=>PersonalManualPrint::PRINTER,'file_path'=>$path,'page_from'=>$from,'page_to'=>$to,'copies'=>$type === 'BUN' ? 1 : $copies,'search_alias'=>str_replace('A5','A6 Personal 95x171',$template['search_alias'])]);
        $find->execute([$sku]); $existing = $find->fetch();
        if ($existing && ($existing['product_code'] !== $code || !in_array($existing['paper'],['A6','PERSONAL'],true))) throw new RuntimeException('SKU already used elsewhere: '.$sku);
        $keys = [strtolower($sku),strtolower('XX'.$type.'A6P'.$code)];
        if ($code === 'CAT') $keys[] = 'shopee:29128119463:'.$models['XX'.$type.'A6']['model_id'];
        $aliases = [];
        foreach ($keys as $key) {
            $aliasFind->execute([$key]); $alias = $aliasFind->fetch();
            if ($alias && (int)$alias['mapping_id'] !== (int)($existing['id'] ?? 0)) throw new RuntimeException('Alias conflict: '.$key);
            $aliases[] = $alias;
        }
        $before[] = ['sku'=>$sku,'mapping'=>$existing,'aliases'=>$aliases];
        $plan[] = ['row'=>$row,'keys'=>$keys];
    }
}
$apply = in_array('--apply',$argv,true);
echo json_encode(['apply'=>$apply,'mappings'=>array_map(static fn($entry)=>array_intersect_key($entry['row'],array_flip(['sku_id','file_path','page_from','page_to','copies','paper'])), $plan)],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR).PHP_EOL;
if (!$apply) exit;
$dir = $root.'/storage/sku-repairs';
if (!is_dir($dir) && !mkdir($dir,0775,true)) throw new RuntimeException('Cannot create backup directory.');
$backup = $dir.'/cat-beige-a6-before-'.gmdate('Ymd-His').'-'.bin2hex(random_bytes(3)).'.json';
if (file_put_contents($backup,json_encode(['mappings'=>$before,'files'=>$files],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR),LOCK_EX) === false) throw new RuntimeException('Backup failed.');
$db->beginTransaction();
try {
    $bind = $db->prepare('INSERT IGNORE INTO mapping_aliases(alias_key,mapping_id) VALUES(?,?)');
    foreach ($plan as $entry) {
        $row = $entry['row'];
        $find->execute([$row['sku_id']]); $existing = $find->fetch();
        if ($existing) {
            $sets = implode(',',array_map(static fn($field)=>$field.'=?',array_keys($row)));
            $db->prepare('UPDATE data_mappings SET '.$sets.' WHERE id=?')->execute([...array_values($row),$existing['id']]); $id=(int)$existing['id'];
        } else {
            $row['imported_at']=time();
            $db->prepare('INSERT INTO data_mappings('.implode(',',array_keys($row)).') VALUES('.implode(',',array_fill(0,count($row),'?')).')')->execute(array_values($row)); $id=(int)$db->lastInsertId();
        }
        foreach ($entry['keys'] as $key) {
            $bind->execute([$key,$id]); $aliasFind->execute([$key]);
            if ((int)$aliasFind->fetch()['mapping_id'] !== $id) throw new RuntimeException('Alias verification failed.');
        }
        $find->execute([$row['sku_id']]); $saved=$find->fetch();
        foreach ($row as $field=>$value) if ((string)$saved[$field] !== (string)$value) throw new RuntimeException('Mapping verification failed: '.$field);
    }
    foreach ($models as $model) if (ShopeeSkuIdentity::itemKey($db,'29128119463:'.$model['model_id'],'') !== 'PCAT'.$model['model_sku']) throw new RuntimeException('Shopee identity verification failed.');
    $db->commit();
} catch (Throwable $error) { if ($db->inTransaction()) $db->rollBack(); throw $error; }
foreach (['order-mapping-cache.json','order-file-availability-cache.json'] as $file) if (is_file($root.'/storage/'.$file)) unlink($root.'/storage/'.$file);
$service = new PrintService($db);
foreach ($plan as $entry) {
    $choices = $service->mappingPdfChoices($entry['row']['sku_id']);
    if (!in_array($entry['row']['sku_id'],array_column($choices,'sku_id'),true)) throw new RuntimeException('App PDF choice missing.');
}
echo json_encode(['ok'=>true,'verified_mappings'=>count($plan),'backup'=>$backup],JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR).PHP_EOL;
