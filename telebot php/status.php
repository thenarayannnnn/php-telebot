<?php
/**
 * status.php — Bot health check page
 * Visit: https://yourdomain.com/status.php
 * Use this URL for uptime monitors (UptimeRobot, etc.)
 */

// Simple token protection (optional) — set to empty string to disable
define('STATUS_TOKEN', '');

if (STATUS_TOKEN && ($_GET['token'] ?? '') !== STATUS_TOKEN) {
    http_response_code(403);
    die(json_encode(['status' => 'forbidden']));
}

$data_dir    = __DIR__ . '/data/';
$users_file  = $data_dir . 'users_data.json';
$bot_file    = $data_dir . 'bot_data.json';
$log_file    = $data_dir . 'activity_log.json';

$users    = file_exists($users_file) ? json_decode(file_get_contents($users_file), true) : [];
$bot_data = file_exists($bot_file)   ? json_decode(file_get_contents($bot_file),   true) : [];
$logs     = file_exists($log_file)   ? json_decode(file_get_contents($log_file),   true) : [];

$total_users   = count($users ?? []);
$total_tasks   = count($bot_data['tasks'] ?? []);
$active_tasks  = count(array_filter($bot_data['tasks'] ?? [], fn($t) => $t['active'] ?? true));
$pending_w     = count(array_filter($bot_data['withdrawal_requests'] ?? [], fn($w) => ($w['status']??'') === 'pending'));
$recent_logs   = array_slice(array_reverse($logs ?? []), 0, 5);
$channels      = count($bot_data['required_channels'] ?? []);

// If JSON format requested
if ($_GET['format'] ?? '' === 'json') {
    header('Content-Type: application/json');
    echo json_encode([
        'status'       => 'online',
        'timestamp'    => date('Y-m-d H:i:s'),
        'total_users'  => $total_users,
        'active_tasks' => $active_tasks,
        'pending_withdrawals' => $pending_w,
    ]);
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta http-equiv="refresh" content="30">
<title>Bot Status</title>
<style>
* { box-sizing: border-box; margin: 0; padding: 0; }
body { font-family: Arial, sans-serif; background: #0d1117; color: #e6edf3; min-height: 100vh; padding: 20px; }
.container { max-width: 900px; margin: 0 auto; }
h1 { text-align: center; color: #58a6ff; padding: 20px 0 30px; font-size: 26px; }
.grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 15px; margin-bottom: 25px; }
.stat-card { background: #161b22; border: 1px solid #30363d; border-radius: 10px; padding: 20px; text-align: center; }
.stat-card .num { font-size: 36px; font-weight: bold; color: #58a6ff; }
.stat-card .label { font-size: 13px; color: #8b949e; margin-top: 5px; }
.online-badge { display: inline-block; background: #196c2e; color: #3fb950; border: 1px solid #3fb950; border-radius: 20px; padding: 6px 18px; font-weight: bold; font-size: 14px; margin-bottom: 25px; }
.card { background: #161b22; border: 1px solid #30363d; border-radius: 10px; padding: 20px; margin-bottom: 20px; }
.card h2 { color: #58a6ff; margin-bottom: 15px; font-size: 16px; }
.log-item { padding: 8px 0; border-bottom: 1px solid #21262d; font-size: 13px; }
.log-item:last-child { border-bottom: none; }
.log-time { color: #8b949e; font-size: 11px; }
.log-action { color: #3fb950; }
.log-uid { color: #f0883e; }
.refresh-note { text-align: center; color: #8b949e; font-size: 12px; margin-top: 10px; }
</style>
</head>
<body>
<div class="container">
    <h1>🤖 Task Reward Bot — Status</h1>
    <div style="text-align:center;">
        <span class="online-badge">🟢 ONLINE</span>
    </div>

    <div class="grid">
        <div class="stat-card">
            <div class="num"><?= $total_users ?></div>
            <div class="label">👥 Total Users</div>
        </div>
        <div class="stat-card">
            <div class="num"><?= $active_tasks ?></div>
            <div class="label">🎯 Active Tasks</div>
        </div>
        <div class="stat-card">
            <div class="num"><?= $total_tasks ?></div>
            <div class="label">📋 Total Tasks</div>
        </div>
        <div class="stat-card">
            <div class="num"><?= $pending_w ?></div>
            <div class="label">💸 Pending Withdrawals</div>
        </div>
        <div class="stat-card">
            <div class="num"><?= $channels ?></div>
            <div class="label">📢 Required Channels</div>
        </div>
    </div>

    <div class="card">
        <h2>🕐 Recent Activity</h2>
        <?php if ($recent_logs): ?>
            <?php foreach ($recent_logs as $log): ?>
            <div class="log-item">
                <span class="log-time"><?= htmlspecialchars($log['datetime'] ?? '') ?></span> &nbsp;
                <span class="log-uid">User <?= htmlspecialchars($log['user_id'] ?? '?') ?></span> —
                <span class="log-action"><?= htmlspecialchars($log['action'] ?? '?') ?></span>
            </div>
            <?php endforeach; ?>
        <?php else: ?>
            <p style="color:#8b949e;">No activity yet</p>
        <?php endif; ?>
    </div>

    <div class="card">
        <h2>⚙️ Server Info</h2>
        <div class="log-item"><span class="log-time">PHP Version</span> — <span class="log-action"><?= PHP_VERSION ?></span></div>
        <div class="log-item"><span class="log-time">Server Time</span> — <span class="log-action"><?= date('Y-m-d H:i:s') ?></span></div>
        <div class="log-item"><span class="log-time">Data Directory</span> — <span class="log-action"><?= is_writable($data_dir) ? '✅ Writable' : '❌ Not Writable' ?></span></div>
    </div>

    <p class="refresh-note">🔄 Page auto-refreshes every 30 seconds</p>
</div>
</body>
</html>
