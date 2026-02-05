<?php
/**
 * 数据库操作类
 * 
 * @package LeSpiderAnalysis
 * @since 2.1.0
 */

// 防止直接访问
if (!defined('ABSPATH')) {
    exit;
}

class LeSpider_Database {
    
    /**
     * 静态数据库连接实例（用于同一请求内的连接复用）
     * 
     * @var SQLite3|null
     */
    private static $db_instance = null;
    
    /**
     * 获取数据库文件路径
     * 
     * @return string|false 数据库文件路径，失败返回false
     */
    public static function get_db_path() {
        $upload_dir = wp_upload_dir();
        if (!isset($upload_dir['basedir'])) {
            return false;
        }
        return $upload_dir['basedir'] . '/lespider_visits.db';
    }
    
    /**
     * 安全地获取数据库连接
     * 使用单例模式在同一请求内复用连接
     * 
     * @param bool $force_new 是否强制创建新连接
     * @return SQLite3|false 数据库连接对象，失败返回false
     */
    public static function get_db($force_new = false) {
        if (!class_exists('SQLite3')) {
            return false;
        }
        
        // 如果已有连接且不强制新建，则复用
        if (self::$db_instance !== null && !$force_new) {
            return self::$db_instance;
        }
        
        $db_file = self::get_db_path();
        if (!$db_file) {
            return false;
        }
        
        try {
            $db = new SQLite3($db_file);
            // 设置超时时间，避免长时间锁定
            $db->busyTimeout(3000);
            self::$db_instance = $db;
            return $db;
        } catch (Exception $e) {
            error_log('LeSpider数据库连接失败：' . $e->getMessage());
            return false;
        }
    }
    
    /**
     * 关闭数据库连接
     * 
     * @return void
     */
    public static function close_db() {
        if (self::$db_instance !== null) {
            self::$db_instance->close();
            self::$db_instance = null;
        }
    }
    
    /**
     * 初始化数据库表
     * 
     * @return bool 是否成功
     */
    public static function init_database() {
        $db_file = self::get_db_path();
        if (!$db_file) {
            return false;
        }
        
        try {
            $db = new SQLite3($db_file);
            
            // 创建数据表
            $db->exec("CREATE TABLE IF NOT EXISTS lespider_visits (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                spider_type TEXT NOT NULL,
                visit_time DATETIME DEFAULT CURRENT_TIMESTAMP,
                url TEXT NOT NULL,
                ip TEXT,
                referrer TEXT,
                user_agent TEXT
            )");
            
            // 创建索引以优化查询性能
            $db->exec("CREATE INDEX IF NOT EXISTS idx_visit_time ON lespider_visits(visit_time)");
            $db->exec("CREATE INDEX IF NOT EXISTS idx_spider_type ON lespider_visits(spider_type)");
            $db->exec("CREATE INDEX IF NOT EXISTS idx_spider_time ON lespider_visits(spider_type, visit_time)");
            
            $db->close();
            return true;
        } catch (Exception $e) {
            error_log('LeSpider数据库初始化失败：' . $e->getMessage());
            return false;
        }
    }
    
    /**
     * 插入访问记录
     * 
     * @param string $spider_type 蜘蛛类型
     * @param string $url 访问URL
     * @param string $ip IP地址
     * @param string $referrer 来源
     * @param string $user_agent User-Agent
     * @return bool 是否成功
     */
    public static function insert_visit($spider_type, $url, $ip, $referrer, $user_agent) {
        $db = self::get_db();
        if ($db === false) {
            return false;
        }
        
        try {
            $stmt = $db->prepare("INSERT INTO lespider_visits (spider_type, url, ip, referrer, user_agent) VALUES (?, ?, ?, ?, ?)");
            $stmt->bindValue(1, $spider_type, SQLITE3_TEXT);
            $stmt->bindValue(2, $url, SQLITE3_TEXT);
            $stmt->bindValue(3, $ip, SQLITE3_TEXT);
            $stmt->bindValue(4, $referrer, SQLITE3_TEXT);
            $stmt->bindValue(5, $user_agent, SQLITE3_TEXT);
            $stmt->execute();
            $stmt->close();
            
            // 清除相关缓存，确保数据实时性
            self::clear_cache();
            
            return true;
        } catch (Exception $e) {
            error_log('LeSpider记录失败：' . $e->getMessage());
            return false;
        }
    }
    
