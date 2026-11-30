<?php
declare(strict_types=1);
require __DIR__.'/../src/ProfitLossService.php';

function profitExpectSame(mixed $expected,mixed $actual,string $message): void { if($expected!==$actual) throw new RuntimeException($message.' Expected '.var_export($expected,true).', got '.var_export($actual,true)); }

$result=ProfitLossService::calculate(['shopee'=>200000.0,'tiktok'=>100000.0],120000.0,18000.0,['tiktok_fee'=>5000.0,'external_ads'=>10000.0,'shipping_packing'=>7000.0,'payroll'=>20000.0,'operations'=>5000.0,'other'=>0.0]);
profitExpectSame(115000.0,$result['netProfit'],'P&L must subtract HPP, marketplace fees, and every manual expense exactly once.');
profitExpectSame(38.33,$result['margin'],'Margin must use total cross-marketplace revenue as the denominator.');
profitExpectSame(185000.0,$result['totalCost'],'Total cost must include HPP, marketplace fees, and every manual expense exactly once.');
$zero=ProfitLossService::calculate(['shopee'=>0.0,'tiktok'=>0.0],0.0,0.0,[]);
profitExpectSame(0.0,$zero['netProfit'],'Empty month should have zero profit.');
profitExpectSame(0.0,$zero['margin'],'Empty month must not divide by zero.');
profitExpectSame('category:journal_a5',ProfitLossService::categoryFor(['sku_id'=>'J-A5','group_name'=>'Jurnal Jurnalan','paper'=>'A5'])['key'],'Single-sided journal A5 must use its category HPP.');
profitExpectSame('category:loose_leaf_b5',ProfitLossService::categoryFor(['sku_id'=>'L-B5','product_name'=>'Loose Leaf Polos','paper'=>'B5'])['key'],'Loose leaf B5 must use its category HPP.');
profitExpectSame('category:journal_a5',ProfitLossService::categoryFor(['sku_id'=>'P-A5','group_name'=>'P','paper'=>'A5'])['key'],'Planner group must resolve to the journal category.');
profitExpectSame('category:loose_leaf_a5',ProfitLossService::categoryFor(['sku_id'=>'L-A5','group_name'=>'L','paper'=>'A5'])['key'],'Loose group must resolve to the loose leaf category.');
profitExpectSame('category:cover_b5',ProfitLossService::categoryFor(['sku_id'=>'C-B5','product_name'=>'Sampul Binder','paper'=>'B5'])['key'],'Covers must separate A5 and B5 category HPP.');
$strapLine=['item_key'=>'A5-HK-WH','model_sku'=>'A5-HK-WH','item_sku'=>'','item_name'=>'Bookcharm Strap Elastis A5 - Pembatas Buku Charm Kucing','model_name'=>'Honey Kitty White'];
$profitService=(new ReflectionClass(ProfitLossService::class))->newInstanceWithoutConstructor();
$resolveCost=new ReflectionMethod(ProfitLossService::class,'resolveCostFromLookup');
profitExpectSame(['sku'=>'category:strap','cost'=>8000.0],$resolveCost->invoke($profitService,$strapLine,['mapped'=>[],'costs'=>['category:strap'=>8000.0,'category:cover_a5'=>6400.0]]),'Strap orders without print mappings must resolve their own per-qty HPP.');
profitExpectSame(null,$resolveCost->invoke($profitService,$strapLine,['mapped'=>[],'costs'=>[]]),'Unconfigured strap costs must remain missing rather than silently becoming zero.');
foreach(['A5 (Universal)'=>['category:ziplock_a5',2250.0],'B5 (Universal)'=>['category:ziplock_b5',3610.0]] as $variation=>[$key,$cost]){
    $line=['item_key'=>'ZIP-TEST','model_sku'=>'','item_sku'=>'','item_name'=>'ZIPLOCK BINDER - Kantong Transparan B5 A5','model_name'=>$variation];
    profitExpectSame(['sku'=>$key,'cost'=>$cost],$resolveCost->invoke($profitService,$line,['mapped'=>[],'costs'=>['category:ziplock_a5'=>2250.0,'category:ziplock_b5'=>3610.0,'category:ring_binder'=>3000.0]]),'Ziplock HPP must use the selected size rather than the binder category or both sizes in its title.');
}
profitExpectSame('category:cover_a5',ProfitLossService::categoryFor(['product_name'=>'COVER SAMPUL (2 Buah) Binder A5 B5','variation_name'=>'Transparan,A5 20 Lubang'])['key'],'Cover size must come from the selected variant.');
profitExpectSame(null,ProfitLossService::categoryFor(['product_name'=>'ZIPLOCK BINDER A5 B5']),'A listing with both sizes and no selected variant must not guess a cost category.');
$stickerOne=ProfitLossService::categoryFor(['sku_id'=>'STICKER-CAT','product_name'=>'Sticker Kucing Duduk'])['key'];
$stickerTwo=ProfitLossService::categoryFor(['sku_id'=>'OTHER-MARKETPLACE-ID','product_name'=>'Sticker Kucing Duduk'])['key'];
profitExpectSame($stickerOne,$stickerTwo,'The same sticker design from different marketplaces must share one HPP entry.');
profitExpectSame($stickerOne,ProfitLossService::categoryFor(['sku_id'=>'OTHER-VARIATION','product_name'=>'Sticker Kucing Duduk','variation_name'=>'Pack 50'])['key'],'Sticker marketplace variations must not duplicate a design-level HPP entry.');
profitExpectSame(true,str_starts_with(ProfitLossService::categoryFor(['sku_id'=>'STIKER-CAT','product_name'=>'STIKER KUCING HITAM'])['key'],'sticker:name:'),'Indonesian STIKER names must retain a distinct HPP entry.');
echo "ProfitLossService tests passed\n";
