<?php
/**
 * 后台管理类
 * 
 * @package LeSpiderAnalysis
 * @since 2.1.0
 */

// 防止直接访问
if (!defined('ABSPATH')) {
    exit;
}

class LeSpider_Admin {
    
    /**
     * 初始化
     */
    public static function init() {
        add_action('admin_menu', array(__CLASS__, 'add_admin_menu'));
        add_action('admin_enqueue_scripts', array(__CLASS__, 'enqueue_scripts'));
        add_action('admin_post_lespider_export_logs', array(__CLASS__, 'export_logs'));
        add_action('lespider_auto_cleanup', array(__CLASS__, 'perform_auto_cleanup'));
    }
    
    /**
     * 添加后台菜单
     */
    public static function add_admin_menu() {
        add_menu_page(
            '蜘蛛分析统计',
            '蜘蛛分析',
            'manage_options',
            'lespider-analysis',
            array(__CLASS__, 'render_dashboard_page'),
            'dashicons-chart-line',
            60
        );
        
        add_submenu_page(
            'lespider-analysis',
            '统计概况',
            '统计概况',
            'manage_options',
            'lespider-analysis',
            array(__CLASS__, 'render_dashboard_page')
        );
        
        add_submenu_page(
            'lespider-analysis',
            '访问日志',
            '访问日志',
            'manage_options',
            'lespider-logs',
            array(__CLASS__, 'render_logs_page')
        );
        
        add_submenu_page(
            'lespider-analysis',
            '设置',
            '设置',
            'manage_options',
            'lespider-settings',
            array(__CLASS__, 'render_settings_page')
        );
    }
    
    /**
     * 加载管理页面样式和脚本
     * 
     * @param string $hook 当前页面hook
     */
    public static function enqueue_scripts($hook) {
        if (strpos($hook, 'lespider') === false) {
            return;
        }
        
        // 加载本地Chart.js（避免CDN依赖）
        $chart_js_path = LESPIDER_PLUGIN_DIR . 'js/chart.min.js';
        if (file_exists($chart_js_path)) {
            wp_enqueue_script(
                'chart-js',
                LESPIDER_PLUGIN_URL . 'js/chart.min.js',
                array(),
                LESPIDER_VERSION,
                true
            );
        } else {
            // 如果本地文件不存在，回退到CDN
            wp_enqueue_script(
                'chart-js',
                'https://cdn.jsdelivr.net/npm/chart.js@3.9.1/dist/chart.min.js',
                array(),
                '3.9.1',
                true
            );
        }
        
        // 加载自定义样式
        wp_add_inline_style('wp-admin', self::get_admin_styles());
    }
    
    /**
     * 获取管理页面样式
     * 
     * @return string CSS样式
     */
    private static function get_admin_styles() {
        return "
        .lespider-stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin: 20px 0;
        }
        .lespider-stat-card {
            background: #fff;
            border-radius: 8px;
            padding: 20px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
            border-left: 4px solid #2271b1;
        }
        .lespider-stat-card h3 {
            margin: 0 0 10px 0;
            font-size: 14px;
            color: #50575e;
        }
        .lespider-stat-card .stat-number {
            font-size: 32px;
            font-weight: bold;
            color: #2271b1;
            margin: 10px 0;
        }
        .lespider-stat-card .stat-label {
            color: #646970;
            font-size: 12px;
        }
        .lespider-chart-container {
            background: #fff;
            border-radius: 8px;
            padding: 20px;
            margin: 20px 0;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        .lespider-spider-legend {
            display: flex;
            flex-wrap: wrap;
            gap: 15px;
            margin-top: 15px;
        }
        .lespider-legend-item {
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .lespider-legend-color {
            width: 16px;
            height: 16px;
            border-radius: 4px;
        }
        .lespider-filter-box {
            background: #fff;
            padding: 15px;
            margin-bottom: 20px;
            border: 1px solid #ccd0d4;
            box-shadow: 0 1px 1px rgba(0,0,0,.04);
        }
        ";
    }
    
    /**
     * 渲染统计概况页面
     */
    public static function render_dashboard_page() {
        require_once LESPIDER_PLUGIN_DIR . 'admin/dashboard.php';
    }
    
    /**
     * 渲染访问日志页面
     */
    public static function render_logs_page() {
        require_once LESPIDER_PLUGIN_DIR . 'admin/logs.php';
    }
    
    /**
     * 渲染设置页面
     */
    public static function render_settings_page() {
        require_once LESPIDER_PLUGIN_DIR . 'admin/settings.php';
    }
    
    /**
     * 导出日志为CSV
     */
    public static function export_logs() {
        // 检查权限
        if (!current_user_can('manage_options')) {
            wp_die('权限不足');
        }
        
        check_admin_referer('lespider_export_action');
        
        $db = LeSpider_Database::get_db();
        if ($db === false) {
            wp_die('无法连接到数据库');
        }
        
        try {
            // 获取所有日志
            $logs = $db->query("SELECT * FROM lespider_visits ORDER BY visit_time DESC");
            
            // 设置CSV头部
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="lespider_logs_' . date('Y-m-d') . '.csv"');
            
            // 输出BOM以支持Excel中文显示
            echo "\xEF\xBB\xBF";
            
            // 打开输出流
            $output = fopen('php://output', 'w');
            
            // 写入表头
            fputcsv($output, array('ID', '蜘蛛类型', '访问时间', '访问URL', 'IP地址', '来源', 'User-Agent'), ',');
            
            // 写入数据
            $spider_names = LeSpider_Detector::get_spider_names();
            
            if ($logs) {
                while ($row = $logs->fetchArray(SQLITE3_ASSOC)) {
                    $spider_name = isset($spider_names[$row['spider_type']]) ? $spider_names[$row['spider_type']] : $row['spider_type'];
                    fputcsv($output, array(
                        $row['id'],
                        $spider_name,
                        $row['visit_time'],
                        $row['url'],
                        $row['ip'],
                        $row['referrer'],
                        $row['user_agent']
                    ), ',');
                }
            }
            
            fclose($output);
            exit;
        } catch (Exception $e) {
            error_log('LeSpider导出失败：' . $e->getMessage());
            wp_die('导出失败：' . esc_html($e->getMessage()), '导出错误', array('back_link' => true));
        }
    }
    
    /**
     * 自动清理旧数据
     */
    public static function perform_auto_cleanup() {
        $settings = get_option('lespider_settings', array());
        $retention_days = isset($settings['retention_days']) ? intval($settings['retention_days']) : 90;
        
        if ($retention_days <= 0) {
            return;
        }
        
        $deleted = LeSpider_Database::cleanup_old_data($retention_days);
        
        if ($deleted > 0) {
            error_log('LeSpider自动清理完成：删除了 ' . $deleted . ' 条超过 ' . $retention_days . ' 天的旧数据');
        }
    }
}

