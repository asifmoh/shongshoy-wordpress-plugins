<?php
/**
 * Plugin Name: Shongshoy Language Core (Site Edition)
 * Description: Language editions for Shongshoy with automatic menus, translation progress, link checks and theme integration. See site/INSTALL-BN.md.
 * Version: 4.2.1
 * Requires PHP: 8.1
 * Requires at least: 6.8
 * Author: Shongshoy
 * Text Domain: shongshoy-language-core
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */
namespace Shongshoy\Languages;
defined('ABSPATH') || exit;
const FILE = __FILE__;
const VERSION = '4.2.1';
require_once __DIR__.'/src/Store.php';
require_once __DIR__.'/src/Routes.php';
require_once __DIR__.'/src/Menus.php';
require_once __DIR__.'/src/Editorial.php';
require_once __DIR__.'/src/Reader.php';
require_once __DIR__.'/src/Links.php';
require_once __DIR__.'/src/Admin.php';
require_once __DIR__.'/src/Exchange.php';
require_once __DIR__.'/src/Translation.php';
if (is_file(__DIR__.'/site/connector.php')) require_once __DIR__.'/site/connector.php';

foreach(['add_option_slc_config','update_option_slc_config','delete_option_slc_config','switch_blog'] as $hook)
    add_action($hook,[Store::class,'refresh'],1,0);
register_activation_hook(FILE, [Store::class,'install']);
register_deactivation_hook(FILE, static function(){
    delete_option('rewrite_rules');
});
add_action('plugins_loaded', static function(){
    if (!get_option('slc_ready') || apply_filters('slc_conflict',false) || !isset(Store::languages()[Store::main()])) {
        add_action('admin_notices',static function(){
            if(current_user_can('activate_plugins')) echo '<div class="notice notice-error"><p>Shongshoy Language Core is on standby. Disable the previous language engine and reactivate this plugin.</p></div>';
        });
        return;
    }
    do_action('slc_ready');
    Routes::boot();
    Menus::boot();
    Editorial::boot();
    Reader::boot();
    Links::boot();
    Admin::boot();
    if (is_admin()) Exchange::boot();
    add_action('deleted_post',static function($id,$post){
        if(!in_array($post->post_type,['revision','attachment','nav_menu_item'],true))Store::remove('p',$id);
    },10,2);
    add_action('delete_term',static fn($id)=> Store::remove('t',$id));
}, 4);
