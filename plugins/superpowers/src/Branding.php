<?php

declare(strict_types=1);

namespace GlpiPlugin\Superpowers;

use Config;
use InvalidArgumentException;
use RuntimeException;

final class Branding
{
    public const COLORS = ['menu', 'text', 'primary', 'accent', 'background'];
    public const SHAPES = ['rectangle', 'rounded', 'circle'];

    // Adaptations for GLPI's five editable roles, in COLORS order after the label.
    private const PRESETS = [
        'light' => [
            'sp-github' => ['GitHub Light', '#24292f', '#ffffff', '#1f883d', '#fd8c73', '#f6f8fa'],
            'sp-solarized' => ['Solarized Light', '#073642', '#fdf6e3', '#268bd2', '#b58900', '#fdf6e3'],
            'sp-nord' => ['Nord Snow', '#3b4252', '#eceff4', '#5e81ac', '#88c0d0', '#eceff4'],
            'sp-catppuccin' => ['Catppuccin Latte', '#4c4f69', '#eff1f5', '#8839ef', '#f2cdcd', '#eff1f5'],
            'sp-gruvbox' => ['Gruvbox Light', '#504945', '#fbf1c7', '#af3a03', '#fabd2f', '#fbf1c7'],
            'sp-one' => ['One Light', '#383a42', '#fafafa', '#4078f2', '#e5c07b', '#fafafa'],
            'sp-rose' => ['Rosé Pine Dawn', '#575279', '#faf4ed', '#b4637a', '#f6c177', '#faf4ed'],
            'sp-tokyo' => ['Tokyo Day', '#3760bf', '#ffffff', '#9854f1', '#b4f9f8', '#e1e2e7'],
            'sp-material' => ['Material Light', '#37474f', '#ffffff', '#00796b', '#64ffda', '#fafafa'],
            'sp-everforest' => ['Everforest Light', '#475258', '#fdf6e3', '#79740e', '#a7c080', '#fdf6e3'],
        ],
        'dark' => [
            'sp-github' => ['GitHub Dark', '#161b22', '#e6edf3', '#3fb950', '#58a6ff', '#0d1117'],
            'sp-solarized' => ['Solarized Dark', '#002b36', '#eee8d5', '#2aa198', '#b58900', '#073642'],
            'sp-nord' => ['Nord', '#242933', '#eceff4', '#88c0d0', '#a3be8c', '#2e3440'],
            'sp-catppuccin' => ['Catppuccin Mocha', '#11111b', '#cdd6f4', '#cba6f7', '#f5c2e7', '#1e1e2e'],
            'sp-gruvbox' => ['Gruvbox Dark', '#1d2021', '#ebdbb2', '#fabd2f', '#fe8019', '#282828'],
            'sp-one' => ['One Dark', '#21252b', '#abb2bf', '#61afef', '#98c379', '#282c34'],
            'sp-rose' => ['Rosé Pine', '#191724', '#e0def4', '#ebbcba', '#c4a7e7', '#1f1d2e'],
            'sp-tokyo' => ['Tokyo Night', '#16161e', '#c0caf5', '#7aa2f7', '#bb9af7', '#1a1b26'],
            'sp-material' => ['Material Dark', '#263238', '#eeffff', '#80cbc4', '#ffcb6b', '#1e272c'],
            'sp-everforest' => ['Everforest Dark', '#232a2e', '#d3c6aa', '#a7c080', '#e69875', '#2d353b'],
            'sp-dracula' => ['Dracula', '#282a36', '#f8f8f2', '#bd93f9', '#ff79c6', '#21222c'],
            'sp-monokai' => ['Monokai', '#1e1f1c', '#f8f8f2', '#a6e22e', '#f92672', '#272822'],
            'sp-synthwave' => ['SynthWave ’84', '#241b2f', '#f9f8f2', '#ff7edb', '#36f9f6', '#2a2139'],
        ],
    ];

    public static function preset(string $mode, string $key): ?array
    {
        $row = self::PRESETS[$mode][$key] ?? null;
        return $row ? array_combine(self::COLORS, array_slice($row, 1)) : null;
    }

    // Resolve only for display. Keep the chosen key and the user's own colors separate in storage.
    public static function appearance(): array
    {
        $data = self::read();
        foreach (array_keys(self::PRESETS) as $mode) {
            $colors = self::preset($mode, $data[$mode] ?? '');
            if ($colors !== null) {
                $data[$mode] = 'custom';
                $data[$mode . '_colors'] = $colors;
            }
        }
        return $data;
    }

