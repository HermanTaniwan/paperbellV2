<?php
declare(strict_types=1);
require __DIR__.'/../src/ShopeeDailyMonitoring.php';
function monAssert(bool $value,string $message):void{if(!$value)throw new RuntimeException($message);}
$calls=[];
$get=static function(string $path,array $q)use(&$calls):array{
    $calls[]=[$path,$q];
    if($path==='/api/v2/product/get_item_list')return ['response'=>['item'=>$q['item_status']==='NORMAL'?array_map(fn($id)=>['item_id'=>$id],range(1,51)):[['item_id'=>51]],'has_next_page'=>false]];
    if($path==='/api/v2/product/get_item_extra_info'){$ids=explode(',',$q['item_id_list']);monAssert(count($ids)<=50,'API batch exceeds 50.');return ['response'=>['item_list'=>array_map(fn($id)=>['item_id'=>$id,'views'=>0,'sale'=>2],$ids)]];}
    throw new RuntimeException('Unexpected endpoint');
};
$now=new DateTimeImmutable('2026-12-23T07:00:00+07:00');$c=new ShopeeDailyMonitoring($get);$result=$c->products($now);
monAssert($result['row']['items_expected']===51&&$result['row']['items_returned']===51,'Deduplicate NORMAL/UNLIST IDs.');
monAssert($result['row']['pageviews_snapshot']===0,'Real zero views must remain zero.');
monAssert($result['row']['sale_units_snapshot']===102,'Only aggregate each listing once.');
monAssert($result['row']['delta_pageviews']===null&&$result['row']['unique_visitors']===null,'Never equate product views to daily/unique traffic.');
$partial=new ShopeeDailyMonitoring(static function($path,$q){return $path==='/api/v2/product/get_item_list'?['response'=>['item'=>[['item_id'=>1],['item_id'=>2]],'has_next_page'=>false]]:['response'=>['item_list'=>[['item_id'=>1,'views'=>8,'sale'=>null]]]];});
$r=$partial->products($now)['row'];monAssert($r['status']==='partial'&&$r['pageviews_snapshot']===null&&$r['missing_items']===1,'Incomplete coverage must not publish a fake complete total.');
$start=(new DateTimeImmutable('2026-12-22T00:00:00+07:00'))->getTimestamp();
$orders=[
 ['order_sn'=>'A','create_time'=>$start+1,'pay_time'=>$start+50,'currency'=>'IDR','order_status'=>'PROCESSED','item_list'=>[['model_discounted_price'=>0,'model_quantity_purchased'=>1]]],
 ['order_sn'=>'B','create_time'=>$start+2,'pay_time'=>0,'currency'=>'IDR','order_status'=>'READY_TO_SHIP','item_list'=>[['model_discounted_price'=>100,'model_quantity_purchased'=>1]]],
 ['order_sn'=>'C','create_time'=>$start+3,'pay_time'=>$start+55,'currency'=>'IDR','order_status'=>'CANCELLED','item_list'=>[['model_discounted_price'=>200,'model_quantity_purchased'=>1]]],
 ['order_sn'=>'D','create_time'=>$start+4,'pay_time'=>$start+60,'currency'=>'IDR','order_status'=>'COMPLETED','item_list'=>[['model_discounted_price'=>150,'model_quantity_purchased'=>2]]],
];
$getOrder=static function($path,$q)use($orders,$start){if(str_ends_with($path,'get_order_list')){monAssert($q['time_from']===$start&&$q['time_to']===$start+86399,'Use WIB day boundaries.');return ['response'=>['order_list'=>array_map(fn($o)=>['order_sn'=>$o['order_sn']],$orders),'more'=>false]];}return ['response'=>['order_list'=>$orders]];};
$r=(new ShopeeDailyMonitoring($getOrder))->orders(new DateTimeImmutable('2026-12-22T00:00:00+07:00'),$now);
monAssert($r['orders']===4&&$r['paid_orders']===2,'Paid cohort requires pay_time; COD awaiting payment and cancelled are excluded.');
monAssert($r['paid_merchandise_sales_idr']===300.0&&$r['aov_paid_idr']===150.0,'Use item merchandise prices, including legitimate free items.');
monAssert($r['conversion_rate']===null,'No valid live traffic denominator.');
monAssert(ShopeeDailyMonitoring::merchandise(['currency'=>'USD','item_list'=>[]])===null,'Never combine currencies or missing prices into IDR sales.');
$csv=ShopeeDailyMonitoring::csv([$r]);monAssert(!str_contains($csv,'order_sn')&&!str_contains($csv,'access_token')&&!str_contains($csv,'buyer_username'),'Export contains only allowlisted aggregate columns.');
echo "ShopeeDailyMonitoring tests passed\n";
