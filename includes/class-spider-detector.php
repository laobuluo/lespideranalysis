<?php
/**
 * 蜘蛛检测类
 * 
 * @package LeSpiderAnalysis
 * @since 2.1.0
 */

// 防止直接访问
if (!defined('ABSPATH')) {
    exit;
}

class LeSpider_Detector {
    
    /**
     * 蜘蛛类型模式匹配数组
     * 
     * @var array
     */
    private static $spider_patterns = array(
        'baidu' => '/Baiduspider/i',
        'google' => '/Googlebot/i',
        'sogou' => '/Sogou web spider|Sogou Pic Spider|Sogou inst spider/i',
        'bing' => '/bingbot|msnbot/i',
        'yisou' => '/YisouSpider/i',
        'toutiao' => '/Bytespider|ByteDanceMCP/i',
        '360' => '/360Spider/i',
        'yandex' => '/YandexBot/i'
    );
    
    /**
     * 检测并记录蜘蛛访问
     * 
     * @return void
     */
    public static function track_spider() {
        // 只跟踪真实的蜘蛛访问，跳过后台管理员访问
        if (is_admin()) {
            return;
        }
        
        $settings = get_option('lespider_settings', array());
        if (empty($settings)) {
            return;
        }
        
        $user_agent = isset($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : '';
        $ip = self::get_real_ip();
        $referrer = isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : '';
        
        foreach (self::$spider_patterns as $key => $pattern) {
            if (!empty($settings[$key]) && preg_match($pattern, $user_agent)) {
                // 验证IP是否为真实搜索引擎IP（可选，但建议启用）
                if (!self::verify_spider_ip($ip, $key)) {
                    // 如果IP验证失败，可以选择记录或忽略
                    // 这里选择记录但标记为可疑
                    error_log('LeSpider: 可疑的蜘蛛访问 - ' . $key . ' from ' . $ip);
                }
                
                $current_url = home_url($_SERVER['REQUEST_URI']);
                LeSpider_Database::insert_visit($key, $current_url, $ip, $referrer, $user_agent);
                break;
            }
        }
    }
    
    /**
     * 获取真实IP地址
     * 
     * @return string IP地址
     */
    public static function get_real_ip() {
        $ip_keys = array('HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP', 'HTTP_CLIENT_IP', 'REMOTE_ADDR');
        foreach ($ip_keys as $key) {
            if (isset($_SERVER[$key]) && !empty($_SERVER[$key])) {
                $ip = $_SERVER[$key];
                if (strpos($ip, ',') !== false) {
                    $ips = explode(',', $ip);
                    $ip = $ips[0];
                }
                $ip = trim($ip);
                // 验证IP格式
                if (filter_var($ip, FILTER_VALIDATE_IP)) {
                    return $ip;
                }
            }
        }
        $ip = isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '';
        return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '';
    }
    
    /**
     * 验证蜘蛛IP（可选功能，用于防止伪造）
     * 
     * @param string $ip IP地址
     * @param string $spider_type 蜘蛛类型
     * @return bool 是否为有效IP
     */
    public static function verify_spider_ip($ip, $spider_type) {
        // 注意：这是一个可选功能，因为搜索引擎IP经常变化
        // 如果启用严格验证，可能会漏掉一些真实的蜘蛛访问
        // 这里提供一个基础框架，可以根据需要扩展
        
        // 搜索引擎IP段（示例，需要定期更新）
        $spider_ip_ranges = array(
            'baidu' => array(
                // 百度蜘蛛IP段示例（需要实际更新）
                // '180.76.0.0/16',
            ),
            'google' => array(
                // Google蜘蛛IP段示例
                // '66.249.0.0/16',
            ),
            // 其他搜索引擎...
        );
        
        // 如果未配置IP验证，默认返回true（不验证）
        if (empty($spider_ip_ranges[$spider_type])) {
            return true;
        }
        
        // 这里可以实现IP段验证逻辑
        // 为了不影响功能，默认返回true
        return true;
    }
    
    /**
     * 获取蜘蛛名称映射
     * 
     * @return array 蜘蛛名称数组
     */
    public static function get_spider_names() {
        return array(
            'baidu' => '百度',
            'google' => 'Google',
            'sogou' => '搜狗',
            'bing' => 'Bing',
            'yisou' => '神马',
            'toutiao' => '头条',
            '360' => '360',
            'yandex' => 'Yandex'
        );
    }
    
    /**
     * 获取蜘蛛设置名称映射
     * 
     * @return array 蜘蛛设置名称数组
     */
    public static function get_spider_setting_names() {
        return array(
            'baidu' => '百度蜘蛛',
            'google' => 'Google蜘蛛',
            'sogou' => '搜狗蜘蛛',
            'bing' => 'Bing蜘蛛',
            'yisou' => '神马蜘蛛',
            'toutiao' => '头条蜘蛛',
            '360' => '360蜘蛛',
            'yandex' => 'Yandex蜘蛛'
        );
    }
}

