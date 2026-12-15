<?php
declare(strict_types=1);

/** Mix reuses the existing front/back pair of each note type, five sheets each. */
final class LooseleafMixService
{
    private const TYPES = ['DOT','GRI','LIN','BLA'];

    public function __construct(private PDO $db, private string $root, private string $python, private HostPathResolver $resolver) {}

    public static function plan(array $rows): array
    {
        $groups=[];$skipped=[];
        foreach($rows as $row){
            $identitySku=$row['sku_id'];
            // Flower Part 2 legacy rows omit both group L and its SKU prefix.
            // Normalize only for grouping; preserve the original source mappings.
            if($row['group_name']===''&&$row['product_code']==='FL2'&&str_starts_with($identitySku,'FL2')&&preg_match('/FLOWER\s+Part\s+2/i',$row['product_name'])){
                $row['group_name']='L';$identitySku='L'.$identitySku;
            }
            if($row['group_name']!=='L'||!in_array(strtoupper($row['variant_2']),self::TYPES,true))continue;
            $type=strtoupper($row['variant_2']);
            // Derive the hole suffix from the full SKU, never from a shared parent SKU.
            $prefix='L'.$row['product_code'].$row['variant_1'];
            $expected=$prefix.$type.$row['paper'];
            $suffix=substr($identitySku,strlen($expected));
            if(!str_starts_with($identitySku,$expected)||!in_array($suffix,['','H6','H20'],true)){
                $skipped[]=['sku'=>$row['sku_id'],'reason'=>'Pola SKU tidak dikenali'];continue;
            }
            $sku=$prefix.'MIX'.$row['paper'].$suffix;
            if(!preg_match('/^[A-Za-z0-9_-]+$/D',$sku)||!in_array($row['paper'],['A5','B5'],true)){
                $skipped[]=['sku'=>$row['sku_id'],'reason'=>'SKU atau ukuran kertas tidak valid'];continue;
            }
            $groups[$sku][]=$row;
        }
        $items=[];
        foreach($groups as $sku=>$components){
            try{
                $types=array_column($components,'variant_2');
                if(count($components)<2)throw new RuntimeException('Hanya satu jenis isi tersedia');
                if(count(array_unique($types))!==count($types))throw new RuntimeException('Jenis isi duplikat');
                $first=$components[0];
                foreach($components as $component){
                    if(strtoupper($component['duplex'])!=='L'||(int)$component['page_to']-(int)$component['page_from']!==1||(int)$component['page_from']<1)
                        throw new RuntimeException('Sumber harus satu pasangan halaman duplex long-edge');
                    foreach(['product_name','product_code','variant_1','paper','printer'] as $field)
                        if($component[$field]!==$first[$field])throw new RuntimeException('Pengaturan komponen berbeda: '.$field);
                }
                usort($components,static fn($a,$b)=>array_search($a['variant_2'],self::TYPES,true)<=>array_search($b['variant_2'],self::TYPES,true));
                $mapping=$first;unset($mapping['id']);
                $label=preg_replace('/\b(polos|blank|garis|line|dots?|grid|kotak|titik)\b/iu','Mix',$first['variation_name'],-1,$replacements);
                if(!$replacements)throw new RuntimeException('Nama jenis isi tidak dikenali');
                $mapping=array_replace($mapping,['sku_id'=>$sku,'variant_2'=>'MIX','variation_name'=>$label,'variation'=>$label,
                    'parent_sku'=>'','copies'=>1,'page_from'=>1,'page_to'=>count($components)*10,
                    'search_variant'=>'Mix','search_alias'=>$first['product_name'].' '.$label]);
                // DataMappingService limits search_alias to 255 characters.
                $mapping['search_alias']=mb_substr($mapping['search_alias'],0,255);
                $items[$sku]=['mapping'=>$mapping,'components'=>$components];
            }catch(RuntimeException $error){$skipped[]=['sku'=>$sku,'reason'=>$error->getMessage()];}
        }
        ksort($items);
        return ['items'=>$items,'skipped'=>$skipped];
    }

    public function catalog(): array
    {
        return self::plan($this->db->query("SELECT * FROM data_mappings WHERE (group_name='L' OR (group_name='' AND product_code='FL2')) AND variant_2<>'MIX' ORDER BY sku_id")->fetchAll());
    }

    public static function isMix(array $mapping): bool
    {
        return ($mapping['group_name']??'')==='L'&&($mapping['variant_2']??'')==='MIX';
    }

