<?php

declare(strict_types=1);

namespace PageRender\Tests\Integration\Theme;

use PageRender\Theme\Theme;

/**
 * sRGB values of the colour names a theme uses in its utilities ("indigo-600", "gray-dark") and WCAG 2 contrast.
 *
 * Colours: a name ("red-700", "white"), a name with an opacity modifier ("red-400/10", "white/[0.03]", drawn over the
 * surface it is composited on, white by default), or "#rrggbb".
 */
final readonly class ColorPalette
{
    /**
     * @param array<string, string> $colors name => "#rrggbb"
     */
    private function __construct(private array $colors)
    {
    }

    /**
     * Theme "tailadmin": the TailAdmin v2 tokens of themes/tailadmin/tokens.css (hex values).
     */
    public static function tailAdmin(): self
    {
        $css = (string) file_get_contents(Theme::bundleDir().'/themes/tailadmin/tokens.css');
        preg_match_all('/--color-([a-z0-9-]+):\s*(#[0-9a-f]{6})\s*;/i', $css, $matches, \PREG_SET_ORDER);
        $colors = ['white' => '#ffffff', 'black' => '#000000'];
        foreach ($matches as $match) {
            $colors[$match[1]] = strtolower($match[2]);
        }

        return new self($colors);
    }

    /**
     * Theme "tailwind": the stock palette of the installed Tailwind CSS v4 (OKLCH values of node_modules/tailwindcss/
     * theme.css, converted to sRGB and clipped to its gamut like browsers on sRGB screens), or null without npm install.
     */
    public static function tailwind(): ?self
    {
        $file = self::tailwindThemeFile();
        if (!is_file($file)) {
            return null;
        }
        $css = (string) file_get_contents($file);
        preg_match_all('/--color-([a-z]+-\d+):\s*oklch\(\s*([\d.]+)%\s+([\d.]+)\s+([\d.]+)\s*\)\s*;/', $css, $matches, \PREG_SET_ORDER);
        $colors = ['white' => '#ffffff', 'black' => '#000000'];
        foreach ($matches as $match) {
            $colors[$match[1]] = self::oklchToHex((float) $match[2] / 100, (float) $match[3], (float) $match[4]);
        }

        return new self($colors);
    }

    public static function tailwindThemeFile(): string
    {
        return Theme::bundleDir().'/node_modules/tailwindcss/theme.css';
    }

    public function has(string $name): bool
    {
        return isset($this->colors[$name]);
    }

    /**
     * "#rrggbb" of a colour; a translucent one is drawn over white.
     */
    public function hex(string $color): string
    {
        if (str_starts_with($color, '#')) {
            return strtolower($color);
        }
        if (str_contains($color, '/')) {
            return $this->composite($color, 'white');
        }
        if (!isset($this->colors[$color])) {
            throw new \InvalidArgumentException('Unknown colour '.$color.'.');
        }

        return $this->colors[$color];
    }

    /**
     * "#rrggbb" of a colour drawn over a surface ("emerald-400/10" over "gray-900"; an opaque colour hides it).
     */
    public function composite(string $color, string $surface): string
    {
        $alpha = 1.0;
        if (1 === preg_match('~^(.+)/(\d+|\[\d*\.\d+\])$~', $color, $match)) {
            $color = $match[1];
            $alpha = str_starts_with($match[2], '[') ? (float) trim($match[2], '[]') : (int) $match[2] / 100;
        }
        $front = self::rgb($this->hex($color));
        $back = self::rgb($this->hex($surface));

        return \sprintf('#%02x%02x%02x', ...array_map(static fn (int $f, int $b): int => (int) round($alpha * $f + (1 - $alpha) * $b), $front, $back));
    }

    /**
     * WCAG 2 contrast ratio of two colours (a translucent foreground is drawn over the background).
     */
    public function contrast(string $foreground, string $background): float
    {
        $back = $this->hex($background);
        $a = self::luminance($this->composite($foreground, $back));
        $b = self::luminance($back);

        return (max($a, $b) + 0.05) / (min($a, $b) + 0.05);
    }

    /**
     * OKLCH (lightness 0..1, chroma, hue in degrees) to "#rrggbb" (https://bottosson.github.io/posts/oklab/).
     */
    public static function oklchToHex(float $lightness, float $chroma, float $hue): string
    {
        $a = $chroma * cos(deg2rad($hue));
        $b = $chroma * sin(deg2rad($hue));
        $l = ($lightness + 0.3963377774 * $a + 0.2158037573 * $b) ** 3;
        $m = ($lightness - 0.1055613458 * $a - 0.0638541728 * $b) ** 3;
        $s = ($lightness - 0.0894841775 * $a - 1.2914855480 * $b) ** 3;
        $linear = [
            4.0767416621 * $l - 3.3077115913 * $m + 0.2309699292 * $s,
            -1.2684380046 * $l + 2.6097574011 * $m - 0.3413193965 * $s,
            -0.0041960863 * $l - 0.7034186147 * $m + 1.7076147010 * $s,
        ];
        $channels = array_map(static function (float $value): int {
            $value = min(1.0, max(0.0, $value));
            $encoded = $value <= 0.0031308 ? 12.92 * $value : 1.055 * $value ** (1 / 2.4) - 0.055;

            return (int) round($encoded * 255);
        }, $linear);

        return \sprintf('#%02x%02x%02x', ...$channels);
    }

    /**
     * @return array{int, int, int}
     */
    private static function rgb(string $hex): array
    {
        return [(int) hexdec(substr($hex, 1, 2)), (int) hexdec(substr($hex, 3, 2)), (int) hexdec(substr($hex, 5, 2))];
    }

    private static function luminance(string $hex): float
    {
        $channel = static function (int $value): float {
            $c = $value / 255;

            return $c <= 0.04045 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        };
        [$r, $g, $b] = self::rgb($hex);

        return 0.2126 * $channel($r) + 0.7152 * $channel($g) + 0.0722 * $channel($b);
    }
}
