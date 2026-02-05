<?php
/**
 * Plugin Name: LeSpider Analysis
 * Plugin URI: https://www.lezaiyun.com/1039.html
 * Description: 功能完整的WordPress搜索引擎蜘蛛访问统计插件，支持多搜索引擎统计和可视化数据展示。公众号：<span style="color: red;">老蒋朋友圈</span>
 * Version: 2.1.0
 * Author: 老蒋和他的小伙伴
 * Author URI: https://www.lezaiyun.com
 * License: GPL2
 * Requires PHP: 7.4
 * Tested up to: 6.8
 * Text Domain: lespider-analysis
*/

// 防止直接访问文件
if (!defined('ABSPATH')) {
    exit;
}

// 定义插件基础路径
if (!defined('LESPIDER_PLUGIN_DIR')) {
    define('LESPIDER_PLUGIN_DIR', plugin_dir_path(__FILE__));
}
if (!defined('LESPIDER_PLUGIN_URL')) {
    define('LESPIDER_PLUGIN_URL', plugin_dir_url(__FILE__));
}
if (!defined('LESPIDER_VERSION')) {
    define('LESPIDER_VERSION', '2.1.0');
}

/**
 * 加载插件核心类
 */
function lespider_load_classes() {
    $includes_dir = LESPIDER_PLUGIN_DIR . 'includes/';
    
    // 加载核心类文件
    require_once $includes_dir . 'class-database.php';
    require_once $includes_dir . 'class-spider-detector.php';
    require_once $includes_dir . 'class-admin.php';
}

/**
 * 激活插件
 */
register_activation_hook(__FILE__, 'lespider_activate');
function lespider_activate() {
    error_log('LeSpider插件激活开始，检查SQLite3扩展...');
    
    // 检查SQLite3扩展
    if (!class_exists('SQLite3')) {
        error_log('LeSpider插件激活失败：未找到SQLite3扩展');
        deactivate_plugins(plugin_basename(__FILE__));
        wp_die(
            'LeSpider Analysis 插件需要SQLite3扩展支持。请启用PHP的SQLite3扩展后再激活插件。',
               '插件激活失败', 
            array('back_link' => true)
        );
    }
    
    // 加载类文件
    lespider_load_classes();
    
    // 初始化数据库
    if (!LeSpider_Database::init_database()) {
        error_log('LeSpider插件数据库初始化失败');
        deactivate_plugins(plugin_basename(__FILE__));
        wp_die(
            'LeSpider Analysis 数据库初始化失败，请检查WordPress配置。',
               '插件激活失败', 
            array('back_link' => true)
        );
    }

    // 初始化默认设置
    $default_settings = array(
        'baidu' => 1,
        'google' => 1,
        'sogou' => 1,
        'bing' => 1,
        'yisou' => 1,
        'toutiao' => 1,
        '360' => 1,
        'yandex' => 1,
        'retention_days' => 90, // 默认保留90天数据
        'auto_cleanup' => 0 // 默认不自动清理
    );
    
    // 如果设置不存在，则创建默认设置
    if (get_option('lespider_settings') === false) {
    update_option('lespider_settings', $default_settings);
    }
    
    error_log('LeSpider插件激活完成');
}

/**
 * 停用插件
 */
register_deactivation_hook(__FILE__, 'lespider_deactivate');
function lespider_deactivate() {
    // 清理定时任务
    wp_clear_scheduled_hook('lespider_auto_cleanup');
    error_log('LeSpider插件已停用');
}

/**
 * 卸载插件
 */
register_uninstall_hook(__FILE__, 'lespider_uninstall');
function lespider_uninstall() {
    // 加载类文件
    lespider_load_classes();
    
    // 删除数据库文件
    $db_file = LeSpider_Database::get_db_path();
    if ($db_file && file_exists($db_file)) {
        @unlink($db_file);
    }
    
    // 删除插件设置
    delete_option('lespider_settings');
    
    // 清理定时任务
    wp_clear_scheduled_hook('lespider_auto_cleanup');
    
    error_log('LeSpider插件已卸载，数据已清理');
}

/**
 * 初始化插件
 */
function lespider_init() {
    // 加载核心类
    lespider_load_classes();
    
    // 初始化后台管理
    LeSpider_Admin::init();
    
    // 加载蜘蛛检测（仅在前端）
    if (!is_admin()) {
        add_action('init', array('LeSpider_Detector', 'track_spider'));
    }
}

// 初始化插件
add_action('plugins_loaded', 'lespider_init');