    /**
     * 清除统计数据缓存
     * 
     * @return void
     */
    public static function clear_cache() {
        delete_transient('lespider_count_total');
        delete_transient('lespider_count_today');
        delete_transient('lespider_count_yesterday');
        delete_transient('lespider_spider_stats');
        // 清除最近N天统计缓存（最多清除30天的缓存）
        for ($i = 1; $i <= 30; $i++) {
            delete_transient('lespider_recent_stats_' . $i);
        }
    }
    
    /**
     * 获取统计数据（带缓存）
     * 
     * @param string $type 统计类型：total, today, yesterday
     * @return int 统计数量
     */
    public static function get_count($type = 'total') {
        // 使用缓存，减少数据库查询
        $cache_key = 'lespider_count_' . $type;
        $cache_time = ($type === 'total') ? 3600 : 300; // 总数缓存1小时，今日/昨日缓存5分钟
        
        $count = get_transient($cache_key);
        if (false !== $count) {
            return intval($count);
        }
        
        $db = self::get_db();
        if ($db === false) {
            return 0;
        }
        
        $query = '';
        switch ($type) {
            case 'today':
                $query = "SELECT COUNT(*) FROM lespider_visits WHERE date(visit_time) = date('now')";
                break;
            case 'yesterday':
                $query = "SELECT COUNT(*) FROM lespider_visits WHERE date(visit_time) = date('now', '-1 day')";
                break;
            default:
                $query = "SELECT COUNT(*) FROM lespider_visits";
        }
        
        $count = $db->querySingle($query);
        $count = intval($count);
        
        // 保存到缓存
        set_transient($cache_key, $count, $cache_time);
        
        return $count;
    }
    
    /**
     * 按蜘蛛类型统计（带缓存）
     * 
     * @return array 蜘蛛类型统计数组
     */
    public static function get_spider_stats() {
        // 使用缓存，减少数据库查询
        $cache_key = 'lespider_spider_stats';
        $result = get_transient($cache_key);
        if (false !== $result) {
            return $result;
        }
        
        $db = self::get_db();
        if ($db === false) {
            return array();
        }
        
        $stats = $db->query("SELECT spider_type, COUNT(*) as count FROM lespider_visits GROUP BY spider_type ORDER BY count DESC");
        $result = array();
        if ($stats) {
            while ($row = $stats->fetchArray(SQLITE3_ASSOC)) {
                $result[$row['spider_type']] = $row['count'];
            }
        }
        
        // 保存到缓存（5分钟）
        set_transient($cache_key, $result, 300);
        
        return $result;
    }
    
    /**
     * 获取最近N天的访问数据（带缓存）
     * 
     * @param int $days 天数
     * @return array 访问数据数组
     */
    public static function get_recent_stats($days = 7) {
        $days = max(1, min(365, intval($days)));
        
        // 使用缓存，减少数据库查询
        $cache_key = 'lespider_recent_stats_' . $days;
        $data = get_transient($cache_key);
        if (false !== $data) {
            return $data;
        }
        
        $db = self::get_db();
        if ($db === false) {
            return array();
        }
        
        $query = "SELECT date(visit_time) as date, COUNT(*) as count FROM lespider_visits WHERE date(visit_time) >= date('now', '-' || ? || ' days') GROUP BY date(visit_time) ORDER BY date";
        $stmt = $db->prepare($query);
        $stmt->bindValue(1, $days - 1, SQLITE3_INTEGER);
        $result = $stmt->execute();
        
        $data = array();
        if ($result) {
            while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
                $data[] = $row;
            }
        }
        $stmt->close();
        
        // 保存到缓存（5分钟）
        set_transient($cache_key, $data, 300);
        
