<?php
declare(strict_types=1);

/** Single-sided journal refills on Personal 95 x 171 mm paper. */
final class PersonalSizePrint
{
    public static function matches(array $mapping): bool
    {
        return preg_match('/^P(?:CAT|BEI)XX(?:BUN|YEA|MON|WEE|DAY|BLA|LIN|DOT|GRI)A6$/D', strtoupper(trim((string)($mapping['sku_id'] ?? '')))) === 1;
    }

    /** Correct saved jobs created with the former ISO A6 setting as well. */
    public static function jobSettings(array $job, string $settings): string
    {
        $name = basename(str_replace('\\','/',(string)($job['file_path'] ?? '')));
        if (($job['job_type'] ?? '') === 'label' || !in_array(strtolower($name), ['cat a6 bundling.pdf','beige a6 bundling.pdf'],true)) return $settings;
        $tokens = array_filter(explode(',',$settings),static fn($token)=>!preg_match('/^(?:paper(?:kind)?=|bin=|(?:simplex|duplexlong|duplexshort|fit|shrink|noscale|quality=normal)$)/i',trim($token)));
        return implode(',',[...$tokens,'simplex','noscale','bin=261','paper=PERSONAL']);
    }
}
