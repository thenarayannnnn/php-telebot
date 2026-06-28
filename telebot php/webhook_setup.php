<?php
/**
 * webhook_setup.php
 * Run this file ONCE in browser to register/check/delete your Telegram webhook
 * 
 * URL: https://yourdomain.com/webhook_setup.php?action=set
 * 
 * DELETE THIS FILE after setup is complete for security!
 */

define('BOT_TOKEN', '8213433040:AAFk1rWMQw0eAOeIGrGO7BaHYiP7VfL_tQs');

$action      = $_GET['action'] ?? 'info';
$webhook_url = 'https://' . ($_SERVER['HTTP_HOST'] ?? 'yourdomain.com') . '/bot.php';

function tg_api(string $method, array $params = []): array {
    $url = 'https://api.telegram.org/bot' . BOT_TOKEN . '/' . $method;
    $ch  = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode($params),
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
        CURLOPT_TIMEOUT        => 30,
    ]);
    $res = curl_exec($ch);
    curl_close($ch);
    return json_decode($res, true) ?? [];
}

$result  = [];
$message = '';

if ($action === 'set') {
    $result  = tg_api('setWebhook', ['url' => $webhook_url, 'drop_pending_updates' => true]);
    $message = $result['ok'] ? '✅ Webhook SET successfully!' : '❌ Failed: ' . ($result['description'] ?? 'Unknown error');
} elseif ($action === 'delete') {
    $result  = tg_api('deleteWebhook', ['drop_pending_updates' => true]);
    $message = $result['ok'] ? '✅ Webhook DELETED successfully!' : '❌ Failed: ' . ($result['description'] ?? 'Unknown error');
} elseif ($action === 'info') {
    $result  = tg_api('getWebhookInfo');
    $message = '📋 Webhook Info fetched below';
}

$bot_info = tg_api('getMe');
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Telegram Bot Webhook Setup</title>
<style>
* { box-sizing: border-box; margin: 0; padding: 0; }
body { font-family: Arial, sans-serif; background: #1a1a2e; color: #eee; padding: 20px; }
.container { max-width: 700px; margin: 30px auto; }
h1 { text-align: center; color: #00d4ff; margin-bottom: 30px; font-size: 28px; }
.card { background: #16213e; border-radius: 12px; padding: 25px; margin-bottom: 20px; border: 1px solid #0f3460; }
.card h2 { color: #00d4ff; margin-bottom: 15px; font-size: 18px; }
.status { padding: 12px 20px; border-radius: 8px; font-size: 16px; font-weight: bold; margin-bottom: 20px; }
.ok { background: #1a472a; color: #51cf66; border: 1px solid #51cf66; }
.fail { background: #3b1a1a; color: #ff6b6b; border: 1px solid #ff6b6b; }
.btn { display: inline-block; padding: 12px 25px; border-radius: 8px; text-decoration: none; font-weight: bold; font-size: 15px; margin: 5px; cursor: pointer; }
.btn-green  { background: #2d6a4f; color: #fff; border: 1px solid #51cf66; }
.btn-red    { background: #6b2737; color: #fff; border: 1px solid #ff6b6b; }
.btn-blue   { background: #1a3a6e; color: #fff; border: 1px solid #00d4ff; }
.btn:hover  { opacity: 0.85; }
pre { background: #0d1117; padding: 15px; border-radius: 8px; overflow-x: auto; font-size: 13px; color: #88c0d0; border: 1px solid #30363d; }
.info-row { display: flex; justify-content: space-between; padding: 8px 0; border-bottom: 1px solid #0f3460; }
.info-row:last-child { border-bottom: none; }
.info-label { color: #aaa; }
.info-value { color: #fff; font-weight: bold; }
.warning { background: #3b2d1a; color: #ffd43b; border: 1px solid #ffd43b; padding: 12px 20px; border-radius: 8px; margin-top: 15px; }
</style>
</head>
<body>
<div class="container">
    <h1>🤖 Telegram Bot Webhook Setup</h1>

    <?php if ($bot_info['ok'] ?? false): ?>
    <div class="card">
        <h2>🤖 Bot Info</h2>
        <div class="info-row"><span class="info-label">Name</span><span class="info-value"><?= htmlspecialchars($bot_info['result']['first_name'] ?? 'N/A') ?></span></div>
        <div class="info-row"><span class="info-label">Username</span><span class="info-value">@<?= htmlspecialchars($bot_info['result']['username'] ?? 'N/A') ?></span></div>
        <div class="info-row"><span class="info-label">Bot ID</span><span class="info-value"><?= htmlspecialchars($bot_info['result']['id'] ?? 'N/A') ?></span></div>
    </div>
    <?php endif; ?>

    <?php if ($message): ?>
    <div class="status <?= $result['ok'] ? 'ok' : 'fail' ?>"><?= htmlspecialchars($message) ?></div>
    <?php endif; ?>

    <div class="card">
        <h2>⚙️ Webhook URL</h2>
        <pre><?= htmlspecialchars($webhook_url) ?></pre>
        <div style="margin-top:15px;">
            <a class="btn btn-green" href="?action=set">✅ SET Webhook</a>
            <a class="btn btn-red"   href="?action=delete">🗑 DELETE Webhook</a>
            <a class="btn btn-blue"  href="?action=info">📋 CHECK Info</a>
        </div>
    </div>

    <?php if ($action === 'info' && isset($result['result'])): ?>
    <div class="card">
        <h2>📋 Current Webhook Info</h2>
        <div class="info-row"><span class="info-label">URL</span><span class="info-value"><?= htmlspecialchars($result['result']['url'] ?? 'Not set') ?></span></div>
        <div class="info-row"><span class="info-label">Has Custom Certificate</span><span class="info-value"><?= ($result['result']['has_custom_certificate'] ?? false) ? 'Yes' : 'No' ?></span></div>
        <div class="info-row"><span class="info-label">Pending Updates</span><span class="info-value"><?= $result['result']['pending_update_count'] ?? 0 ?></span></div>
        <div class="info-row"><span class="info-label">Last Error Date</span><span class="info-value"><?= isset($result['result']['last_error_date']) ? date('Y-m-d H:i:s', $result['result']['last_error_date']) : 'None' ?></span></div>
        <div class="info-row"><span class="info-label">Last Error Message</span><span class="info-value"><?= htmlspecialchars($result['result']['last_error_message'] ?? 'None') ?></span></div>
        <div class="info-row"><span class="info-label">Max Connections</span><span class="info-value"><?= $result['result']['max_connections'] ?? 40 ?></span></div>
        <br>
        <pre><?= htmlspecialchars(json_encode($result['result'], JSON_PRETTY_PRINT)) ?></pre>
    </div>
    <?php endif; ?>

    <div class="warning">
        ⚠️ <strong>Security Warning:</strong> DELETE this file (<code>webhook_setup.php</code>) after setup is complete!
    </div>
</div>
</body>
</html>
