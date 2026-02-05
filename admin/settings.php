<?php
/**
 * 设置页面
 * 
 * @package LeSpiderAnalysis
 * @since 2.1.0
 */

// 防止直接访问
if (!defined('ABSPATH')) {
    exit;
}

if (isset($_POST['lespider_save_settings'])) {
    check_admin_referer('lespider_settings_action');
    if (!current_user_can('manage_options')) {
        wp_die('权限不足');
    }
    
    $new_settings = array();
    $spiders = array('baidu', 'google', 'sogou', 'bing', 'yisou', 'toutiao', '360', 'yandex');
    foreach ($spiders as $spider) {
        $new_settings[$spider] = isset($_POST['lespider_' . $spider]) ? 1 : 0;
    }
    
    // 保存数据保留天数
    $retention_days = isset($_POST['lespider_retention_days']) ? intval($_POST['lespider_retention_days']) : 90;
    $new_settings['retention_days'] = max(1, min(365, $retention_days)); // 限制在1-365天之间
    
    // 保存自动清理选项
    $new_settings['auto_cleanup'] = isset($_POST['lespider_auto_cleanup']) ? 1 : 0;
    
    update_option('lespider_settings', $new_settings);
    echo '<div class="notice notice-success"><p>设置已保存</p></div>';
    
    // 如果启用了自动清理，设置定时任务
    if ($new_settings['auto_cleanup']) {
        if (!wp_next_scheduled('lespider_auto_cleanup')) {
            wp_schedule_event(time(), 'daily', 'lespider_auto_cleanup');
        }
    } else {
        wp_clear_scheduled_hook('lespider_auto_cleanup');
    }
}

$settings = get_option('lespider_settings', array(
    'baidu' => 1,
    'google' => 1,
    'sogou' => 1,
    'bing' => 1,
    'yisou' => 1,
    'toutiao' => 1,
    '360' => 1,
    'yandex' => 1,
    'retention_days' => 90,
    'auto_cleanup' => 0
));

$spider_names = LeSpider_Detector::get_spider_setting_names();

echo '<div class="wrap">';
echo '<h1>蜘蛛统计设置</h1>';
echo '<p>WordPress蜘蛛统计插件，设置蜘蛛访问统计。<a href="https://www.lezaiyun.com/1039.html" target="_blank">插件介绍</a>（关注公众号：<span style="color: red;">老蒋朋友圈</span>）</p>';
echo '<form method="post">';
wp_nonce_field('lespider_settings_action');
echo '<table class="form-table">
    <tbody>';

foreach ($spider_names as $key => $name) {
    $checked = isset($settings[$key]) && $settings[$key] ? 1 : 0;
    echo '<tr>
        <th scope="row"><label>启用 ' . esc_html($name) . '</label></th>
        <td>
            <label>
                <input type="checkbox" name="lespider_' . esc_attr($key) . '" value="1" ' . checked(1, $checked, false) . '> 
                开启 ' . esc_html($name) . ' 访问统计
            </label>
        </td>
    </tr>';
}

echo '</tbody></table>';

// 数据保留设置
echo '<h2 style="margin-top: 30px;">数据管理设置</h2>';
echo '<table class="form-table">
    <tbody>';

$retention_days = isset($settings['retention_days']) ? intval($settings['retention_days']) : 90;
echo '<tr>
    <th scope="row"><label for="lespider_retention_days">数据保留天数</label></th>
    <td>
        <input type="number" name="lespider_retention_days" id="lespider_retention_days" value="' . esc_attr($retention_days) . '" min="1" max="365" style="width: 100px;">
        <p class="description">设置数据保留天数（1-365天），超过此天数的数据将被自动清理</p>
    </td>
</tr>';

$auto_cleanup = isset($settings['auto_cleanup']) ? $settings['auto_cleanup'] : 0;
echo '<tr>
    <th scope="row"><label for="lespider_auto_cleanup">自动清理</label></th>
    <td>
        <label>
            <input type="checkbox" name="lespider_auto_cleanup" id="lespider_auto_cleanup" value="1" ' . checked(1, $auto_cleanup, false) . '> 
            启用自动清理功能（每天自动清理超过保留天数的旧数据）
        </label>
    </td>
</tr>';

echo '</tbody></table>';

echo '<p class="submit"><input type="submit" name="lespider_save_settings" class="button-primary" value="保存设置"></p>';
echo '</form>';
echo '<p><img width="150" height="150" src="' . plugins_url('../images/wechat.png', __FILE__) . '" alt="扫码关注公众号" /></p>';

echo '</div>';

