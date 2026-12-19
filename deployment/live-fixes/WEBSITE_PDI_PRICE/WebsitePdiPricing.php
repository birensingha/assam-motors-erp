<?php
declare(strict_types=1);
namespace App\Support;

final class WebsitePdiPricing
{
    public function __construct(private string $path) {}
    public static function forApp(): self {
        return new self(dirname(__DIR__,2).'/storage/app/website-pdi-pricing.json');
    }
    public static function calculate(int $regular, int $discount, bool $enabled): array {
        if ($regular < 100 || $regular > 100000000 || $discount < 0 || $discount > 9999) {
            throw new \InvalidArgumentException('Invalid price or discount.');
        }
        $effective = $enabled ? $discount : 0;
        $payable = intdiv($regular * (10000 - $effective) + 5000, 10000);
        if ($payable < 1) throw new \InvalidArgumentException('Payable amount must be positive.');
        return ['regular_paise'=>$regular,'discount_bps'=>$discount,'offer_enabled'=>$enabled,
            'effective_discount_bps'=>$effective,'payable_paise'=>$payable];
    }
    public static function parseDecimal(string $value): int {
        if (!preg_match('/^\d{1,7}(?:\.\d{1,2})?$/D', $value)) {
            throw new \InvalidArgumentException('Enter a valid amount with up to two decimal places.');
        }
        [$whole,$fraction]=array_pad(explode('.',$value,2),2,'');
        return (int)$whole*100+(int)str_pad($fraction,2,'0');
    }
    public function read(): array {
        if (!is_file($this->path)) return self::calculate(150000,2500,true)+['revision'=>0,'history'=>[]];
        $data=json_decode((string)file_get_contents($this->path),true,512,JSON_THROW_ON_ERROR);
        if (!is_array($data) || !is_int($data['regular_paise']??null) || !is_int($data['discount_bps']??null)
            || !is_bool($data['offer_enabled']??null) || !is_int($data['revision']??null)) {
            throw new \RuntimeException('Invalid PDI settings.');
        }
        return self::calculate($data['regular_paise'],$data['discount_bps'],$data['offer_enabled'])+
            ['revision'=>$data['revision'],'updated_at'=>$data['updated_at']??null,'history'=>$data['history']??[]];
    }
    public function publicRate(): array {
        $data=$this->read();
        unset($data['history'],$data['updated_at']);
        return $data;
    }
    public function save(int $regular,int $discount,bool $enabled,int $actor,int $expectedRevision): array {
        $next=self::calculate($regular,$discount,$enabled);
        $lock=fopen($this->path.'.lock','c');
        if (!$lock) throw new \RuntimeException('Cannot lock PDI settings.');
        try {
            if (!flock($lock,LOCK_EX)) throw new \RuntimeException('Cannot lock PDI settings.');
            $old=$this->read();
            if ($old['revision']!==$expectedRevision) throw new \DomainException('Settings changed. Reload and try again.');
            if ($old['regular_paise']===$regular && $old['discount_bps']===$discount && $old['offer_enabled']===$enabled) return $old;
            $history=$old['history'];
            $history[]=['revision'=>$old['revision']+1,'changed_at'=>gmdate('c'),'admin_id'=>$actor,
                'before'=>array_intersect_key($old,$next),'after'=>$next];
            $next+=['revision'=>$old['revision']+1,'updated_at'=>gmdate('c'),'history'=>$history];
            $tmp=tempnam(dirname($this->path),'.pdi-');
            if ($tmp===false) throw new \RuntimeException('Cannot write PDI settings.');
            try {
                $json=json_encode($next,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT);
                if (file_put_contents($tmp,$json) !== strlen($json) || !chmod($tmp,0600) || !rename($tmp,$this->path)) {
                    throw new \RuntimeException('Cannot save PDI settings.');
                }
            } finally { if (is_file($tmp)) unlink($tmp); }
            return $next;
        } finally { flock($lock,LOCK_UN); fclose($lock); }
    }
    public function bookingAmount(?int $quotePaise=null): string {
        $rate=$this->publicRate();
        if ($quotePaise!==null && $quotePaise!==$rate['payable_paise']) {
            throw new \DomainException('PDI price has changed. Refresh the booking page and check the new price.');
        }
        return number_format($rate['payable_paise']/100,2,'.','');
    }
}
