<?php
declare(strict_types=1);

namespace Pixora;

final class AdminTheme
{
    public const DEFAULT = 'ink';
    public const SIDEBAR_DEFAULT = 'floating';
    public const SIDEBAR_COLOR_DEFAULT = 'glass';

    private const SIDEBAR_STYLES = [
        'floating' => [
            'label' => '圆角悬浮',
            'description' => '侧栏以圆角卡片悬浮在左侧，保留边缘留白与柔和阴影。',
        ],
        'flush' => [
            'label' => '直角贴边',
            'description' => '侧栏贴紧页面边缘，保持紧凑的直角布局。',
        ],
    ];

    private const SIDEBAR_COLORS = [
        'glass' => [
            'label' => '毛玻璃白',
            'description' => '半透明磨砂白底，深色文字与柔和透光效果。',
            'preview' => ['from' => '#ffffff', 'to' => '#d5e2f7'],
        ],
        'auto' => [
            'label' => '跟随主题',
            'description' => '使用当前后台主题自带的侧栏配色。',
            'preview' => ['from' => '#4d6dff', 'to' => '#1b2940'],
        ],
        'indigo' => [
            'label' => '靛蓝',
            'description' => '深海军蓝与钴蓝渐变，经典冷调。',
            'preview' => ['from' => '#4d6dff', 'to' => '#1b2940'],
        ],
        'ocean' => [
            'label' => '海蓝',
            'description' => '深海蓝与天青色的清爽组合。',
            'preview' => ['from' => '#2aa4e8', 'to' => '#102a3c'],
        ],
        'teal' => [
            'label' => '松石',
            'description' => '深青绿底色与松石色高光。',
            'preview' => ['from' => '#2dd4bf', 'to' => '#0f2b2b'],
        ],
        'forest' => [
            'label' => '松林',
            'description' => '深林绿与柔和草绿渐变。',
            'preview' => ['from' => '#4ade80', 'to' => '#132b1e'],
        ],
        'plum' => [
            'label' => '暮紫',
            'description' => '深紫灰与柔雾紫的安静氛围。',
            'preview' => ['from' => '#b18cff', 'to' => '#261b3d'],
        ],
        'rose' => [
            'label' => '绯红',
            'description' => '深酒红底色与玫瑰色高光。',
            'preview' => ['from' => '#fb7185', 'to' => '#331b2a'],
        ],
        'amber' => [
            'label' => '琥珀',
            'description' => '暖棕底色与琥珀橙光感。',
            'preview' => ['from' => '#f59e0b', 'to' => '#2e2318'],
        ],
        'graphite' => [
            'label' => '石墨',
            'description' => '中性蓝灰与石墨色，低调耐看。',
            'preview' => ['from' => '#94a3b8', 'to' => '#232a36'],
        ],
    ];

    /**
     * 后台主题元数据。颜色仅用于设置页的主题预览缩略图，
     * 实际界面颜色由 public/assets/app.css 中对应的 data-admin-theme 规则提供。
     */
    private const THEMES = [
        'ink' => [
            'label' => '印样白',
            'description' => '冷调纸张、钴蓝主色与琥珀标记，明亮清爽。',
            'mode' => 'light',
            'browser_color' => '#1b2940',
            'preview' => [
                'bg' => '#edf1f6',
                'panel' => '#ffffff',
                'sidebar' => '#1b2940',
                'accent' => '#2f55e8',
            ],
        ],
        'midnight' => [
            'label' => '夜航蓝',
            'description' => '深蓝灰渐变与柔和蓝光，适合夜间使用。',
            'mode' => 'dark',
            'browser_color' => '#141f34',
            'preview' => [
                'bg' => '#0f1728',
                'panel' => '#162238',
                'sidebar' => '#141f34',
                'accent' => '#5c7cfa',
            ],
        ],
        'forest' => [
            'label' => '松石绿',
            'description' => '深青绿暗房与松石色强调，低饱和不刺眼。',
            'mode' => 'dark',
            'browser_color' => '#102520',
            'preview' => [
                'bg' => '#0e1b19',
                'panel' => '#152823',
                'sidebar' => '#102520',
                'accent' => '#35c29a',
            ],
        ],
        'dusk' => [
            'label' => '暮光紫',
            'description' => '深紫灰底色与柔雾紫强调，安静有层次。',
            'mode' => 'dark',
            'browser_color' => '#241a38',
            'preview' => [
                'bg' => '#1b1528',
                'panel' => '#261d38',
                'sidebar' => '#241a38',
                'accent' => '#b18cff',
            ],
        ],
    ];

    public static function current(): string
    {
        $value = (string) setting('admin_theme', self::DEFAULT);
        return self::exists($value) ? $value : self::DEFAULT;
    }

    public static function exists(string $id): bool
    {
        return isset(self::THEMES[$id]);
    }

    public static function meta(string $id = self::DEFAULT): array
    {
        return self::THEMES[$id] ?? self::THEMES[self::DEFAULT];
    }

    public static function label(string $id): string
    {
        return (string) (self::meta($id)['label'] ?? self::DEFAULT);
    }

    public static function all(): array
    {
        $themes = [];
        foreach (self::THEMES as $id => $meta) {
            $themes[$id] = $meta;
        }
        return $themes;
    }

    public static function sidebarStyle(): string
    {
        $value = (string) setting('admin_sidebar_style', self::SIDEBAR_DEFAULT);
        return self::sidebarStyleExists($value) ? $value : self::SIDEBAR_DEFAULT;
    }

    public static function sidebarStyleExists(string $id): bool
    {
        return isset(self::SIDEBAR_STYLES[$id]);
    }

    public static function sidebarStyleLabel(string $id): string
    {
        return (string) (self::SIDEBAR_STYLES[$id]['label'] ?? self::SIDEBAR_STYLES[self::SIDEBAR_DEFAULT]['label']);
    }

    public static function sidebarStyles(): array
    {
        $styles = [];
        foreach (self::SIDEBAR_STYLES as $id => $meta) {
            $styles[$id] = $meta;
        }
        return $styles;
    }

    public static function sidebarColor(): string
    {
        $value = (string) setting('admin_sidebar_color', self::SIDEBAR_COLOR_DEFAULT);
        return self::sidebarColorExists($value) ? $value : self::SIDEBAR_COLOR_DEFAULT;
    }

    public static function sidebarColorExists(string $id): bool
    {
        return isset(self::SIDEBAR_COLORS[$id]);
    }

    public static function sidebarColorLabel(string $id): string
    {
        return (string) (self::SIDEBAR_COLORS[$id]['label'] ?? self::SIDEBAR_COLORS[self::SIDEBAR_COLOR_DEFAULT]['label']);
    }

    public static function sidebarColors(): array
    {
        $colors = [];
        foreach (self::SIDEBAR_COLORS as $id => $meta) {
            $colors[$id] = $meta;
        }
        return $colors;
    }
}
