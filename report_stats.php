<?php
/**
 * Reading Statistics Report - Collection Reading On Site
 * 
 * @Created by          : Erwan Setyo Budi
 * @Date                : 2025-10-28
 * @File name           : reading_statistics.php
 */

defined('INDEX_AUTH') OR die('Direct access not allowed!');

// IP based access limitation
require LIB . 'ip_based_access.inc.php';
do_checkIP('smc');
do_checkIP('smc-reporting');
// start the session
require SB . 'admin/default/session.inc.php';
require SB . 'admin/default/session_check.inc.php';
// privileges checking
$can_read = utility::havePrivilege('reporting', 'r');
$can_write = utility::havePrivilege('reporting', 'w');

if (!$can_read) {
    die('<div class="errorBox">' . __('You don\'t have enough privileges to access this area!') . '</div>');
}

require SIMBIO . 'simbio_GUI/form_maker/simbio_form_element.inc.php';

// Function untuk httpQuery
function httpQuery($query = [])
{
    return http_build_query(array_unique(array_merge($_GET, $query)));
}

$page_title = 'Reading Statistics On Site';
$reportView = false;
if (isset($_GET['reportView'])) {
    $reportView = true;
}

// Cache functionality
$cache_dir = SB . 'files/cache/';
$cache_file = $cache_dir . 'reading_statistics_cache.json';
$cache_duration = 7 * 24 * 60 * 60; // 1 week in seconds

// Function to get cache data
function getCacheData($cache_file, $cache_duration) {
    if (file_exists($cache_file) && (time() - filemtime($cache_file)) < $cache_duration) {
        return json_decode(file_get_contents($cache_file), true);
    }
    return null;
}

// Function to save cache data
function saveCacheData($cache_file, $data) {
    if (!is_dir(dirname($cache_file))) {
        mkdir(dirname($cache_file), 0755, true);
    }
    file_put_contents($cache_file, json_encode($data));
}

// Handle cache refresh
if (isset($_GET['refreshCache'])) {
    if (file_exists($cache_file)) {
        unlink($cache_file);
    }
    header('Location: ' . $_SERVER['PHP_SELF'] . '?' . httpQuery(['reportView' => 'true', 'refreshCache' => '']));
    exit;
}