    /** Called only on explicit PDF/print actions; ordinary order listing stays fast. */
    public function prepare(array $mapping): array
    {
        if(!self::isMix($mapping))return $mapping;
        $catalog=$this->catalog();$entry=$catalog['items'][$mapping['sku_id']]??null;
        if(!$entry)throw new RuntimeException('Komponen Mix tidak lengkap atau pengaturannya berbeda: '.$mapping['sku_id']);
        $built=$this->build($entry);
        return array_replace($mapping,array_intersect_key($built,array_flip(['file_path','page_from','page_to','copies','duplex','paper'])));
    }

    public function build(array $entry): array
    {
        $components=[];$fingerprints=[];$sourceHashes=[];
        foreach($entry['components'] as $component){
            $component['file_path']=$this->sourcePath($component['file_path']);
            if(!is_file($component['file_path']))throw new RuntimeException('PDF sumber tidak ditemukan: '.$component['sku_id']);
            $sourceKey=str_replace('\\','/',$component['file_path']);
            $hash=$sourceHashes[$sourceKey]??hash_file('sha256',$component['file_path']);
            if($hash===false)throw new RuntimeException('PDF sumber tidak dapat dibaca: '.$component['sku_id']);
            $sourceHashes[$sourceKey]=$hash;
            $component['copies']=5;
            $components[]=array_intersect_key($component,array_flip(['sku_id','file_path','page_from','page_to','copies']));
            $fingerprints[]=[$hash,$component['page_from'],$component['page_to'],5];
        }
        $mapping=$entry['mapping'];
        $directory=$this->root.'/storage/bundles/looseleaf-mix';
        if(!is_dir($directory)&&!mkdir($directory,0775,true)&&!is_dir($directory))throw new RuntimeException('Folder Mix tidak dapat dibuat');
        $fingerprint=hash('sha256',json_encode(['version'=>1,'components'=>$fingerprints],JSON_THROW_ON_ERROR));
        // Immutable names keep already queued jobs attached to their original PDF.
        $output=$directory.'/'.$mapping['sku_id'].'-'.substr($fingerprint,0,20).'.pdf';
        $mapping['file_path']=$output;
        $lock=fopen($directory.'/'.$mapping['sku_id'].'.lock','c');
        if(!$lock)throw new RuntimeException('Kunci PDF Mix tidak dapat dibuka');
        $request=null;$temporary=null;
        try{
            if(!flock($lock,LOCK_EX))throw new RuntimeException('PDF Mix sedang diproses');
            clearstatcache(true,$output);
            if(is_file($output)&&filesize($output)>0)return $mapping;
            $temporary=$output.'.'.bin2hex(random_bytes(6)).'.tmp';
            $request=$temporary.'.json';
            if(file_put_contents($request,json_encode($components,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES),LOCK_EX)===false)throw new RuntimeException('Resep Mix tidak dapat disimpan');
            $pipes=[];
            $process=proc_open([$this->python,$this->root.'/tools/build_bundle_pdf.py',$request,$temporary],[1=>['pipe','w'],2=>['pipe','w']],$pipes,null,null,['bypass_shell'=>true]);
            if(!is_resource($process))throw new RuntimeException('Pembuat PDF Mix tidak dapat dijalankan');
            $stdout=stream_get_contents($pipes[1]);$stderr=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);
            $code=proc_close($process);
            $result=json_decode($stdout,true);
            if($code!==0||($result['pages']??0)!==$mapping['page_to'])throw new RuntimeException('Pembuatan PDF Mix gagal: '.trim($stderr));
            if(!rename($temporary,$output))throw new RuntimeException('PDF Mix tidak dapat disimpan');
            return $mapping;
        }finally{
            if($request!==null&&is_file($request))unlink($request);
            if($temporary!==null&&is_file($temporary))unlink($temporary);
            flock($lock,LOCK_UN);fclose($lock);
        }
    }

    private function sourcePath(string $path): string
    {
        $path=$this->resolver->resolve($path);
        if(is_file($path))return $path;
        // Legacy Drive filenames sometimes have a space immediately before .pdf.
        // Accept only one exact match after removing that whitespace.
        $normalized=str_replace('\\','/',$path);$directory=dirname($normalized);
        $names=@scandir($directory);
        if(!is_array($names))return $path;
        $clean=static fn(string $name):string=>preg_replace('/\s+(?=\.pdf$)/i','',$name)??$name;
        $expected=$clean(basename($normalized));$matches=[];
        foreach($names as $name)if(strcasecmp($clean($name),$expected)===0&&is_file($directory.'/'.$name))$matches[]=$directory.'/'.$name;
        return count($matches)===1?$matches[0]:$path;
    }
}
