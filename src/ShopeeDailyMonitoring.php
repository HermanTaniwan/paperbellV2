<?php
declare(strict_types=1);

/** Read-only marketplace metrics. No listing, stock, order, label or print writes. */
final class ShopeeDailyMonitoring
{
    public const COLUMNS=['data_date','observed_at_wib','source','order_basis','unique_visitors','product_clicks','orders','sales_idr','paid_orders','paid_merchandise_sales_idr','aov_paid_idr','conversion_rate','ad_spend_idr','pageviews_snapshot','sale_units_snapshot','delta_pageviews','items_expected','items_returned','missing_items','source_updated_at_wib','freshness','status','note'];

    public function __construct(private Closure $get) {}

    public static function emptyRow(string $date,string $at,string $source): array
    {
        return array_replace(array_fill_keys(self::COLUMNS,null),['data_date'=>$date,'observed_at_wib'=>$at,'source'=>$source]);
    }

    public function products(DateTimeImmutable $observed): array
    {
        $ids=[];
        foreach(['NORMAL','UNLIST'] as $status){
            $offset=0;
            for($page=0;$page<100;$page++){
                $r=($this->get)('/api/v2/product/get_item_list',['item_status'=>$status,'offset'=>$offset,'page_size'=>50])['response']??[];
                if(!isset($r['item'])&&!isset($r['item_list']))throw new RuntimeException('product_list_missing');
                foreach(($r['item']??$r['item_list']??[]) as $item)if(isset($item['item_id']))$ids[(string)$item['item_id']]=true;
                if(empty($r['has_next_page']))break;
                $next=(int)($r['next_offset']??($offset+50));
                if($next<=$offset||$page===99)throw new RuntimeException('product_pagination_incomplete');
                $offset=$next;
            }
        }
        if(!$ids)throw new RuntimeException('product_list_empty');
        $items=[];
        foreach(array_chunk(array_keys($ids),50) as $batch){
            $r=($this->get)('/api/v2/product/get_item_extra_info',['item_id_list'=>implode(',',$batch)]);
            foreach(($r['response']['item_list']??[]) as $item){$id=(string)($item['item_id']??'');if(isset($ids[$id]))$items[$id]=['item_id'=>$id,'views'=>self::count($item['views']??null),'sale'=>self::count($item['sale']??null)];}
        }
        $row=self::emptyRow($observed->format('Y-m-d'),$observed->format(DATE_ATOM),'shopee_openapi_item_extra_snapshot');
        $row['items_expected']=count($ids);$row['items_returned']=count($items);$row['missing_items']=count($ids)-count($items);
        $complete=$row['missing_items']===0;
        $views=array_column($items,'views');$sales=array_column($items,'sale');
        $row['pageviews_snapshot']=$complete&&!in_array(null,$views,true)?array_sum($views):null;
        $row['sale_units_snapshot']=$complete&&!in_array(null,$sales,true)?array_sum($sales):null;
        $row['freshness']='observed_now_metric_timestamp_unknown';
        $row['status']=$complete&&!in_array(null,$views,true)&&!in_array(null,$sales,true)?'snapshot_only':'partial';
        $row['note']='NORMAL+UNLIST listing snapshot; views window and sale basis unverified; NOT unique visitors or daily sales; delta withheld';
        return ['row'=>$row,'items'=>array_values($items)];
    }

    public function orders(DateTimeImmutable $date,DateTimeImmutable $observed): array
    {
        $start=$date->setTime(0,0);$end=$start->modify('+1 day');$ids=[];$cursor='';
        for($page=0;$page<100;$page++){
            $q=['time_range_field'=>'create_time','time_from'=>$start->getTimestamp(),'time_to'=>$end->getTimestamp()-1,'page_size'=>50];
            if($cursor!=='')$q['cursor']=$cursor;
            $r=($this->get)('/api/v2/order/get_order_list',$q)['response']??[];
            if(!isset($r['order_list'])||!is_array($r['order_list']))throw new RuntimeException('order_list_missing');
            foreach(($r['order_list']??[]) as $item)if(!empty($item['order_sn']))$ids[(string)$item['order_sn']]=true;
            if(empty($r['more']))break;
            $next=(string)($r['next_cursor']??'');if($next===''||$next===$cursor||$page===99)throw new RuntimeException('order_pagination_incomplete');$cursor=$next;
        }
        $orders=[];
        foreach(array_chunk(array_keys($ids),50) as $batch){
            $r=($this->get)('/api/v2/order/get_order_detail',['order_sn_list'=>implode(',',$batch),'response_optional_fields'=>'order_status,create_time,update_time,pay_time,currency,item_list']);
            foreach(($r['response']['order_list']??[]) as $order){$id=(string)($order['order_sn']??'');if(isset($ids[$id]))$orders[$id]=$order;}
        }
        $row=self::emptyRow($date->format('Y-m-d'),$observed->format(DATE_ATOM),'shopee_openapi_orders_created_cohort');
        $row['order_basis']='created_date_WIB_paid_as_of_observed_time';$row['orders']=count($ids);
        $paid=0;$sales=0.0;$valid=count($orders)===count($ids);$pricesValid=true;
        foreach($orders as $order){
            $created=(int)($order['create_time']??0);
            if($created<$start->getTimestamp()||$created>=$end->getTimestamp()){$valid=false;continue;}
            if(!array_key_exists('pay_time',$order)){$valid=false;continue;}
            if((int)$order['pay_time']<=0||in_array(strtoupper((string)($order['order_status']??'')),['CANCELLED','CANCELED'],true))continue;
            $paid++;
            $amount=self::merchandise($order);
            if($amount===null)$pricesValid=false;else $sales+=$amount;
        }
        $row['paid_orders']=$valid?$paid:null;
        $row['paid_merchandise_sales_idr']=$valid&&$pricesValid?round($sales,2):null;
        $row['aov_paid_idr']=$valid&&$pricesValid&&$paid>0?round($sales/$paid,2):null;
        $row['freshness']='live_API_read_cohort_can_change';$row['status']=$valid&&$pricesValid?'ok':'partial';
        $row['note']='Orders CREATED on data_date; paid means pay_time>0 excluding cancelled as of observation. Gross item discounted price x qty, IDR, before order vouchers/refunds; excludes shipping. NOT paid-date Seller Centre GMV.';
        return $row;
    }

    public static function merchandise(array $order): ?float
    {
        if(($order['currency']??'')!=='IDR'||empty($order['item_list']))return null;
        $amount=0.0;
        foreach($order['item_list'] as $item){$price=$item['model_discounted_price']??$item['model_original_price']??null;$qty=$item['model_quantity_purchased']??null;if(!is_numeric($price)||!is_numeric($qty)||(float)$price<0||(int)$qty<1)return null;$amount+=(float)$price*(int)$qty;}
        return $amount;
    }

    private static function count(mixed $v): ?int{return is_numeric($v)&&(float)$v>=0?(int)$v:null;}

    public static function csv(array $rows): string
    {
        usort($rows,fn($a,$b)=>strcmp($a['data_date'].'/'.$a['source'],$b['data_date'].'/'.$b['source']));
        $f=fopen('php://temp','w+');fputcsv($f,self::COLUMNS,escape:'');
        foreach($rows as $row)fputcsv($f,array_map(fn($key)=>$row[$key]??'',self::COLUMNS),escape:'');
        rewind($f);$csv=stream_get_contents($f);fclose($f);return $csv;
    }
}
