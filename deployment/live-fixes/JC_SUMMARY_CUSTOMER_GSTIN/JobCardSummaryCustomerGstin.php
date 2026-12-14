<?php
declare(strict_types=1);
namespace App\Services;
use Illuminate\Support\Facades\DB;

final class JobCardSummaryCustomerGstin
{
    private static function phone($value): string
    {
        $n=preg_replace('/\D+/','',(string)$value);
        if(strlen($n)===12 && str_starts_with($n,'91'))$n=substr($n,2);
        if(strlen($n)===11 && str_starts_with($n,'0'))$n=substr($n,1);
        return strlen($n)===10?$n:'';
    }
    private static function name($value): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u',' ',(string)$value)??''));
    }
    private static function email($value): string
    {
        return mb_strtolower(trim((string)$value));
    }
    public static function resolve($job): ?string
    {
        $phone=self::phone($job->customer_phone??'');
        $email=self::email($job->customer_email??'');
        if($phone==='' && $email==='')return null;
        $rows=DB::table('am_customer_master')->where(function($q)use($phone,$email){
            if($phone!==''){
                $q->orWhereIn(DB::raw("REGEXP_REPLACE(COALESCE(phone,''),'[^0-9]','')"),[$phone,'91'.$phone,'0'.$phone]);
            }
            if($email!=='')$q->orWhereRaw("LOWER(TRIM(COALESCE(email,'')))=?",[$email]);
        })->get(['id','name','phone','email','gstin']);
        return self::verifiedGstin($job,$rows);
    }
    // Never infer identity from a numeric ID shared by different master tables.
    public static function verifiedGstin($job,iterable $rows): ?string
    {
        $name=self::name($job->customer_name??'');
        $phone=self::phone($job->customer_phone??'');
        $email=self::email($job->customer_email??'');
        if($name==='')return null;
        $matches=[];
        foreach($rows as $row){
            if(self::name($row->name??'')!==$name)continue;
            $p=self::phone($row->phone??'');$e=self::email($row->email??'');
            if($phone!==''&&$p!==''&&$phone!==$p)continue;
            if($email!==''&&$e!==''&&$email!==$e)continue;
            if(!(($phone!==''&&$p===$phone)||($email!==''&&$e===$email)))continue;
            $matches[] = strtoupper(trim((string)($row->gstin??'')));
        }
        // Duplicate matching records are ambiguous, even if one has a blank GSTIN.
        if(count($matches)!==1)return null;
        return preg_match('/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/D',$matches[0])?$matches[0]:null;
    }
}
