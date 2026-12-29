<?php

namespace App\Services\Notification;

use App\Services\Storefront\MarketLanguage;
use Illuminate\Support\HtmlString;

/**
 * What every part of a letter wears, written on the part itself: the mail programs most customers read in throw away a style sheet that stands in the letter, so what is said there alone is
 * lost. The class beside it is for the few that read the sheet in the head (<x-letter>), which turns the letter for the night and for a narrow phone.
 */
final class LetterLook
{
    private const TYPE = "font-family:'Tajawal','Segoe UI',Tahoma,Arial,sans-serif;";

    private const NIGHT = '#052a1c';

    private const STYLES = [
        'page' => 'background-color:#e6ede3;',
        'around' => 'padding:28px 12px 36px;',
        'sheet' => 'width:100%;max-width:600px;background-color:#fffdf8;border-radius:28px;overflow:hidden;',
        'lamp' => 'padding:0 20px;background-color:' . self::NIGHT . ';',
        'mark' => 'padding:16px 26px 13px;background-color:#f7f4ea;border-radius:0 0 22px 22px;',
        'stage' => 'padding:0 0 38px;background-color:' . self::NIGHT . ';background-position:center bottom;background-size:600px 250px;background-repeat:no-repeat;',
        'said' => 'padding:2px 34px 34px;background-color:' . self::NIGHT . ';text-align:center;',
        'title' => self::TYPE . 'margin:0;font-size:27px;line-height:1.4;font-weight:700;color:#f7f4ea;text-align:center;',
        'number' => self::TYPE . 'margin:6px 0 0;font-size:16px;line-height:1.5;color:#e9cd98;text-align:center;',
        'body' => self::TYPE . 'padding:32px 34px 28px;font-size:16px;line-height:1.75;color:#10281c;text-align:{start};',
        'text' => self::TYPE . 'margin:0 0 14px;font-size:16px;line-height:1.75;color:#10281c;',
        'words' => self::TYPE . 'margin:0 0 18px;font-size:16px;line-height:1.75;color:#10281c;text-align:{start};word-break:break-word;',
        'quiet' => self::TYPE . 'margin:0 0 14px;font-size:14px;line-height:1.7;color:#47604f;',
        'heading' => self::TYPE . 'margin:0 0 6px;font-size:17px;line-height:1.5;font-weight:700;color:#10281c;',
        'press' => 'margin:18px auto 24px;',
        'press-ground' => 'background-color:#e9c98f;border-radius:999px;mso-padding-alt:14px 38px;text-align:center;',
        'press-word' => self::TYPE . 'display:inline-block;padding:14px 38px;font-size:17px;line-height:1.4;font-weight:700;color:#1e1606;text-decoration:none;border-radius:999px;',
        'way' => self::TYPE . 'margin:-8px 0 20px;font-size:13px;line-height:1.6;text-align:center;word-break:break-all;color:#47604f;',
        'link' => self::TYPE . 'color:#1e5b4c;text-decoration:underline;',
        'paper' => 'padding:22px 22px 14px;background-color:#f7f3e7;border-radius:20px 20px 0 0;',
        'torn' => 'height:12px;font-size:0;line-height:0;background-repeat:repeat-x;background-position:0 0;',
        'after' => 'height:22px;font-size:0;line-height:0;',
        'photo' => 'display:block;width:64px;height:72px;object-fit:cover;border-radius:32px 32px 12px 12px;background-color:#e6ede3;',
        'photo-place' => 'width:64px;padding:10px 0;vertical-align:middle;',
        'goods' => self::TYPE . 'padding:10px 14px;font-size:15px;line-height:1.5;color:#10281c;text-align:{start};vertical-align:middle;',
        'goods-price' => self::TYPE . 'padding:10px 0;font-size:15px;line-height:1.5;font-weight:700;color:#10281c;text-align:{end};vertical-align:middle;white-space:nowrap;',
        'detail' => self::TYPE . 'font-size:13px;line-height:1.6;color:#47604f;',
        'line-name' => self::TYPE . 'padding:7px 0;font-size:15px;line-height:1.6;font-weight:400;color:#47604f;text-align:{start};vertical-align:top;',
        'line-says' => self::TYPE . 'padding:7px 0 7px;padding-{start}:16px;font-size:15px;line-height:1.6;color:#10281c;text-align:{end};vertical-align:top;',
        'air' => 'height:10px;font-size:0;line-height:0;',
        'label' => self::TYPE . 'padding:14px 0 8px;font-size:15px;line-height:1.7;color:#10281c;text-align:{start};',
        'ruled' => 'height:1px;padding:0;font-size:0;line-height:0;border-top:1px dashed #c9b893;',
        'sum-name' => self::TYPE . 'padding:14px 0 8px;font-size:17px;line-height:1.4;font-weight:700;color:#10281c;text-align:{start};vertical-align:middle;',
        'sum' => self::TYPE . 'padding:14px 0 8px;font-size:26px;line-height:1.3;font-weight:400;color:#10281c;text-align:{end};vertical-align:middle;white-space:nowrap;',
        'ticket' => 'margin:8px 0 22px;background-color:#f0dcb3;border-radius:16px;',
        'notch' => 'width:12px;height:24px;font-size:0;line-height:0;background-color:#fffdf8;',
        'ticket-says' => self::TYPE . 'padding:20px 10px 4px;font-size:14px;line-height:1.5;color:#5a4418;text-align:center;',
        'code' => self::TYPE . 'padding:0 10px 18px;font-size:40px;line-height:1.35;font-weight:700;letter-spacing:9px;color:#1e1606;text-align:center;',
        'gift' => self::TYPE . 'padding:0 10px 4px;font-size:38px;line-height:1.35;font-weight:400;color:#1e1606;text-align:center;',
        'gift-after' => self::TYPE . 'padding:0 10px 20px;font-size:15px;line-height:1.6;color:#5a4418;text-align:center;',
        'road' => 'margin:22px 0 0;',
        'road-line' => 'padding:0;font-size:0;line-height:0;',
        'road-behind' => 'height:2px;font-size:0;line-height:0;background-color:#e9cd98;',
        'road-ahead' => 'height:0;font-size:0;line-height:0;border-top:2px dotted #6d8d7c;',
        'road-none' => 'height:2px;font-size:0;line-height:0;',
        'road-reached' => 'width:14px;height:14px;font-size:0;line-height:0;background-color:#e9cd98;border:4px solid #1c5540;border-radius:999px;',
        'road-next' => 'width:12px;height:12px;margin:3px;font-size:0;line-height:0;border:2px solid #6d8d7c;border-radius:999px;',
        'road-here' => self::TYPE . 'padding:7px 2px 0;font-size:13px;line-height:1.45;font-weight:700;color:#f7e6c8;text-align:center;vertical-align:top;',
        'road-there' => self::TYPE . 'padding:7px 2px 0;font-size:13px;line-height:1.45;color:#a9bfb2;text-align:center;vertical-align:top;',
        'note' => 'padding:16px 0 0;border-top:1px solid #dde3d6;',
        'foot' => self::TYPE . 'padding:26px 24px 24px;background-color:' . self::NIGHT . ';font-size:14px;line-height:1.7;color:#c7d3c2;text-align:center;',
        'foot-name' => self::TYPE . 'padding:0 0 8px;font-size:17px;line-height:1.5;font-weight:700;color:#f7f4ea;',
        'foot-ways' => 'margin:0;padding:0;list-style:none;',
        'foot-way' => self::TYPE . 'display:inline-block;margin:0;padding:4px 9px;font-size:14px;color:#c7d3c2;',
        'foot-link' => self::TYPE . 'font-size:14px;color:#f7f4ea;text-decoration:none;',
        'foot-said' => self::TYPE . 'margin:8px 0 0;font-size:13px;line-height:1.7;color:#c7d3c2;',
        'foot-stop' => self::TYPE . 'font-size:13px;color:#f7f4ea;text-decoration:underline;',
        'foot-marks' => 'padding:12px 0 4px;',
        'foot-picture' => 'display:block;border:0;',
        'foot-mark' => 'display:inline-block;margin:0 5px;text-decoration:none;',
    ];

    /** @param string $also further classes, for the scripts of the preview */
    public static function of(string $part, string $also = ''): HtmlString
    {
        return new HtmlString('class="' . trim("lk-mail-{$part} {$also}") . '" style="' . self::style(part: $part) . '"');
    }

    public static function style(string $part): string
    {
        return strtr(self::STYLES[$part], ['{start}' => self::start(), '{end}' => self::end()]);
    }

    public static function table(string $part = 'whole', string $also = ''): HtmlString
    {
        $looks = isset(self::STYLES[$part]) ? self::of(part: $part, also: $also)->toHtml() : 'class="' . trim("lk-mail-{$part} {$also}") . '"';

        return new HtmlString('role="presentation" width="100%" border="0" cellpadding="0" cellspacing="0" ' . $looks);
    }

    public static function direction(): string
    {
        return MarketLanguage::directionOfLocale(locale: getDefaultLanguage());
    }

    public static function start(): string
    {
        return self::direction() === 'rtl' ? 'right' : 'left';
    }

    public static function end(): string
    {
        return self::direction() === 'rtl' ? 'left' : 'right';
    }
}
