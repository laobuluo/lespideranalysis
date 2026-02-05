<?php
/**
 * 统计概况页面
 * 
 * @package LeSpiderAnalysis
 * @since 2.1.0
 */

// 防止直接访问
if (!defined('ABSPATH')) {
    exit;
}

// 获取统计数据（现在使用缓存，性能更好）
$total = LeSpider_Database::get_count('total');
$today = LeSpider_Database::get_count('today');
$yesterday = LeSpider_Database::get_count('yesterday');
$spider_data = LeSpider_Database::get_spider_stats();
$chart_data = LeSpider_Database::get_recent_stats(7);

$spider_names = LeSpider_Detector::get_spider_names();

echo '<div class="wrap">';
echo '<h1>蜘蛛访问统计概况</h1>';

// 统计卡片
echo '<div class="lespider-stats-grid">';
echo '<div class="lespider-stat-card">
    <h3>总访问次数</h3>
    <div class="stat-number">' . number_format($total) . '</div>
    <div class="stat-label">累计蜘蛛访问统计</div>
</div>';
echo '<div class="lespider-stat-card">
    <h3>今日访问</h3>
    <div class="stat-number">' . number_format($today) . '</div>
    <div class="stat-label">今天的蜘蛛访问次数</div>
</div>';
echo '<div class="lespider-stat-card">
    <h3>昨日访问</h3>
    <div class="stat-number">' . number_format($yesterday) . '</div>
    <div class="stat-label">昨天的蜘蛛访问次数</div>
</div>';
echo '<div class="lespider-stat-card">
    <h3>蜘蛛类型</h3>
    <div class="stat-number">' . count($spider_data) . '</div>
    <div class="stat-label">已记录蜘蛛类型</div>
</div>';
echo '</div>';

// 蜘蛛类型分布图表
if (!empty($spider_data)) {
    echo '<div class="lespider-chart-container">';
    echo '<h2>蜘蛛类型分布</h2>';
    echo '<div style="max-width: 600px; height: 400px;">';
    echo '<canvas id="spiderPieChart"></canvas>';
    echo '</div>';
    echo '<div class="lespider-spider-legend">';
    $colors = array('#FF6384', '#36A2EB', '#FFCE56', '#4BC0C0', '#9966FF', '#FF9F40', '#FF6384', '#C9CBCF');
    $i = 0;
    foreach ($spider_data as $spider => $count) {
        $name = isset($spider_names[$spider]) ? $spider_names[$spider] : $spider;
        echo '<div class="lespider-legend-item">
            <div class="lespider-legend-color" style="background-color: ' . esc_attr($colors[$i % count($colors)]) . '"></div>
            <span>' . esc_html($name) . ': ' . number_format($count) . '</span>
        </div>';
        $i++;
    }
    echo '</div>';
    echo '</div>';
    
    // JavaScript for pie chart
    echo '<script>
    document.addEventListener("DOMContentLoaded", function() {
        var ctx = document.getElementById("spiderPieChart").getContext("2d");
        var spiderData = ' . json_encode($spider_data) . ';
        var spiderNames = ' . json_encode(array_map(function($k) use ($spider_names) { return isset($spider_names[$k]) ? $spider_names[$k] : $k; }, array_keys($spider_data))) . ';
        new Chart(ctx, {
            type: "pie",
            data: {
                labels: spiderNames,
                datasets: [{
                    data: Object.values(spiderData),
                    backgroundColor: ["#FF6384", "#36A2EB", "#FFCE56", "#4BC0C0", "#9966FF", "#FF9F40", "#FF6384", "#C9CBCF"]
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                return context.label + ": " + context.parsed.toLocaleString();
                            }
                        }
                    }
                }
            }
        });
    });
    </script>';
}

// 最近7天访问趋势
if (!empty($chart_data)) {
    echo '<div class="lespider-chart-container">';
    echo '<h2>最近7天访问趋势</h2>';
    echo '<div style="max-width: 100%; height: 400px;">';
    echo '<canvas id="lineChart"></canvas>';
    echo '</div>';
    echo '</div>';
    
    // JavaScript for line chart
    echo '<script>
    document.addEventListener("DOMContentLoaded", function() {
        var ctx = document.getElementById("lineChart").getContext("2d");
        var chartData = ' . json_encode($chart_data) . ';
        new Chart(ctx, {
            type: "line",
            data: {
                labels: chartData.map(d => d.date),
                datasets: [{
                    label: "访问次数",
                    data: chartData.map(d => d.count),
                    borderColor: "#36A2EB",
                    backgroundColor: "rgba(54, 162, 235, 0.1)",
                    tension: 0.4,
                    fill: true
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                scales: {
                    y: { beginAtZero: true }
                },
                plugins: {
                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                return "访问次数: " + context.parsed.y.toLocaleString();
                            }
                        }
                    }
                }
            }
        });
    });
    </script>';
}

echo '</div>';

