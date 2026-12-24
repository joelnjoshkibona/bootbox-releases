<?php

namespace App\Modules\Kernel\Organizations\Organizations;

/**
 * an organization's accent is a preset or any `#rrggbb`. One input gives every token in both themes, and
 * contrast is enforced by darkening, never by refusing. The same derivation as the web's accentCore.ts; both must
 * reproduce the kit's accent vectors (tests/fixtures) exactly, so what is stored is what every client paints.
 */
class AccentTokens
{
    /** The six preset accents: primary light/dark, the dark-theme foreground where it differs, the curtain pairs. */
    public const PRESETS = [
        'teal' => ['l' => '174 72% 26%', 'd' => '170 62% 46%', 'cl' => '170 62% 46%', 'clfg' => '174 80% 8%', 'cd' => '166 58% 13%', 'cdfg' => '166 40% 92%'],
        'blue' => ['l' => '221 83% 45%', 'd' => '217 91% 64%', 'dfg' => '222 47% 8%', 'cl' => '217 91% 64%', 'clfg' => '221 80% 8%', 'cd' => '217 58% 13%', 'cdfg' => '217 40% 92%'],
        'violet' => ['l' => '262 62% 50%', 'd' => '262 80% 72%', 'cl' => '262 80% 72%', 'clfg' => '262 80% 8%', 'cd' => '262 58% 13%', 'cdfg' => '262 40% 92%'],
        'rose' => ['l' => '346 72% 44%', 'd' => '346 80% 66%', 'cl' => '346 80% 66%', 'clfg' => '346 80% 8%', 'cd' => '346 58% 13%', 'cdfg' => '346 40% 92%'],
        'amber' => ['l' => '28 90% 36%', 'd' => '38 92% 56%', 'cl' => '38 92% 56%', 'clfg' => '28 80% 8%', 'cd' => '38 58% 13%', 'cdfg' => '38 40% 92%'],
        'slate' => ['l' => '215 25% 27%', 'd' => '215 20% 72%', 'cl' => '215 20% 72%', 'clfg' => '215 80% 8%', 'cd' => '215 25% 15%', 'cdfg' => '215 20% 92%'],
    ];

    /** Button text, primary against the page, curtain text. */
    public const MIN = ['text' => 4.5, 'ui' => 3.0, 'curtain' => 6.0];

    private const PAGE = ['light' => [0, 0, 100], 'dark' => [240, 10, 3.9]];

    private const INK = ['light' => [0, 0, 98], 'dark' => [240, 10, 4]];

    public static function isHex(mixed $value): bool
    {
        return is_string($value) && preg_match('/^#[0-9a-f]{6}$/i', $value) === 1;
    }

    /** A preset key or a `#rrggbb`: the only values an organization's accent may hold. */
    public static function isAccent(mixed $value): bool
    {
        return (is_string($value) && array_key_exists($value, self::PRESETS)) || self::isHex($value);
    }

    /** What is stored for a picked value: a preset key as given, a color in lower case. */
    public static function normalize(string $value): string
    {
        return self::isHex($value) ? strtolower($value) : $value;
    }

    /**
     * Every token for a preset key or a `#rrggbb` (null for anything else):
     * value, preset, l, lfg, d, dfg, cl, clfg, cd, cdfg, adjusted ({from, to} when the light primary was darkened).
     */
    public static function derive(?string $value): ?array
    {
        if ($value === null) {
            return null;
        }
        if (array_key_exists($value, self::PRESETS)) {
            $a = self::PRESETS[$value];

            return ['value' => $value, 'preset' => true, 'l' => $a['l'], 'lfg' => self::str(self::INK['light']), 'd' => $a['d'], 'dfg' => $a['dfg'] ?? self::str(self::INK['dark']),
                'cl' => $a['cl'], 'clfg' => $a['clfg'], 'cd' => $a['cd'], 'cdfg' => $a['cdfg'], 'adjusted' => null];
        }
        $base = self::isHex($value) ? self::hexToHsl($value) : null;
        if ($base === null) {
            return null;
        }
        [$h0, $s0, $l0] = $base;
        $h = self::round($h0);
        $s = self::round($s0);
        $sd = min($s, 85);
        $sc = min($s, 58);
        $r = fn (float $x): float => self::round($x * 10) / 10;
        $c = fn (array $a, array $b): float => self::contrast(array_map($r, $a), $b);

        $l = $r(min($l0, 60));
        while ($l > 4 && $c([$h, $s, $l], self::INK['light']) < self::MIN['text']) {
            $l = $r($l - 0.5);
        }
        $d = $r(min(max($l0 + 20, 46), 80));
        while ($d < 96 && $c([$h, $sd, $d], self::INK['dark']) < self::MIN['text']) {
            $d = $r($d + 0.5);
        }
        $cl = $d;
        $clfg = [$h, min(80, $s), 8];
        while ($cl < 97 && $c([$h, $sd, $cl], $clfg) < self::MIN['curtain']) {
            $cl = $r($cl + 0.5);
        }
        $cd = 13;
        $cdfg = [$h, min(40, $s), 92];
        while ($cd > 3 && $c([$h, $sc, $cd], $cdfg) < self::MIN['curtain']) {
            $cd = $r($cd - 0.5);
        }

        $lower = strtolower($value);
        $light = self::str([$h, $s, $l]);

        return [
            'value' => $lower,
            'preset' => false,
            'l' => $light,
            'lfg' => self::str(self::INK['light']),
            'd' => self::str([$h, $sd, $d]),
            'dfg' => self::str(self::INK['dark']),
            'cl' => self::str([$h, $sd, $cl]),
            'clfg' => self::str($clfg),
            'cd' => self::str([$h, $sc, $cd]),
            'cdfg' => self::str($cdfg),
            'adjusted' => abs($l - $l0) > 0.5 ? ['from' => $lower, 'to' => self::hslToHex($light)] : null,
        ];
    }