if (!$reportView) {
?>
    <!-- filter -->
    <div class="per_title">
        <h2><?php echo __('Reading Statistics On Site'); ?></h2>
    </div>
    <div class="infoBox">
        <?php echo __('Report Filter'); ?>
    </div>
    <div class="sub_section">
        <form method="get" action="<?= $_SERVER['PHP_SELF'] . '?' . httpQuery(); ?>" target="reportView">
            <input type="hidden" name="id" value="<?= $_GET['id'] ?>"/>
            <input type="hidden" name="mod" value="<?= $_GET['mod'] ?>"/>
            <div class="form-group divRow">
                <label class="mr-2"><?php echo __('Year'); ?></label>
                <?php
                $current_year = date('Y');
                $year_options = array();
                for ($y = $current_year; $y > 1999; $y--) {
                    $year_options[] = array($y, $y);
                }
                echo simbio_form_element::selectList('year', $year_options, $current_year,'class="form-control col-2"');
                ?>
            </div>
            <input type="submit" name="applyFilter" class="btn btn-primary" value="<?php echo __('Apply Filter'); ?>" />
            <input type="hidden" name="reportView" value="true" />
        </form>
    </div>
    <!-- filter end -->
    <iframe name="reportView" id="reportView" src="<?= $_SERVER['PHP_SELF'] . '?' . httpQuery(['reportView' => 'true']); ?>" frameborder="0" style="width: 100%; height: 500px;"></iframe>
<?php
} else {
    ob_start();
    // months array
    $months['01'] = __('Jan');
    $months['02'] = __('Feb');
    $months['03'] = __('Mar');
    $months['04'] = __('Apr');
    $months['05'] = __('May');
    $months['06'] = __('Jun');
    $months['07'] = __('Jul');
    $months['08'] = __('Aug');
    $months['09'] = __('Sep');
    $months['10'] = __('Oct');
    $months['11'] = __('Nov');
    $months['12'] = __('Dec');

    // year
    $selected_year = date('Y');
    if (isset($_GET['year']) AND !empty($_GET['year'])) {
        $selected_year = sprintf( '%d', $dbs->real_escape_string($_GET['year']) );
    }

    // Check cache first
    $cache_key = 'reading_statistics_' . $selected_year;
    $cached_data = getCacheData($cache_file, $cache_duration);
    
    if ($cached_data && isset($cached_data[$cache_key]) && !isset($_GET['refreshCache'])) {
        $monthly_data = $cached_data[$cache_key]['monthly_data'];
        $total_month = $cached_data[$cache_key]['total_month'];
        $xAxis = $cached_data[$cache_key]['xAxis'];
        $grand_total = $cached_data[$cache_key]['grand_total'];
        $cache_info = '<div class="alert alert-info">'.__('Data loaded from cache').' (' . date('Y-m-d H:i:s', filemtime($cache_file)) . ')</div>';
    } else {
        // Get data from database
        $cache_info = '<div class="alert alert-warning">'.__('Data loaded from database').'</div>';
        
        // Initialize data arrays
        $monthly_data = array();
        $total_month = array();
        $xAxis = array();
        $grand_total = 0;

        /**
         * @var $db \PDO
         */
        $db = \SLiMS\DB::getInstance();
        
        // Initialize monthly totals
        foreach ($months as $month_num => $month) {
            $total_month[$month_num] = 0;
            $xAxis[$month_num] = $month;
        }

        // Get reading statistics from read_counter table
        foreach ($months as $month_num => $month) {
            $sql = "SELECT COUNT(id) as read_count 
                    FROM read_counter 
                    WHERE YEAR(created_at) = ? 
                    AND MONTH(created_at) = ?";
            
            $stmt = $db->prepare($sql);
            $stmt->execute([$selected_year, $month_num]);
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            
            $read_count = $result ? $result['read_count'] : 0;
            $monthly_data[$month_num] = $read_count;
            $total_month[$month_num] = $read_count;
            $grand_total += $read_count;
        }

        // Save to cache
        $cache_data = getCacheData($cache_file, $cache_duration) ?: array();
        $cache_data[$cache_key] = array(
            'monthly_data' => $monthly_data,
            'total_month' => $total_month,
            'xAxis' => $xAxis,
            'grand_total' => $grand_total,
            'timestamp' => time()
        );
        saveCacheData($cache_file, $cache_data);
    }

    // table start
    $output = '<table class="s-table table table-sm table-bordered">';

    // header
    $output .= '<tr class="dataListHeaderPrinted">';
    $output .= '<td><strong>'.__('Month').'</strong></td>';
    foreach ($months as $month_num => $month) {
        $output .= '<td><strong>'.$month.'</strong></td>';
    }
    $output .= '<td class="table-warning"><strong>TOTAL</strong></td>';
    $output .= '</tr>';

    // Data row - Reading Count
    $output .= '<tr>';
    $output .= '<td><strong>'.__('Reading Count').'</strong></td>';
    
    $row_total = 0;
    foreach ($months as $month_num => $month) {
        $value = $monthly_data[$month_num] ?? 0;
        if ($value > 0) {
            $output .= '<td><strong>'.number_format($value).'</strong></td>';
        } else {
            $output .= '<td>'.number_format($value).'</td>';
        }
        $row_total += $value;
    }
    $output .= '<td class="table-warning"><strong>'.number_format($grand_total).'</strong></td>';
    $output .= '</tr>';

    // Percentage row (optional)
    $output .= '<tr>';
    $output .= '<td><strong>'.__('Percentage').'</strong></td>';
    foreach ($months as $month_num => $month) {
        $value = $monthly_data[$month_num] ?? 0;
        $percentage = $grand_total > 0 ? round(($value / $grand_total) * 100, 2) : 0;
        $output .= '<td>'.$percentage.'%</td>';
    }
    $output .= '<td class="table-warning">100%</td>';
    $output .= '</tr>';

    $output .= '</table>';

    // Prepare chart data
    unset($_SESSION['chart']);
    $chart_data = array();
    foreach ($months as $month_num => $month) {
        $chart_data[$month] = $monthly_data[$month_num] ?? 0;
    }
    
    $chart['xAxis'] = $xAxis;
    $chart['data'] = array(__('Reading Count') => $chart_data);
    $chart['title'] = str_replace('{selectedYear}', $selected_year, __('Reading Statistics On Site for Year <strong>{selectedYear}</strong>'));
    $_SESSION['chart'] = $chart;

    // print out
    echo '<div class="mb-2">'. str_replace('{selectedYear}', $selected_year, __('Reading Statistics On Site for Year <strong>{selectedYear}</strong>'));
    echo '&nbsp;<div class="btn-group">
        <a class="s-btn btn btn-default printReport" onclick="window.print()" href="#">'.__('Print Current Page').'</a>
        <a class="s-btn btn btn-default notAJAX openPopUp" href="'.MWB.'reporting/pop_chart.php" width="700" height="530">'.__('Show in chart/plot').'</a>
        <a class="s-btn btn btn-default" href="?' . httpQuery(['refreshCache' => 'true', 'reportView' => 'true']) . '">'.__('Refresh Cache').'</a>
    </div></div>'."\n";
    
    echo $cache_info;
    
    // Summary statistics
    echo '<div class="alert alert-secondary mb-3">';
    echo '<strong>'.__('Summary:').'</strong> ';
    echo __('Total reading activities in').' '.$selected_year.': <strong>'.number_format($grand_total).'</strong> ';
    
    // Find busiest month
    if ($grand_total > 0) {
        $max_month = array_search(max($monthly_data), $monthly_data);
        $min_month = array_search(min($monthly_data), $monthly_data);
        
        echo ' | '.__('Busiest month').': <strong>'.$months[$max_month].' ('.number_format($monthly_data[$max_month]).')</strong>';
        echo ' | '.__('Quietest month').': <strong>'.$months[$min_month].' ('.number_format($monthly_data[$min_month]).')</strong>';
    }
    echo '</div>';
    
    echo $output;

    $content = ob_get_clean();
    // include the page template
    require SB.'/admin/'.$sysconf['admin_template']['dir'].'/pop_iframe_tpl.php';

}
