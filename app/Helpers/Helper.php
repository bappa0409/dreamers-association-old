<?php

use App\Services\SettingService;

if(!function_exists('setting')){
    function setting(string $key,mixed $default=null): mixed
    {
        return app(SettingService::class)->get($key,$default);
    }
}

if(!function_exists('app_round')){
    function app_round(float|int|string|null $value,int $precision=2): float
    {
        $value=(float)($value??0);
        $factor=10**$precision;

        /*
         * Directional rounding must never move an amount that is already
         * exact to $precision decimals. Float multiplication introduces
         * binary noise (1050.10*100 = 105009.99999999999), which floor()/ceil()
         * would turn into a wrong cent, so the scaled value is normalised first.
         */
        $scaled=round($value*$factor,6);

        return match(setting('rounding_mode','nearest')){
            'up'=>ceil($scaled)/$factor,
            'down'=>floor($scaled)/$factor,
            default=>round($value,$precision),
        };
    }
}

if(!function_exists('money')){
    function money(float|int|string|null $amount): string
    {
        $symbol=setting('currency_symbol','৳');

        return $symbol.number_format(
            app_round($amount),
            2
        );
    }
}

if(!function_exists('app_date')){
    function app_date($date): ?string
    {
        if(!$date)return null;

        return \Carbon\Carbon::parse($date)->format(
            setting('date_format','d-m-Y')
        );
    }
}

if(!function_exists('excel_export_cell')){
    /**
     * Neutralize spreadsheet formula injection when a cell is opened in Excel.
     */
    function excel_export_cell(mixed $value): mixed
    {
        if(!is_string($value)||$value===''){
            return $value;
        }

        return preg_match('/^[=+\-@\t\r]/',$value)===1
            ?"'".$value
            :$value;
    }
}

if(!function_exists('audit_redact_login')){
    function audit_redact_login(?string $login): string
    {
        $login=trim((string)$login);

        if($login===''){
            return 'unknown';
        }

        return 'id:'.substr(hash('sha256',strtolower($login)),0,12);
    }
}

if(!function_exists('app_datetime')){
    function app_datetime($date): ?string
    {
        if(!$date)return null;

        $format=setting('date_format','d-m-Y');
        $timeFormat=setting('time_format','12')==='24'
            ?'H:i'
            :'h:i A';

        return \Carbon\Carbon::parse($date)
            ->format("{$format} {$timeFormat}");
    }
}