    /** The six rules (three per theme) for derived tokens: [{theme, what, ratio, min, pass}]. */
    public static function checks(array $t): array
    {
        $c = fn ($a, $b): float => self::round(self::contrast($a, $b) * 10) / 10;
        $rows = [
            ['theme' => 'light', 'what' => 'text', 'ratio' => $c($t['lfg'], $t['l']), 'min' => self::MIN['text']],
            ['theme' => 'light', 'what' => 'ui', 'ratio' => $c($t['l'], self::PAGE['light']), 'min' => self::MIN['ui']],
            ['theme' => 'light', 'what' => 'curtain', 'ratio' => $c($t['clfg'], $t['cl']), 'min' => self::MIN['curtain']],
            ['theme' => 'dark', 'what' => 'text', 'ratio' => $c($t['dfg'], $t['d']), 'min' => self::MIN['text']],
            ['theme' => 'dark', 'what' => 'ui', 'ratio' => $c($t['d'], self::PAGE['dark']), 'min' => self::MIN['ui']],
            ['theme' => 'dark', 'what' => 'curtain', 'ratio' => $c($t['cdfg'], $t['cd']), 'min' => self::MIN['curtain']],
        ];

        return array_map(fn ($x) => $x + ['pass' => $x['ratio'] >= $x['min']], $rows);
    }

    /** WCAG contrast of two HSL colors, as [h, s, l] or `h s% l%`. */
    public static function contrast(array|string $a, array|string $b): float
    {
        $x = self::lum(is_string($a) ? self::parse($a) : $a);
        $y = self::lum(is_string($b) ? self::parse($b) : $b);

        return (max($x, $y) + 0.05) / (min($x, $y) + 0.05);
    }

    /** `#rrggbb` → [h, s, l], or null. */
    public static function hexToHsl(string $hex): ?array
    {
        if (preg_match('/^#?([0-9a-f]{6})$/i', trim($hex), $m) !== 1) {
            return null;
        }
        [$r, $g, $b] = array_map(fn (int $i) => hexdec(substr($m[1], $i, 2)) / 255, [0, 2, 4]);
        $mx = max($r, $g, $b);
        $mn = min($r, $g, $b);
        $l = ($mx + $mn) / 2;
        $d = $mx - $mn;
        if ($d == 0) {
            return [0, 0, $l * 100];
        }
        $s = $d / (1 - abs(2 * $l - 1));
        $h = $mx == $r ? fmod(($g - $b) / $d, 6) : ($mx == $g ? ($b - $r) / $d + 2 : ($r - $g) / $d + 4);

        return [fmod($h * 60 + 360, 360), $s * 100, $l * 100];
    }

    /** [h, s, l] or `h s% l%` → `#rrggbb`. */
    public static function hslToHex(array|string $c): string
    {
        return '#'.implode('', array_map(fn (float $v) => str_pad(dechex((int) self::round($v * 255)), 2, '0', STR_PAD_LEFT), self::rgb(is_string($c) ? self::parse($c) : $c)));
    }

    /** JavaScript's Math.round: halves go up (towards +∞), so both ports agree on every value. */
    private static function round(float $x): float
    {
        return floor($x + 0.5);
    }

    private static function parse(string $t): array
    {
        return array_map('floatval', preg_split('/\s+/', trim($t)));
    }

    /** `h s% l%` the way JavaScript prints it: whole hue and saturation, lightness to one decimal (no trailing .0). */
    private static function str(array $c): string
    {
        $l = self::round($c[2] * 10) / 10;
        $text = rtrim(rtrim(sprintf('%.1f', $l), '0'), '.');

        return sprintf('%d %d%% %s%%', self::round($c[0]), self::round($c[1]), $text);
    }

    private static function rgb(array $c): array
    {
        [$h, $s, $l] = [(float) $c[0], $c[1] / 100, $c[2] / 100];
        $k = fn (float $n): float => fmod($n + $h / 30, 12);
        $a = $s * min($l, 1 - $l);

        return array_map(fn (int $n) => $l - $a * max(-1, min($k($n) - 3, 9 - $k($n), 1)), [0, 8, 4]);
    }

    private static function lum(array $c): float
    {
        $w = [0.2126, 0.7152, 0.0722];
        $total = 0.0;
        foreach (self::rgb($c) as $i => $v) {
            $total += $w[$i] * ($v <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4);
        }

        return $total;
    }
}
