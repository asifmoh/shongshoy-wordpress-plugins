<?php
namespace Shongshoy\Languages;
defined('ABSPATH') || exit;

/**
 * Resolve classic menu locations for a request without changing the theme's saved
 * locations. Imported 4.0.0 records with no primary override opt into discovery.
 */
final class Menus {
    private static ?array $catalog = null;
    private static array $resolved = [];
    private static bool $loading = false;

    public static function boot(): void {
        foreach (['switch_blog','wp_update_nav_menu','wp_delete_nav_menu','slc_config_updated',
                  'update_option_slc_config','wp_update_nav_menu_item'] as $hook) {
            add_action($hook,[self::class,'reset'],20,0);
        }
        if (Routes::frontend()) {
            add_filter('theme_mod_nav_menu_locations',[self::class,'locations'],80);
        }
    }

    public static function reset(): void {
        self::$catalog = null;
        self::$resolved = [];
    }

    public static function catalog(): array {
        if (self::$catalog !== null) return self::$catalog;
        if (self::$loading) return [];
        self::$loading = true;
        try {
            $menus = wp_get_nav_menus(['update_term_meta_cache'=>false]);
            if (is_wp_error($menus)) return [];
            $index = [];
            foreach ($menus as $menu) {
                if ($menu instanceof \WP_Term) $index[(int)$menu->term_id] = $menu;
            }
            return self::$catalog = $index;
        } finally {
            self::$loading = false;
        }
    }

    public static function automatic(string $code, array $lang): bool {
        return $code !== Store::main() && empty($lang['menus']['primary'])
            && ($lang['primary_mode'] ?? 'auto') === 'auto';
    }

    /** Deliberately skip ambiguous names, empty menus and secondary locations. */
    public static function discover(string $code, array $lang): array {
        if (isset(self::$resolved[$code])) return self::$resolved[$code];
        $english = ['bn'=>'bengali','en'=>'english','hi'=>'hindi','de'=>'german',
            'ar'=>'arabic','fr'=>'french','es'=>'spanish','ur'=>'urdu','fa'=>'persian'];
        $names = [$code, $lang['name'], str_replace('_','-',$lang['locale']), $english[$code]??''];
        $aliases = [];
        foreach (array_unique(array_filter($names)) as $name) {
            $token = sanitize_title($name);
            if ($token === '') continue;
            foreach (['%s-menu','menu-%s','primary-%s','%s-primary','main-menu-%s','%s-main-menu','primary-menu-%s','%s-primary-menu'] as $pattern) {
                $aliases[sprintf($pattern,$token)] = true;
            }
        }
        $matches = [];
        foreach (self::catalog() as $id=>$item) {
            if ((int)$item->count < 1) continue;
            if (isset($aliases[$item->slug]) || isset($aliases[sanitize_title($item->name)])) {
                $matches[$id] = $item->name;
            }
        }
        return self::$resolved[$code] = $matches;
    }

    public static function locations($locations): array {
        $locations = (array)$locations;
        if (self::$loading || !Routes::frontend() || !did_action('init')) return $locations;
        $code = Routes::current();
        $lang = Store::languages()[$code] ?? null;
        if (!$lang) return $locations;
        foreach (array_filter($lang['menus']??[]) as $slot=>$id) {
            if (isset(self::catalog()[(int)$id])) $locations[$slot] = (int)$id;
        }
        if (self::automatic($code,$lang)) {
            $matches = self::discover($code,$lang);
            if (count($matches) === 1) $locations['primary'] = array_key_first($matches);
        }
        return $locations;
    }
}
