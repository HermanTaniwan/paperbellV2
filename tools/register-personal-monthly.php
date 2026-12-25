<?php
declare(strict_types=1);

// CLI only. Register verified runtime PDFs; never submit a print job.
if (PHP_SAPI !== 'cli') exit(1);
$root=dirname(__DIR__);
foreach (['Database','HostPathResolver','DataMappingService','PersonalManualPrint'] as $class) require_once $root.'/src/'.$class.'.php';
$config=require $root.'/config.php';$db=Database::mysql($config['mysql']);
$options=getopt('', ['ready:','master:','sku:','apply']);
$sku=strtoupper(trim((string)($options['sku']??'LCALPSH6')));
$profiles=[
    'LCALPSH6'=>['ready'=>'14d148f9c08c226fd990aeea0a8d054a','master'=>'37cda96aff3a1db383edc68aa57f8bea','name'=>'Undated Monthly Planner'],
    'LWEKA6PSH6'=>['ready'=>'e2fe60da6a5236dfb04725145f51761f','master'=>'935179c0c9aa766f4c0918aafe9c5595','name'=>'Undated Weekly Planner'],
];
if(!isset($profiles[$sku]))throw new InvalidArgumentException('SKU Personal tidak didukung.');
$profile=$profiles[$sku];
foreach (['ready'=>$profile['ready'],'master'=>$profile['master']] as $key=>$hash) {
    $path=(string)($options[$key]??'');
    if (!is_file($path) || md5_file($path)!==$hash) throw new RuntimeException('PDF '.$key.' tidak sama dengan file yang sudah diperiksa.');
}
$find=$db->prepare('SELECT * FROM data_mappings WHERE sku_id=?');$find->execute([$sku]);$before=$find->fetch();
$row=array_replace($before?:[], ['sku_id'=>$sku,'product_name'=>$profile['name'],
    'variation_name'=>'Personal Size A6 95 x 171 mm - 30 lembar','group_name'=>'L','paper'=>'PERSONAL',
    'duplex'=>'manual','page_from'=>1,'page_to'=>60,'copies'=>1,
    'file_path'=>$root.'/storage/product-pdfs/'.$sku.'-ready.pdf','printer'=>PersonalManualPrint::PRINTER,
    'search_alias'=>$sku.' '.$profile['name'].' Personal A6 95x171 30 lembar manual']);
echo json_encode(['apply'=>isset($options['apply']),'mapping'=>$row],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES),PHP_EOL;
if (!isset($options['apply'])) exit;
$dir=$root.'/storage/product-pdfs';if(!is_dir($dir)&&!mkdir($dir,0775,true))throw new RuntimeException('Folder PDF tidak tersedia.');
$backupDir=$root.'/storage/sku-repairs';if(!is_dir($backupDir)&&!mkdir($backupDir,0775,true))throw new RuntimeException('Folder backup tidak tersedia.');
file_put_contents($backupDir.'/personal-'.$sku.'-before-'.gmdate('Ymd-His').'.json',json_encode($before,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR),LOCK_EX);
foreach (['ready','master'] as $key) {
    $target=$dir.'/'.$sku.'-'.$key.'.pdf';
    if(is_file($target)&&md5_file($target)!==md5_file($options[$key]))throw new RuntimeException('PDF runtime berbeda; simpan versi tersebut sebelum mengganti.');
    if(!is_file($target)&&!copy($options[$key],$target))throw new RuntimeException('Gagal menyimpan PDF '.$key.'.');
}
(new PersonalManualPrint($db));
$result=(new DataMappingService($db,$root))->save($row);
echo 'Registered '.$sku.' mapping #'.$result['id'].'; no print jobs submitted.',PHP_EOL;
