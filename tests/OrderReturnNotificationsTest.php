<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/OrderReturnNotifications.php';
require dirname(__DIR__).'/src/TikTokReturnReader.php';
function expectReturn(bool $condition,string $message): void { if (!$condition) throw new RuntimeException($message); }
$state = ['records'=>[],'pending'=>[],'sent'=>[]];
$row = ['return_sn'=>'RETUR1','order_sn'=>'ORDER1','status'=>'REQUESTED','create_time'=>1700000000];
OrderReturnNotifications::collect($state,[$row,$row]);
expectReturn(count($state['pending'])===1,'Overlapping scans must not duplicate returns.');
$id = array_key_first($state['pending']);
$state['sent'][$id] = ['at'=>time()]; unset($state['pending'][$id]);
$row['status'] = 'ACCEPTED';
OrderReturnNotifications::collect($state,[$row]);
expectReturn($state['pending']===[],'Sent returns must not send another email on status changes.');
expectReturn($state['records'][$id]['status']==='ACCEPTED','Keep the latest observed status in the bell.');
expectReturn(str_contains(OrderReturnNotifications::emailText($state['records']),'ORDER1'),'Email identifies the order.');
$row['return_sn'] = 'RETUR2';
OrderReturnNotifications::collect($state,[$row]);
expectReturn(count($state['pending'])===1,'A separate return for the same order must notify.');
$rejected=false;
try { OrderReturnNotifications::collect($state,[['return_sn'=>'BAD']]); } catch (RuntimeException $e) { $rejected=true; }
expectReturn($rejected,'Malformed responses must not advance the checkpoint.');
OrderReturnNotifications::collect($state,[['order_id'=>'123','return_id'=>'RETUR1','return_status'=>'AWAITING_BUYER_SHIP']],'tiktok');
expectReturn(count($state['records'])===3,'Marketplace IDs must not collide.');
$item=$state['records'][hash('sha256','tiktok:RETUR1')];
expectReturn($item['order_sn']==='TIKTOK:123'&&str_contains($item['url'],'tokopedia.com'),'TikTok links and order IDs use the correct marketplace.');
$auth=['config'=>['app_key'=>'test','app_secret'=>'secret','shop_cipher'=>'cipher'],'access_token'=>'token'];
$calls=0;
$reader=new TikTokReturnReader(static function($path,$q,$body)use(&$calls){
    $calls++;expectReturn(json_decode($body,true)['update_time_lt']===201,'Use an exclusive upper time bound.');
    expectReturn($calls===1?!isset($q['page_token']):$q['page_token']==='next','Follow pagination with unchanged filters.');
    return ['code'=>0,'data'=>['return_orders'=>[['order_id'=>'123','return_id'=>(string)$calls]],'next_page_token'=>$calls===1?'next':'']];
});
expectReturn(count($reader->read($auth,100,200))===2,'Collect every page.');
$reader=new TikTokReturnReader(static fn()=>['code'=>0,'data'=>['return_orders'=>[],'next_page_token'=>'repeat']]);
$rejected=false;try{$reader->read($auth,100,200);}catch(RuntimeException $e){$rejected=true;}
expectReturn($rejected,'Repeated cursors must fail instead of accepting an incomplete scan.');
echo "Return notification deduplication and email tests passed.\n";
