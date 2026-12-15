<?php
declare(strict_types=1);

/** Signed product requests using the installation's encrypted OAuth credentials. */
final class MarketplaceProductClient
{
    public function __construct(private MarketplaceOAuthService $oauth) {}

    public function request(string $provider,string $method,string $path,array $query=[],?array $body=null): array
    {
        $auth=$this->oauth->credentials($provider);$cfg=$auth['config'];
        $payload=$body===null?null:json_encode($body,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
        $headers=['Content-Type: application/json'];
        if($provider==='shopee'){
            $partner=(string)$cfg['partner_id'];$token=(string)$auth['access_token'];$shop=(string)$auth['account_id'];$time=time();
            $query=['partner_id'=>$partner,'timestamp'=>$time,'sign'=>hash_hmac('sha256',$partner.$path.$time.$token.$shop,(string)$cfg['partner_key']),'access_token'=>$token,'shop_id'=>$shop]+$query;
            $base=$cfg['api_host'];
        }elseif($provider==='tiktok'){
            $query=['app_key'=>(string)$cfg['app_key'],'shop_cipher'=>(string)$cfg['shop_cipher'],'timestamp'=>(string)time()]+$query;ksort($query,SORT_STRING);
            $source=$path;foreach($query as $key=>$value)$source.=$key.$value;$source.=$payload??'';$secret=(string)$cfg['app_secret'];
            $query['sign']=hash_hmac('sha256',$secret.$source.$secret,$secret);$headers[]='x-tts-access-token: '.$auth['access_token'];$base=$cfg['api_base'];
        }else throw new InvalidArgumentException('Marketplace tidak didukung');
        $curl=curl_init(rtrim((string)$base,'/').$path.'?'.http_build_query($query,'','&',PHP_QUERY_RFC3986));
        curl_setopt_array($curl,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>15,CURLOPT_TIMEOUT=>90,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_CUSTOMREQUEST=>$method,CURLOPT_HTTPHEADER=>$headers]);
        if($payload!==null)curl_setopt($curl,CURLOPT_POSTFIELDS,$payload);
        $raw=curl_exec($curl);$status=(int)curl_getinfo($curl,CURLINFO_RESPONSE_CODE);$error=curl_error($curl);curl_close($curl);
        if($raw===false)throw new RuntimeException('Koneksi marketplace gagal: '.$error);
        $json=json_decode($raw,true);
        if(!is_array($json))throw new RuntimeException('Marketplace tidak mengembalikan JSON (HTTP '.$status.')');
        if($status<200||$status>=300)throw new RuntimeException('Marketplace HTTP '.$status.': '.($json['message']??$json['error']??'rejected'));
        if($provider==='shopee'&&!in_array((string)($json['error']??''),['','0'],true))throw new RuntimeException('Shopee: '.($json['message']??$json['error']).' ['.$json['error'].']');
        if($provider==='tiktok'&&(int)($json['code']??-1)!==0)throw new RuntimeException('TikTok: '.($json['message']??'error').' ['.($json['code']??'?').']');
        return $json;
    }
}
