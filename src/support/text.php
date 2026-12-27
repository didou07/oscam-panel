<?php
declare(strict_types=1);

// Language, money, dates and right-to-left text.

function lang(): string
{
    return PHP_SAPI === 'cli' || ($_COOKIE['lang'] ?? '') === 'en' ? 'en' : 'ar';
}

function t(string $text): string
{
    static $ar;
    return lang() === 'ar' ? (($ar ??= require dirname(__DIR__) . '/lang/ar.php')[$text] ?? $text) : $text;
}

function currency(?string $set = null): string
{
    static $code = 'DZD';
    $code = $set ?? $code;
    return t($code);
}

function money(int $amount): string
{
    return number_format($amount) . ' ' . currency();
}

function bidi(string $text): string
{
    if (!preg_match('/\p{Arabic}/u', $text)) {
        return $text === '' ? '' : "\u{2068}$text\u{2069}";
    }
    $runs = preg_replace('~[A-Za-z0-9]+(?:[ ._+:/-]+[A-Za-z0-9]+)*\+*~', "\u{2066}\$0\u{2069}", $text);
    return "\u{2068}$runs\u{2069}";
}

function months_label(int $m): string
{
    if (lang() !== 'ar') {
        return $m . ($m > 1 ? ' months' : ' month');
    }
    return $m === 1 ? 'شهر واحد' : ($m === 2 ? 'شهران' : ($m === 12 ? 'سنة' : ($m === 24 ? 'سنتان' : $m . ($m <= 10 ? ' أشهر' : ' شهراً'))));
}

function days_label(int $n, bool $after = false): string
{
    if (lang() !== 'ar') {
        return $n . ($n === 1 ? ' day' : ' days');
    }
    $r = $n % 100;
    return $n === 1 ? 'يوم واحد' : ($n === 2 ? ($after ? 'يومين' : 'يومان') : $n . ($r >= 3 && $r <= 10 ? ' أيام' : ($r >= 11 ? ' يوماً' : ' يوم')));
}

function month_name(string $ym): string
{
    $ar = ['جانفي', 'فيفري', 'مارس', 'أفريل', 'ماي', 'جوان', 'جويلية', 'أوت', 'سبتمبر', 'أكتوبر', 'نوفمبر', 'ديسمبر'];
    $date = new DateTimeImmutable("$ym-01");
    return lang() === 'ar' ? $ar[(int) $date->format('n') - 1] . $date->format(' Y') : $date->format('F Y');
}
