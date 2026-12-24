<?php
declare(strict_types=1);

const PANEL_VERSION = '1.6';

/** Arabic unless the visitor picked English with the language button. */
function lang(): string
{
    return PHP_SAPI === 'cli' || ($_COOKIE['lang'] ?? '') === 'en' ? 'en' : 'ar';
}

function t(string $text): string
{
    static $ar;
    return lang() === 'ar' ? (($ar ??= require __DIR__ . '/lang/ar.php')[$text] ?? $text) : $text;
}

/** The currency sign shown next to amounts; Panel sets the code chosen in Settings. */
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

/** Keep Latin words and codes in order inside Arabic text. */
function bidi(string $text): string
{
    if (!preg_match('/\p{Arabic}/u', $text)) {
        return $text;
    }
    $runs = preg_replace('~[A-Za-z0-9]+(?:[ ._+:/-]+[A-Za-z0-9]+)*~', "\u{2066}\$0\u{2069}", $text);
    return "\u{2068}$runs\u{2069}";
}

function months_label(int $m): string
{
    if (lang() !== 'ar') {
        return $m . ($m > 1 ? ' months' : ' month');
    }
    return $m === 1 ? 'شهر واحد' : ($m === 2 ? 'شهران' : ($m === 12 ? 'سنة' : ($m === 24 ? 'سنتان' : $m . ($m <= 10 ? ' أشهر' : ' شهراً'))));
}

/** Day count with the right plural; $after is for the "ago" form. */
function days_label(int $n, bool $after = false): string
{
    if (lang() !== 'ar') {
        return $n . ($n === 1 ? ' day' : ' days');
    }
    $r = $n % 100;
    return $n === 1 ? 'يوم واحد' : ($n === 2 ? ($after ? 'يومين' : 'يومان') : $n . ($r >= 3 && $r <= 10 ? ' أيام' : ($r >= 11 ? ' يوماً' : ' يوم')));
}

/** "2026-12" as a month name, with the names used in Algeria. */
function month_name(string $ym): string
{
    $ar = ['جانفي', 'فيفري', 'مارس', 'أفريل', 'ماي', 'جوان', 'جويلية', 'أوت', 'سبتمبر', 'أكتوبر', 'نوفمبر', 'ديسمبر'];
    $date = new DateTimeImmutable("$ym-01");
    return lang() === 'ar' ? $ar[(int) $date->format('n') - 1] . $date->format(' Y') : $date->format('F Y');
}

/** Algeria's wilayas by official number (law 26-06: 69 of them). */
const WILAYAS = [
    1 => 'أدرار', 2 => 'الشلف', 3 => 'الأغواط', 4 => 'أم البواقي', 5 => 'باتنة', 6 => 'بجاية',
    7 => 'بسكرة', 8 => 'بشار', 9 => 'البليدة', 10 => 'البويرة', 11 => 'تمنراست', 12 => 'تبسة',
    13 => 'تلمسان', 14 => 'تيارت', 15 => 'تيزي وزو', 16 => 'الجزائر', 17 => 'الجلفة', 18 => 'جيجل',
    19 => 'سطيف', 20 => 'سعيدة', 21 => 'سكيكدة', 22 => 'سيدي بلعباس', 23 => 'عنابة', 24 => 'قالمة',
    25 => 'قسنطينة', 26 => 'المدية', 27 => 'مستغانم', 28 => 'المسيلة', 29 => 'معسكر', 30 => 'ورقلة',
    31 => 'وهران', 32 => 'البيض', 33 => 'إليزي', 34 => 'برج بوعريريج', 35 => 'بومرداس', 36 => 'الطارف',
    37 => 'تندوف', 38 => 'تيسمسيلت', 39 => 'الوادي', 40 => 'خنشلة', 41 => 'سوق أهراس', 42 => 'تيبازة',
    43 => 'ميلة', 44 => 'عين الدفلى', 45 => 'النعامة', 46 => 'عين تموشنت', 47 => 'غرداية', 48 => 'غليزان',
    49 => 'تيميمون', 50 => 'برج باجي مختار', 51 => 'أولاد جلال', 52 => 'بني عباس', 53 => 'عين صالح', 54 => 'عين قزام',
    55 => 'تقرت', 56 => 'جانت', 57 => 'المغير', 58 => 'المنيعة', 59 => 'أفلو', 60 => 'بريكة',
    61 => 'القنطرة', 62 => 'بئر العاتر', 63 => 'العريشة', 64 => 'قصر الشلالة', 65 => 'عين وسارة', 66 => 'مسعد',
    67 => 'قصر البخاري', 68 => 'بوسعادة', 69 => 'الأبيض سيدي الشيخ',
];

require __DIR__ . '/Db.php';
require __DIR__ . '/Security.php';
require __DIR__ . '/Validator.php';
require __DIR__ . '/OscamApi.php';
require __DIR__ . '/Panel.php';
require __DIR__ . '/Billing.php';
require __DIR__ . '/LoginGuard.php';
require __DIR__ . '/System.php';
require_once __DIR__ . '/Updater.php';
require __DIR__ . '/DuckDns.php';

function panel_boot(): Panel
{
    $file = getenv('PANEL_CONFIG') ?: dirname(__DIR__) . '/config.php';
    if (!is_file($file)) {
        throw new RuntimeException('config.php is missing. Run: php bin/panel init');
    }

    $cfg = require $file;
    if (!is_array($cfg) || empty($cfg['app_key']) || empty($cfg['oscam']['url'])) {
        throw new RuntimeException('config.php is incomplete. Run: php bin/panel init');
    }

    $cfg = array_replace_recursive([
        'timezone' => 'Africa/Algiers',
        'oscam' => ['url' => '', 'username' => '', 'password' => ''],
        'security' => ['secure_cookies' => true],
        'default_group' => '1',
        'ignored_users' => [],
    ], $cfg);

    if (!in_array(strtolower((string) parse_url($cfg['oscam']['url'], PHP_URL_SCHEME)), ['http', 'https'], true)) {
        throw new RuntimeException('OSCam URL must use HTTP or HTTPS.');
    }
    date_default_timezone_set($cfg['timezone']);
    return new Panel($cfg);
}
