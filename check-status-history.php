<?php

require_once dirname(__FILE__) . '/../../config/config.inc.php';
require_once dirname(__FILE__) . '/../../init.php';

$module = Module::getInstanceByName('globinaryawbtracking');
if (!$module || !$module->active) {
    http_response_code(404);
    exit('Module not available.');
}

$expectedToken = method_exists($module, 'getStatusHistoryToken') ? $module->getStatusHistoryToken() : (string)Configuration::get('GLOBINARYAWB_STATUS_HISTORY_TOKEN', '');
$token = (string)Tools::getValue('token', '');
if ($expectedToken === '' || !hash_equals($expectedToken, $token)) {
    http_response_code(403);
    exit('Forbidden.');
}

if (method_exists($module, 'ensureStatusHistoryTable')) {
    $module->ensureStatusHistoryTable();
}

function gawb_h($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function gawb_param($name, $default = '')
{
    return trim((string)Tools::getValue($name, $default));
}

$db = Db::getInstance();
$table = _DB_PREFIX_ . 'globinary_awb_status_history';
$perPage = max(10, min(200, (int)Tools::getValue('per_page', 50)));
$page = max(1, (int)Tools::getValue('page', 1));
$offset = ($page - 1) * $perPage;

$filters = array(
    'order_id' => gawb_param('order_id'),
    'awb' => gawb_param('awb'),
    'run_id' => gawb_param('run_id'),
    'event_type' => gawb_param('event_type'),
    'success' => gawb_param('success'),
);

$where = array('1=1');
if ($filters['order_id'] !== '') {
    $where[] = '`order_id` = ' . (int)$filters['order_id'];
}
if ($filters['awb'] !== '') {
    $where[] = '`awb_number` LIKE "%' . pSQL($filters['awb']) . '%"';
}
if ($filters['run_id'] !== '') {
    $where[] = '`run_id` = "' . pSQL($filters['run_id']) . '"';
}
if ($filters['event_type'] !== '') {
    $where[] = '`event_type` = "' . pSQL($filters['event_type']) . '"';
}
if ($filters['success'] === '0' || $filters['success'] === '1') {
    $where[] = '`success` = ' . (int)$filters['success'];
}

$whereSql = implode(' AND ', $where);
$total = (int)$db->getValue('SELECT COUNT(*) FROM `' . bqSQL($table) . '` WHERE ' . $whereSql);
$rows = $db->executeS(
    'SELECT *
    FROM `' . bqSQL($table) . '`
    WHERE ' . $whereSql . '
    ORDER BY `id_globinary_awb_status_history` DESC
    LIMIT ' . (int)$offset . ', ' . (int)$perPage
);

$eventTypes = $db->executeS('SELECT DISTINCT `event_type` FROM `' . bqSQL($table) . '` ORDER BY `event_type` ASC');
$recentRuns = $db->executeS(
    'SELECT `run_id`, MIN(`created_at`) AS started_at, MAX(`created_at`) AS ended_at,
        SUM(`event_type` = "awb_checked") AS checked_count,
        SUM(`event_type` = "awb_failed") AS failed_count,
        COUNT(*) AS log_rows
    FROM `' . bqSQL($table) . '`
    WHERE `run_id` IS NOT NULL AND `run_id` <> ""
    GROUP BY `run_id`
    ORDER BY MAX(`created_at`) DESC
    LIMIT 10'
);

$queryBase = $_GET;
unset($queryBase['page']);
$baseUrl = strtok($_SERVER['REQUEST_URI'], '?') . '?' . http_build_query($queryBase);
$pages = max(1, (int)ceil($total / $perPage));

header('Content-Type: text/html; charset=utf-8');
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Globinary AWB Status History</title>
    <style>
        body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Arial, sans-serif; margin: 24px; color: #1f2933; background: #f6f8fa; }
        h1 { margin: 0 0 6px; font-size: 26px; }
        .muted { color: #667085; font-size: 13px; }
        .panel { background: #fff; border: 1px solid #d8dee4; border-radius: 8px; padding: 16px; margin: 16px 0; }
        .filters { display: grid; grid-template-columns: repeat(6, minmax(120px, 1fr)); gap: 10px; align-items: end; }
        label { display: block; font-size: 12px; font-weight: 700; margin-bottom: 4px; }
        input, select, button, .btn { width: 100%; box-sizing: border-box; padding: 8px 10px; border: 1px solid #ccd3dc; border-radius: 6px; background: #fff; color: #1f2933; font-size: 13px; }
        button, .btn { cursor: pointer; background: #111827; color: #fff; text-decoration: none; text-align: center; border-color: #111827; }
        table { width: 100%; border-collapse: collapse; background: #fff; }
        th, td { padding: 9px 8px; border-bottom: 1px solid #e5e7eb; vertical-align: top; font-size: 13px; }
        th { text-align: left; font-size: 12px; color: #475467; background: #f8fafc; position: sticky; top: 0; z-index: 1; }
        .ok { color: #067647; font-weight: 700; }
        .bad { color: #b42318; font-weight: 700; }
        .pill { display: inline-block; padding: 2px 7px; border-radius: 999px; background: #eef2f6; font-size: 12px; white-space: nowrap; }
        .message { max-width: 360px; }
        details { max-width: 420px; }
        pre { white-space: pre-wrap; word-break: break-word; max-height: 240px; overflow: auto; background: #0b1020; color: #d1e7ff; padding: 10px; border-radius: 6px; }
        .pagination { display: flex; gap: 8px; align-items: center; justify-content: flex-end; }
        .pagination a { width: auto; min-width: 90px; }
        .runs { display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 10px; }
        .run-card { border: 1px solid #e5e7eb; border-radius: 8px; padding: 10px; background: #fff; }
        @media (max-width: 900px) { body { margin: 12px; } .filters { grid-template-columns: 1fr 1fr; } .table-wrap { overflow-x: auto; } }
    </style>
</head>
<body>
    <h1>Globinary AWB Status History</h1>
    <div class="muted">Read-only cron history. Total matching rows: <?php echo (int)$total; ?>.</div>

    <div class="panel">
        <form method="get" class="filters">
            <input type="hidden" name="token" value="<?php echo gawb_h($token); ?>">
            <div>
                <label>Order ID</label>
                <input name="order_id" value="<?php echo gawb_h($filters['order_id']); ?>">
            </div>
            <div>
                <label>AWB</label>
                <input name="awb" value="<?php echo gawb_h($filters['awb']); ?>">
            </div>
            <div>
                <label>Run ID</label>
                <input name="run_id" value="<?php echo gawb_h($filters['run_id']); ?>">
            </div>
            <div>
                <label>Event</label>
                <select name="event_type">
                    <option value="">All</option>
                    <?php foreach ($eventTypes as $event): ?>
                        <option value="<?php echo gawb_h($event['event_type']); ?>" <?php echo $filters['event_type'] === $event['event_type'] ? 'selected' : ''; ?>>
                            <?php echo gawb_h($event['event_type']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label>Success</label>
                <select name="success">
                    <option value="">All</option>
                    <option value="1" <?php echo $filters['success'] === '1' ? 'selected' : ''; ?>>Success</option>
                    <option value="0" <?php echo $filters['success'] === '0' ? 'selected' : ''; ?>>Failed / skipped</option>
                </select>
            </div>
            <div>
                <label>&nbsp;</label>
                <button type="submit">Filter</button>
            </div>
        </form>
    </div>

    <div class="panel">
        <h2 style="margin-top:0;font-size:18px;">Recent Runs</h2>
        <div class="runs">
            <?php foreach ($recentRuns as $run): ?>
                <div class="run-card">
                    <div><strong><?php echo gawb_h($run['run_id']); ?></strong></div>
                    <div class="muted"><?php echo gawb_h($run['started_at']); ?> - <?php echo gawb_h($run['ended_at']); ?></div>
                    <div>Checked: <?php echo (int)$run['checked_count']; ?> | Failed: <?php echo (int)$run['failed_count']; ?> | Rows: <?php echo (int)$run['log_rows']; ?></div>
                    <a class="btn" style="margin-top:8px;display:inline-block;width:auto;" href="<?php echo gawb_h(strtok($_SERVER['REQUEST_URI'], '?') . '?token=' . urlencode($token) . '&run_id=' . urlencode($run['run_id'])); ?>">View run</a>
                </div>
            <?php endforeach; ?>
            <?php if (empty($recentRuns)): ?>
                <div class="muted">No runs logged yet.</div>
            <?php endif; ?>
        </div>
    </div>

    <div class="panel table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Event</th>
                    <th>Order</th>
                    <th>AWB</th>
                    <th>Courier</th>
                    <th>AWB Status</th>
                    <th>Mapping</th>
                    <th>Order Status</th>
                    <th>Action</th>
                    <th>Result</th>
                    <th>Message</th>
                    <th>Details</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($rows as $row): ?>
                    <tr>
                        <td><?php echo gawb_h($row['created_at']); ?><br><span class="muted"><?php echo gawb_h($row['run_id']); ?></span></td>
                        <td><span class="pill"><?php echo gawb_h($row['event_type']); ?></span></td>
                        <td><?php echo $row['order_id'] ? (int)$row['order_id'] : '-'; ?></td>
                        <td><?php echo gawb_h($row['awb_number'] ?: '-'); ?></td>
                        <td><?php echo gawb_h($row['courier'] ?: '-'); ?></td>
                        <td><?php echo gawb_h($row['awb_status'] ?: '-'); ?><br><span class="muted">code: <?php echo gawb_h($row['operation_code'] ?: '-'); ?></span></td>
                        <td>
                            <?php echo $row['mapped_order_status'] ? (int)$row['mapped_order_status'] : '-'; ?>
                            <br><span class="muted"><?php echo gawb_h($row['mapped_order_status_name'] ?: ''); ?></span>
                        </td>
                        <td>
                            <span class="muted">before:</span> <?php echo $row['order_status_before'] ? (int)$row['order_status_before'] : '-'; ?>
                            <br><?php echo gawb_h($row['order_status_before_name'] ?: ''); ?>
                            <br><span class="muted">after:</span> <?php echo $row['order_status_after'] ? (int)$row['order_status_after'] : '-'; ?>
                            <br><?php echo gawb_h($row['order_status_after_name'] ?: ''); ?>
                        </td>
                        <td><?php echo gawb_h($row['action'] ?: '-'); ?></td>
                        <td class="<?php echo (int)$row['success'] === 1 ? 'ok' : 'bad'; ?>"><?php echo (int)$row['success'] === 1 ? 'OK' : 'NO'; ?></td>
                        <td class="message"><?php echo gawb_h($row['message'] ?: '-'); ?></td>
                        <td>
                            <?php if (!empty($row['details_json'])): ?>
                                <details>
                                    <summary>JSON</summary>
                                    <pre><?php echo gawb_h(json_encode(json_decode($row['details_json'], true), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: $row['details_json']); ?></pre>
                                </details>
                            <?php else: ?>
                                -
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (empty($rows)): ?>
                    <tr><td colspan="12" class="muted">No history rows found.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <div class="pagination">
        <?php if ($page > 1): ?>
            <a class="btn" href="<?php echo gawb_h($baseUrl . '&page=' . ($page - 1)); ?>">Previous</a>
        <?php endif; ?>
        <span class="muted">Page <?php echo (int)$page; ?> / <?php echo (int)$pages; ?></span>
        <?php if ($page < $pages): ?>
            <a class="btn" href="<?php echo gawb_h($baseUrl . '&page=' . ($page + 1)); ?>">Next</a>
        <?php endif; ?>
    </div>
</body>
</html>