        return $data;
    }
    
    /**
     * 获取日志列表
     * 
     * @param array $args 查询参数
     * @return array 日志数据数组
     */
    public static function get_logs($args = array()) {
        $db = self::get_db();
        if ($db === false) {
            return array('logs' => array(), 'total' => 0);
        }
        
        $defaults = array(
            'per_page' => 50,
            'page' => 1,
            'filter_spider' => '',
            'search_url' => '',
            'search_ip' => ''
        );
        $args = wp_parse_args($args, $defaults);
        
        // 构建查询条件
        $where_conditions = array();
        $params = array();
        
        if (!empty($args['filter_spider'])) {
            $where_conditions[] = "spider_type = ?";
            $params[] = $args['filter_spider'];
        }
        
        if (!empty($args['search_url'])) {
            $where_conditions[] = "url LIKE ?";
            $params[] = '%' . $args['search_url'] . '%';
        }
        
        if (!empty($args['search_ip'])) {
            $where_conditions[] = "ip LIKE ?";
            $params[] = '%' . $args['search_ip'] . '%';
        }
        
        $where_clause = !empty($where_conditions) ? 'WHERE ' . implode(' AND ', $where_conditions) : '';
        
        // 查询总数
        $count_query = "SELECT COUNT(*) FROM lespider_visits " . $where_clause;
        if (!empty($params)) {
            $count_stmt = $db->prepare($count_query);
            $count_param_index = 1;
            foreach ($params as $param) {
                $count_stmt->bindValue($count_param_index++, $param, SQLITE3_TEXT);
            }
            $count_result = $count_stmt->execute();
            $total = $count_result->fetchArray()[0];
            $count_stmt->close();
        } else {
            $total = $db->querySingle($count_query);
        }
        
        // 查询日志
        $offset = ($args['page'] - 1) * $args['per_page'];
        $query = "SELECT * FROM lespider_visits " . $where_clause . " ORDER BY visit_time DESC LIMIT ? OFFSET ?";
        $stmt = $db->prepare($query);
        $query_param_index = 1;
        foreach ($params as $param) {
            $stmt->bindValue($query_param_index++, $param, SQLITE3_TEXT);
        }
        $stmt->bindValue($query_param_index++, $args['per_page'], SQLITE3_INTEGER);
        $stmt->bindValue($query_param_index, $offset, SQLITE3_INTEGER);
        $logs = $stmt->execute();
        
        $log_data = array();
        if ($logs) {
            while ($row = $logs->fetchArray(SQLITE3_ASSOC)) {
                $log_data[] = $row;
            }
        }
        $stmt->close();
        
        return array(
            'logs' => $log_data,
            'total' => intval($total)
        );
    }
    
    /**
     * 清空所有日志
     * 
     * @return bool 是否成功
     */
    public static function delete_all_logs() {
        $db = self::get_db();
        if ($db === false) {
            return false;
        }
        
        try {
            $db->exec("DELETE FROM lespider_visits");
            // 清除缓存
            self::clear_cache();
            return true;
        } catch (Exception $e) {
            error_log('LeSpider清空日志失败：' . $e->getMessage());
            return false;
        }
    }
    
    /**
     * 清理旧数据
     * 
     * @param int $days 保留天数
     * @return int 删除的记录数
     */
    public static function cleanup_old_data($days = 30) {
        $db = self::get_db();
        if ($db === false) {
            return 0;
        }
        
        try {
            $stmt = $db->prepare("DELETE FROM lespider_visits WHERE visit_time < datetime('now', '-' || ? || ' days')");
            $stmt->bindValue(1, $days, SQLITE3_INTEGER);
            $stmt->execute();
            $deleted = $db->changes();
            $stmt->close();
            
            // 如果有数据被删除，清除缓存
            if ($deleted > 0) {
                self::clear_cache();
            }
            
            return $deleted;
        } catch (Exception $e) {
            error_log('LeSpider清理旧数据失败：' . $e->getMessage());
            return 0;
        }
    }
}

