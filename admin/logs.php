<?php
/**
 * 访问日志页面
 * 
 * @package LeSpiderAnalysis
 * @since 2.1.0
 */

// 防止直接访问
if (!defined('ABSPATH')) {
    exit;
}

// 处理清空日志
if (isset($_POST['lespider_delete_logs'])) {
    check_admin_referer('lespider_delete_action');
    if (!current_user_can('manage_options')) {
        wp_die('权限不足');
    }
    if (LeSpider_Database::delete_all_logs()) {
        echo '<div class="notice notice-success"><p>日志已清空</p></div>';
    }
}

// 处理清理旧数据
if (isset($_POST['lespider_cleanup_logs'])) {
    check_admin_referer('lespider_cleanup_action');
    if (!current_user_can('manage_options')) {
        wp_die('权限不足');
    }
    $deleted = LeSpider_Database::cleanup_old_data(30);
    if ($deleted > 0) {
        echo '<div class="notice notice-success"><p>已清理 ' . number_format($deleted) . ' 条30天前的旧数据</p></div>';
    } else {
        echo '<div class="notice notice-info"><p>没有需要清理的数据</p></div>';
    }
}

// 获取搜索和过滤参数
$per_page = 50;
$current_page = isset($_GET['paged']) ? max(1, intval($_GET['paged'])) : 1;
$filter_spider = isset($_GET['filter_spider']) ? sanitize_text_field($_GET['filter_spider']) : '';
$search_url = isset($_GET['search_url']) ? sanitize_text_field($_GET['search_url']) : '';
$search_ip = isset($_GET['search_ip']) ? sanitize_text_field($_GET['search_ip']) : '';

// 获取日志数据
$args = array(
    'per_page' => $per_page,
    'page' => $current_page,
    'filter_spider' => $filter_spider,
    'search_url' => $search_url,
    'search_ip' => $search_ip
);

$result = LeSpider_Database::get_logs($args);
$log_data = $result['logs'];
$total = $result['total'];
$total_pages = ceil($total / $per_page);

$spider_names = LeSpider_Detector::get_spider_names();

echo '<div class="wrap">';
echo '<h1>蜘蛛访问日志</h1>';

// 搜索和过滤表单
echo '<div class="lespider-filter-box">';
echo '<form method="get" action="" style="display: flex; gap: 10px; align-items: flex-end; flex-wrap: wrap;">';
echo '<input type="hidden" name="page" value="lespider-logs">';

// 蜘蛛类型过滤
echo '<div style="flex: 0 0 auto;">';
echo '<label style="display: block; margin-bottom: 5px; font-weight: 600;">蜘蛛类型：</label>';
echo '<select name="filter_spider" style="min-width: 120px;">';
echo '<option value="">全部</option>';
foreach ($spider_names as $key => $name) {
    $selected = ($filter_spider === $key) ? 'selected' : '';
    echo '<option value="' . esc_attr($key) . '" ' . $selected . '>' . esc_html($name) . '</option>';
}
echo '</select>';
echo '</div>';

// URL搜索
echo '<div style="flex: 0 0 auto;">';
echo '<label style="display: block; margin-bottom: 5px; font-weight: 600;">URL关键词：</label>';
echo '<input type="text" name="search_url" value="' . esc_attr($search_url) . '" placeholder="搜索URL" style="min-width: 200px;">';
echo '</div>';

// IP搜索
echo '<div style="flex: 0 0 auto;">';
echo '<label style="display: block; margin-bottom: 5px; font-weight: 600;">IP地址：</label>';
echo '<input type="text" name="search_ip" value="' . esc_attr($search_ip) . '" placeholder="搜索IP" style="min-width: 150px;">';
echo '</div>';

// 搜索按钮
echo '<div style="flex: 0 0 auto;">';
echo '<input type="submit" class="button button-primary" value="搜索/过滤">';
if (!empty($filter_spider) || !empty($search_url) || !empty($search_ip)) {
    echo ' <a href="' . esc_url(admin_url('admin.php?page=lespider-logs')) . '" class="button">清除</a>';
}
echo '</div>';

echo '</form>';
echo '</div>';

// 操作按钮区域
echo '<div style="margin-bottom: 20px;">';
echo '<form method="post" onsubmit="return confirm(\'确定要清空所有日志吗？此操作不可恢复！\')" style="display: inline-block; margin-right: 10px;">';
wp_nonce_field('lespider_delete_action');
echo '<input type="submit" name="lespider_delete_logs" class="button button-danger" value="清空所有日志">';
echo '</form>';

// 添加导出功能
echo '<form method="post" action="' . admin_url('admin-post.php') . '" style="display: inline-block; margin-right: 10px;">';
wp_nonce_field('lespider_export_action');
echo '<input type="hidden" name="action" value="lespider_export_logs">';
echo '<input type="submit" class="button" value="导出日志为CSV">';
echo '</form>';

// 添加清理旧数据功能
echo '<form method="post" onsubmit="return confirm(\'确定要清理30天前的旧数据吗？\')" style="display: inline-block; margin-right: 10px;">';
wp_nonce_field('lespider_cleanup_action');
echo '<input type="hidden" name="action" value="lespider_cleanup_old">';
echo '<input type="submit" name="lespider_cleanup_logs" class="button" value="清理30天前数据">';
echo '</form>';

echo '<span style="margin-left: 10px; color: #666;">共 ' . number_format($total) . ' 条记录</span>';
echo '</div>';

if (empty($log_data)) {
    echo '<p>暂无访问日志</p>';
} else {
    echo '<table class="wp-list-table widefat fixed striped">
        <thead><tr>
            <th style="width: 100px;">蜘蛛类型</th>
            <th>访问时间</th>
            <th>访问URL</th>
            <th style="width: 150px;">IP地址</th>
        </tr></thead>
        <tbody>';
    
    foreach ($log_data as $log) {
        $spider_name = isset($spider_names[$log['spider_type']]) ? $spider_names[$log['spider_type']] : $log['spider_type'];
        echo '<tr>
            <td><strong>' . esc_html($spider_name) . '</strong></td>
            <td>' . esc_html($log['visit_time']) . '</td>
            <td><a href="' . esc_url($log['url']) . '" target="_blank">' . esc_html(mb_substr($log['url'], 0, 60)) . '</a></td>
            <td>' . esc_html($log['ip']) . '</td>
        </tr>';
    }
    
    echo '</tbody></table>';
    
    // 分页
    if ($total_pages > 1) {
        echo '<div class="tablenav">';
        echo '<div class="tablenav-pages">';
        // 构建分页URL，保留搜索参数
        $pagination_args = array('page' => 'lespider-logs', 'paged' => $current_page - 1);
        if (!empty($filter_spider)) $pagination_args['filter_spider'] = $filter_spider;
        if (!empty($search_url)) $pagination_args['search_url'] = $search_url;
        if (!empty($search_ip)) $pagination_args['search_ip'] = $search_ip;
        
        if ($current_page > 1) {
            echo '<a class="button" href="' . esc_url(add_query_arg($pagination_args)) . '">« 上一页</a> ';
        }
        echo '<span class="displaying-num">' . number_format(($current_page - 1) * $per_page + 1) . '-' . number_format(min($current_page * $per_page, $total)) . ' / ' . number_format($total) . '</span> ';
        
        $pagination_args['paged'] = $current_page + 1;
        if ($current_page < $total_pages) {
            echo '<a class="button" href="' . esc_url(add_query_arg($pagination_args)) . '">下一页 »</a>';
        }
        echo '</div>';
        echo '</div>';
    }
}

echo '</div>';