    public static function read(?array $config = null): array
    {
        $config ??= Config::getConfigurationValues(Modules::CONTEXT, ['branding']);
        $data = json_decode($config['branding'] ?? '[]', true);
        return is_array($data) ? $data : [];
    }

    public static function palettes(): array
    {
        // Core palettes are bundled on every page. Custom themes have their own stylesheets.
        $palettes = ['light' => [], 'dark' => []];
        foreach (\Glpi\UI\ThemeManager::getInstance()->getCoreThemes() as $theme) {
            $palettes[$theme->isDarkTheme() ? 'dark' : 'light'][$theme->getKey()] = $theme->getName();
        }
        foreach (self::PRESETS as $mode => $themes) {
            foreach ($themes as $key => $row) {
                $palettes[$mode][$key] = $row[0];
            }
        }
        return $palettes;
    }

    public static function save(array $input): void
    {
        $data = [];
        if (($input['reset_branding'] ?? '') !== '1') {
            $shape = $input['shape'] ?? '';
            if (!in_array($shape, self::SHAPES, true)) {
                throw new InvalidArgumentException('branding');
            }
            $data['shape'] = $shape;
            $previous = self::read();
            foreach (['light', 'dark'] as $mode) {
                $palette = $input[$mode] ?? null;
                if (!is_string($palette) || (!in_array($palette, ['default', 'custom'], true)
                    && !isset(self::palettes()[$mode][$palette]))) {
                    throw new InvalidArgumentException('branding');
                }
                $data[$mode] = $palette;
                if ($palette !== 'custom') {
                    if (isset($previous[$mode . '_colors'])) {
                        $data[$mode . '_colors'] = $previous[$mode . '_colors'];
                    }
                    continue;
                }
                foreach (self::COLORS as $key) {
                    $color = $input[$mode . '_colors'][$key] ?? null;
                    if (!is_string($color) || !preg_match('/^#[a-fA-F0-9]{6}$/D', $color)) {
                        throw new InvalidArgumentException('branding');
                    }
                    $data[$mode . '_colors'][$key] = $color;
                }
            }
            $data['image'] = match ($input['logo_action'] ?? '') {
                'keep' => $previous['image'] ?? '',
                'remove' => '',
                'replace' => self::image($input['logo_png'] ?? null),
                default => throw new InvalidArgumentException('image'),
            };
        }
        $json = json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        Config::setConfigurationValues(Modules::CONTEXT, ['branding' => $json]);
        if (self::read() !== $data) {
            throw new RuntimeException('Branding not saved');
        }
    }

    // Only the small, re-encoded PNG is public. Do not retain uploads or their metadata.
    private static function image(mixed $value): string
    {
        $bytes = is_string($value) && strlen($value) <= 60000 ? base64_decode($value, true) : false;
        $info = $bytes ? @getimagesizefromstring($bytes) : false;
        if (!$info || $info[2] !== IMAGETYPE_PNG || $info[0] > 512 || $info[1] > 256
            || !function_exists('imagecreatefromstring') || !($image = @imagecreatefromstring($bytes))) {
            throw new InvalidArgumentException('image');
        }
        imagesavealpha($image, true);
        ob_start();
        try {
            $png = imagepng($image, null, 9) ? ob_get_contents() : false;
        } finally {
            ob_end_clean();
        }
        if (!$png || strlen($png) > 45000) {
            throw new InvalidArgumentException('image');
        }
        return base64_encode($png);
    }

    public static function register(): void
    {
        global $PLUGIN_HOOKS;
        $data = self::appearance();
        if (!$data && ($_GET['tab'] ?? '') !== 'branding') {
            return;
        }
        foreach (['', '_anonymous_page'] as $suffix) {
            $PLUGIN_HOOKS['add_header_tag' . $suffix]['superpowers'][] = [
                'tag' => 'meta',
                'properties' => ['name' => 'sp-branding', 'content' => json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES)],
            ];
            $PLUGIN_HOOKS['add_css' . $suffix]['superpowers'][] = 'css/branding.css';
            $PLUGIN_HOOKS['add_javascript' . $suffix]['superpowers'][] = 'js/branding.js';
        }
    }
}
