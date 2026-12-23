<?php
declare(strict_types=1);

final class ShopeeMonitoringClient
{
    private const PATHS=['/api/v2/product/get_item_list','/api/v2/product/get_item_extra_info','/api/v2/order/get_order_list','/api/v2/order/get_order_detail'];
    public function __construct(private MarketplaceOAuthService $oauth){}
    public function get(string $path,array $extra): array
    {
        if(!in_array($path,self::PATHS,true))throw new RuntimeException('endpoint_not_allowed');
        $auth=$this->oauth->credentials('shopee');$cfg=$auth['config'];$host=rtrim((string)$cfg['api_host'],'/');
        if($host!=='https://partner.shopeemobile.com')throw new RuntimeException('production_host_required');
        $p=(string)$cfg['partner_id'];$token=$auth['access_token'];$shop=$auth['account_id'];$ts=time();
        $query=['partner_id'=>$p,'timestamp'=>$ts,'access_token'=>$token,'shop_id'=>$shop,'sign'=>hash_hmac('sha256',$p.$path.$ts.$token.$shop,$cfg['partner_key'])]+$extra;
        for($attempt=0;$attempt<2;$attempt++){
            $ch=curl_init($host.$path.'?'.http_build_query($query,'','&',PHP_QUERY_RFC3986));curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>10,CURLOPT_TIMEOUT=>40,CURLOPT_FOLLOWLOCATION=>false]);
            $raw=curl_exec($ch);$http=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE);curl_close($ch);
            if(($raw===false||$http>=500||$http===429)&&$attempt===0){usleep(500000);continue;}
            if($raw===false||$http!==200)throw new RuntimeException('shopee_transport_http_'.$http);
            $json=json_decode($raw,true);if(!is_array($json))throw new RuntimeException('shopee_invalid_json');
            if(!in_array((string)($json['error']??''),['','0'],true))throw new RuntimeException('shopee_api_'.substr(preg_replace('/[^a-zA-Z0-9_.-]/','',(string)$json['error']),0,80));
            if(!isset($json['response'])||!is_array($json['response']))throw new RuntimeException('shopee_missing_response');
            return $json;
        }
        throw new RuntimeException('shopee_transport_failed');
    }
}
