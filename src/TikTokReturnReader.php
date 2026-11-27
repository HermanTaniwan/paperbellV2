<?php
declare(strict_types=1);

final class TikTokReturnReader
{
    public function __construct(private mixed $transport=null) {}

    public function read(array $auth,int $from,int $to): array
    {
        $cfg=$auth['config'];$rows=[];$cursor='';$seen=[];
        for($page=1;$page<=200;$page++){
            $path='/return_refund/202602/returns/search';
            $q=['app_key'=>$cfg['app_key'],'shop_cipher'=>$cfg['shop_cipher'],'timestamp'=>(string)time(),'page_size'=>'50','sort_field'=>'update_time','sort_order'=>'ASC'];
            if($cursor!=='')$q['page_token']=$cursor;
            $body=json_encode(['update_time_ge'=>$from,'update_time_lt'=>$to+1],JSON_THROW_ON_ERROR);
            ksort($q,SORT_STRING);$source=$path;foreach($q as $key=>$value)$source.=$key.$value;
            $secret=(string)$cfg['app_secret'];$q['sign']=hash_hmac('sha256',$secret.$source.$body.$secret,$secret);
            if($this->transport){$json=($this->transport)($path,$q,$body);}
            else{
                $ch=curl_init(rtrim($cfg['api_base']??'https://open-api.tiktokglobalshop.com','/').$path.'?'.http_build_query($q,'','&',PHP_QUERY_RFC3986));
                curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>15,CURLOPT_TIMEOUT=>40,CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$body,CURLOPT_HTTPHEADER=>['Content-Type: application/json','x-tts-access-token: '.$auth['access_token']]]);
                $raw=curl_exec($ch);$http=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE);curl_close($ch);
                if($raw===false||$http!==200){
                    $error=$raw===false?[]:json_decode($raw,true);
                    fwrite(STDERR,'TikTok return HTTP status: '.$http.'; API code: '.(int)($error['code']??0).PHP_EOL);
                    throw new RuntimeException('TikTok return request failed.',(int)($error['code']??0));
                }
                $json=json_decode($raw,true,512,JSON_BIGINT_AS_STRING|JSON_THROW_ON_ERROR);
            }
            if((int)($json['code']??-1)!==0){fwrite(STDERR,'TikTok return API error code: '.(int)($json['code']??-1).PHP_EOL);throw new RuntimeException('TikTok return request rejected.');}
            $data=$json['data']??null;
            if(!is_array($data)||!isset($data['return_orders'])||!is_array($data['return_orders']))throw new RuntimeException('Invalid TikTok return response.');
            $rows=array_merge($rows,$data['return_orders']);
            $cursor=(string)($data['next_page_token']??'');
            if($cursor==='')return $rows;
            if(isset($seen[$cursor]))throw new RuntimeException('Repeated TikTok return cursor.');
            $seen[$cursor]=true;
        }
        throw new RuntimeException('TikTok return page limit reached.');
    }
}
