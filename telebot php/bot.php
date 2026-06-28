<?php
/**
 * Task Reward Telegram Bot - PHP Version
 * Converted from Python (telebot + Flask) to PHP (webhook-based)
 *
 * SETUP:
 *  1. Set your BOT_TOKEN below.
 *  2. Upload this file (and the data/ directory) to a public HTTPS server.
 *  3. Register the webhook:
 *       https://api.telegram.org/bot<BOT_TOKEN>/setWebhook?url=https://yourdomain.com/bot.php
 *  4. Make sure data/ is writable by the web-server user.
 */

define('BOT_TOKEN',              '8213433040:AAFk1rWMQw0eAOeIGrGO7BaHYiP7VfL_tQs');
define('ADMIN_ID',               5367009004);
define('ADMIN_IDS',              [5367009004, 6580698563]);
define('BOT_USERNAME',           'Tasktoearnmoneybot');
define('MINIMUM_WITHDRAWAL',     10);
define('REFERRAL_REWARD',        2);
define('REFERRAL_MILESTONE_COUNT', 5);
define('REFERRAL_MILESTONE_REWARD', 10);
define('DEFAULT_WELCOME_BONUS',  5);

define('USERS_DATA_FILE',        __DIR__ . '/data/users_data.json');
define('BOT_DATA_FILE',          __DIR__ . '/data/bot_data.json');
define('BLOCKED_USERS_FILE',     __DIR__ . '/data/blocked_users.json');
define('ACTIVITY_LOG_FILE',      __DIR__ . '/data/activity_log.json');
define('TASK_SUBMISSIONS_FILE',  __DIR__ . '/data/task_submissions.json');
define('ADMIN_STATE_FILE',       __DIR__ . '/data/admin_state.json');
define('PENDING_REFERRALS_FILE', __DIR__ . '/data/pending_referrals.json');
define('BACKUP_DIR',             __DIR__ . '/data/backups');
define('MAX_BACKUPS',            50);

define('API_URL', 'https://api.telegram.org/bot' . BOT_TOKEN . '/');

// ---------------------------------------------------------------------------
// Bootstrap
// ---------------------------------------------------------------------------
initialize_data_files();

$update = json_decode(file_get_contents('php://input'), true);
if ($update) {
    handle_update($update);
}
exit;

// ===========================================================================
//  TELEGRAM API HELPERS
// ===========================================================================

function api_call(string $method, array $params = []): ?array {
    $url  = API_URL . $method;
    $ch   = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode($params),
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
        CURLOPT_TIMEOUT        => 30,
    ]);
    $res = curl_exec($ch);
    curl_close($ch);
    return $res ? json_decode($res, true) : null;
}

function send_message(int $chat_id, string $text, array $extra = []): ?array {
    return api_call('sendMessage', array_merge([
        'chat_id'    => $chat_id,
        'text'       => $text,
        'parse_mode' => 'Markdown',
    ], $extra));
}

function edit_message_text(int $chat_id, int $message_id, string $text, array $extra = []): ?array {
    return api_call('editMessageText', array_merge([
        'chat_id'    => $chat_id,
        'message_id' => $message_id,
        'text'       => $text,
        'parse_mode' => 'Markdown',
    ], $extra));
}

function edit_message_caption(int $chat_id, int $message_id, string $caption, array $extra = []): ?array {
    return api_call('editMessageCaption', array_merge([
        'chat_id'    => $chat_id,
        'message_id' => $message_id,
        'caption'    => $caption,
        'parse_mode' => 'Markdown',
    ], $extra));
}

function answer_callback_query(string $callback_query_id, string $text = '', bool $show_alert = false): void {
    api_call('answerCallbackQuery', [
        'callback_query_id' => $callback_query_id,
        'text'              => $text,
        'show_alert'        => $show_alert,
    ]);
}

function send_photo(int $chat_id, string $file_id, string $caption = '', array $extra = []): ?array {
    return api_call('sendPhoto', array_merge([
        'chat_id'    => $chat_id,
        'photo'      => $file_id,
        'caption'    => $caption,
        'parse_mode' => 'Markdown',
    ], $extra));
}

function get_chat_member(string $chat_id, int $user_id): ?array {
    return api_call('getChatMember', [
        'chat_id' => $chat_id,
        'user_id' => $user_id,
    ]);
}

function delete_message(int $chat_id, int $message_id): void {
    api_call('deleteMessage', ['chat_id' => $chat_id, 'message_id' => $message_id]);
}

// ---------------------------------------------------------------------------
//  Keyboard builders
// ---------------------------------------------------------------------------

function make_inline_keyboard(array $rows): array {
    // $rows = [ [ ['text'=>'...','callback_data'=>'...'], ... ], ... ]
    return ['inline_keyboard' => $rows];
}

function make_reply_keyboard(array $rows, bool $resize = true): array {
    $keyboard = [];
    foreach ($rows as $row) {
        $keyboard[] = array_map(fn($t) => ['text' => $t], $row);
    }
    return ['keyboard' => $keyboard, 'resize_keyboard' => $resize, 'one_time_keyboard' => false];
}

// ===========================================================================
//  UPDATE ROUTER
// ===========================================================================

function handle_update(array $update): void {
    if (isset($update['message'])) {
        handle_message($update['message']);
    } elseif (isset($update['callback_query'])) {
        handle_callback_query($update['callback_query']);
    }
}

function handle_message(array $msg): void {
    $user_id  = $msg['from']['id'];
    $text     = $msg['text']    ?? '';
    $photo    = $msg['photo']   ?? null;
    $chat_id  = $msg['chat']['id'];

    // Screenshot handler (photo messages)
    if ($photo) {
        handle_screenshot($msg);
        return;
    }

    if (!$text) return;

    // Check for admin input state first
    if (is_admin($user_id) && get_admin_state($user_id)) {
        handle_admin_input($msg);
        return;
    }

    // Commands
    if ($text === '/start' || str_starts_with($text, '/start ')) {
        start_command($msg);
    } elseif ($text === '/admin') {
        admin_panel($msg);
    } elseif ($text === '/tasks' || str_starts_with($text, '🎯') || str_starts_with($text, '📝')) {
        tasks_command($msg);
    } elseif ($text === '/balance' || str_starts_with($text, '💰')) {
        balance_command($msg);
    } elseif ($text === '/withdrawal' || str_starts_with($text, '💸')) {
        withdrawal_command($msg);
    } elseif ($text === '/refer' || str_starts_with($text, '🔗')) {
        refer_command($msg);
    } elseif ($text === '/help' || str_starts_with($text, '❓')) {
        help_command($msg);
    } elseif (str_starts_with($text, '🌐')) {
        language_command($msg);
    } elseif (str_starts_with($text, '/')) {
        handle_unknown_commands($msg);
    } else {
        handle_text_messages($msg);
    }
}

function handle_callback_query(array $call): void {
    $data    = $call['data'];
    $user_id = $call['from']['id'];
    $chat_id = $call['message']['chat']['id'];
    $msg_id  = $call['message']['message_id'];
    $call_id = $call['id'];

    if ($data === 'check_membership') {
        handle_check_membership($call);
    } elseif (str_starts_with($data, 'lang_')) {
        handle_language_selection($call);
    } elseif (str_starts_with($data, 'category_')) {
        handle_category_selection($call);
    } elseif ($data === 'back_to_categories') {
        handle_back_to_categories($call);
    } elseif (str_starts_with($data, 'view_task_')) {
        handle_view_task_callback($call);
    } elseif (str_starts_with($data, 'approve_') || str_starts_with($data, 'reject_')
              || str_starts_with($data, 'block_')
              || str_starts_with($data, 'approve_withdrawal_')
              || str_starts_with($data, 'reject_withdrawal_')) {
        handle_verification_callbacks($call);
    } elseif (str_starts_with($data, 'admin_') && is_admin($user_id)) {
        handle_admin_callbacks($call);
    }
}

// ===========================================================================
//  MESSAGE TEXTS
// ===========================================================================

function get_messages(): array {
    return [
        'hindi' => [
            'welcome'              => "🎉 स्वागत है! Task Reward Bot में आपका स्वागत है!\n\n💰 कार्य पूरे करें और पैसे कमाएं\n📸 स्क्रीनशॉट भेजकर कार्य सत्यापित करें\n💵 न्यूनतम निकासी: ₹{min_withdrawal}\n🔗 रेफर करें और ₹{referral_reward} प्रति रेफरल पाएं\n🎁 वेलकम बोनस: ₹{welcome_bonus}\n\nनीचे दिए गए बटन का उपयोग करें:",
            'help'                 => "📚 सहायता\n\n🎯 सभी कार्य: सभी कार्य देखें\n💰 बैलेंस: अपना बैलेंस चेक करें\n💸 निकासी: पैसे निकालें (न्यूनतम ₹{min_withdrawal})\n🔗 रेफर: दोस्तों को रेफर करें\n❓ सहायता: यह मेसेज\n\n⚠️ महत्वपूर्ण नियम:\n• वास्तविक स्क्रीनशॉट भेजें\n• नकली स्क्रीनशॉट से बैन हो सकते हैं\n• एक कार्य केवल एक बार कर सकते हैं\n\n📞 सहायता के लिए एडमिन से संपर्क करें",
            'btn_new_task'         => '🎯 सभी कार्य',
            'btn_balance'          => '💰 बैलेंस',
            'btn_withdrawal'       => '💸 निकासी',
            'btn_refer'            => '🔗 रेफर',
            'btn_help'             => '❓ सहायता',
            'btn_language'         => '🌐 भाषा',
            'no_tasks'             => "❌ कोई कार्य उपलब्ध नहीं\n⏳ नए कार्य के लिए बाद में आएं",
            'task_assigned'        => "✅ कार्य सौंपा गया!\n\n📋 कार्य: {title}\n📝 विवरण: {description}\n🌐 लिंक: {link}\n💰 रिवार्ड: ₹{reward}\n\n📸 कार्य पूरा करने के बाद स्क्रीनशॉट भेजें",
            'balance_info'         => "💰 आपका बैलेंस\n\n💵 उपलब्ध बैलेंस: ₹{balance}\n📊 कुल कमाई: ₹{total_earnings}\n🎯 पूर्ण कार्य: {completed_tasks}\n🔗 रेफरल्स: {referrals}",
            'insufficient_balance' => "❌ अपर्याप्त बैलेंस\n💰 आपका बैलेंस: ₹{balance}\n💸 न्यूनतम निकासी: ₹{min_withdrawal}",
            'enter_upi'            => "💳 कृपया अपना UPI ID भेजें\nउदाहरण: 9876543210@paytm",
            'withdrawal_submitted' => "✅ निकासी अनुरोध भेजा गया\n⏳ एडमिन द्वारा सत्यापन की प्रतीक्षा करें\n💰 राशि: ₹{amount}\n🏦 UPI: {upi_id}",
            'referral_info'        => "🔗 आपका रेफरल लिंक\n\n{referral_link}\n\n📊 आंकड़े:\n🔗 कुल रेफरल्स: {referrals_count}\n💰 रेफरल कमाई: ₹{referral_earnings}\n\n🎁 रेफरल रिवार्ड:\n• प्रत्येक रेफरल: ₹{referral_reward}\n• {milestone_count} रेफरल पर बोनस: ₹{milestone_reward}\n\n💡 अपने दोस्तों के साथ लिंक शेयर करें!",
            'no_active_task'       => "❌ कोई सक्रिय कार्य नहीं\n🎯 पहले /newtask दबाएं",
            'screenshot_submitted' => "✅ स्क्रीनशॉट भेजा गया\n⏳ सत्यापन के लिए प्रतीक्षा करें\n📝 एडमिन जल्द ही आपके कार्य की जांच करेंगे",
            'user_blocked'         => '🚫 आप इस बॉट का उपयोग नहीं कर सकते',
            'start_first'          => '❌ कृपया पहले /start दबाएं',
            'invalid_format'       => '❌ गलत फॉर्मेट। सही फॉर्मेट का उपयोग करें।',
            'select_language'      => "🌐 भाषा चुनें\nSelect Language:",
            'language_changed'     => '✅ भाषा बदली गई!',
            'menu_text'            => '📋 मेनू के लिए /start दबाएं या नीचे दिए गए बटन का उपयोग करें',
            'select_category'      => "🎯 **कार्य श्रेणी चुनें**\n\nकृपया एक श्रेणी चुनें:",
            'task_list_header'     => "📋 **उपलब्ध कार्य**\n\nकार्य चुनें:",
        ],
        'english' => [
            'welcome'              => "🎉 Welcome to Task Reward Bot!\n\n💰 Complete tasks and earn money\n📸 Submit screenshots to verify tasks\n💵 Minimum withdrawal: ₹{min_withdrawal}\n🔗 Refer friends and earn ₹{referral_reward} per referral\n🎁 Welcome Bonus: ₹{welcome_bonus}\n\nUse the buttons below:",
            'help'                 => "📚 Help\n\n🎯 All Tasks: View available tasks\n💰 Balance: Check your balance\n💸 Withdrawal: Withdraw money (minimum ₹{min_withdrawal})\n🔗 Refer: Refer friends\n❓ Help: This message\n\n⚠️ Important Rules:\n• Submit real screenshots\n• Fake screenshots will result in ban\n• Each task can only be completed once\n\n📞 Contact admin for support",
            'btn_new_task'         => '🎯 All Tasks',
            'btn_balance'          => '💰 Balance',
            'btn_withdrawal'       => '💸 Withdrawal',
            'btn_refer'            => '🔗 Refer',
            'btn_help'             => '❓ Help',
            'btn_language'         => '🌐 Language',
            'no_tasks'             => "❌ No tasks available\n⏳ Check back later for new tasks",
            'task_assigned'        => "✅ Task assigned!\n\n📋 Task: {title}\n📝 Description: {description}\n🌐 Link: {link}\n💰 Reward: ₹{reward}\n\n📸 Submit screenshot after completing the task",
            'balance_info'         => "💰 Your Balance\n\n💵 Available Balance: ₹{balance}\n📊 Total Earnings: ₹{total_earnings}\n🎯 Completed Tasks: {completed_tasks}\n🔗 Referrals: {referrals}",
            'insufficient_balance' => "❌ Insufficient balance\n💰 Your balance: ₹{balance}\n💸 Minimum withdrawal: ₹{min_withdrawal}",
            'enter_upi'            => "💳 Please send your UPI ID\nExample: 9876543210@paytm",
            'withdrawal_submitted' => "✅ Withdrawal request submitted\n⏳ Wait for admin verification\n💰 Amount: ₹{amount}\n🏦 UPI: {upi_id}",
            'referral_info'        => "🔗 Your Referral Link\n\n{referral_link}\n\n📊 Statistics:\n🔗 Total Referrals: {referrals_count}\n💰 Referral Earnings: ₹{referral_earnings}\n\n🎁 Referral Rewards:\n• Each referral: ₹{referral_reward}\n• Bonus at {milestone_count} referrals: ₹{milestone_reward}\n\n💡 Share the link with your friends!",
            'no_active_task'       => "❌ No active task\n🎯 Press /newtask first",
            'screenshot_submitted' => "✅ Screenshot submitted\n⏳ Waiting for verification\n📝 Admin will verify your task soon",
            'user_blocked'         => '🚫 You are blocked from using this bot',
            'start_first'          => '❌ Please press /start first',
            'invalid_format'       => '❌ Invalid format. Please use correct format.',
            'select_language'      => "🌐 Select Language\nभाषा चुनें:",
            'language_changed'     => '✅ Language changed!',
            'menu_text'            => '📋 Press /start for menu or use the buttons below',
            'select_category'      => "🎯 **Select Task Category**\n\nPlease choose a category:",
            'task_list_header'     => "📋 **Available Tasks**\n\nSelect a task:",
        ],
    ];
}

function get_message(string $lang, string $key, array $vars = []): string {
    $messages = get_messages();
    if (!isset($messages[$lang])) $lang = 'hindi';
    $text = $messages[$lang][$key] ?? ($messages['hindi'][$key] ?? 'Message not found');
    foreach ($vars as $k => $v) {
        $text = str_replace('{' . $k . '}', $v, $text);
    }
    return $text;
}

// ===========================================================================
//  DATA LAYER — JSON files
// ===========================================================================

function load_json(string $file, $default = []) {
    if (!file_exists($file)) return $default;
    $data = @json_decode(file_get_contents($file), true);
    return $data ?? $default;
}

function save_json(string $file, $data): bool {
    return (bool) file_put_contents($file, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
}

function create_backup(string $filepath): bool {
    if (!file_exists($filepath)) return false;
    $filename  = basename($filepath);
    $timestamp = date('Ymd_His');
    $dest      = BACKUP_DIR . '/' . $filename . '.' . $timestamp . '.backup';
    if (!copy($filepath, $dest)) return false;

    // Clean old backups
    $backups = glob(BACKUP_DIR . '/' . $filename . '.*');
    rsort($backups);
    foreach (array_slice($backups, MAX_BACKUPS) as $old) {
        @unlink($old);
    }
    return true;
}

function initialize_data_files(): void {
    foreach ([__DIR__ . '/data', BACKUP_DIR] as $dir) {
        if (!is_dir($dir)) mkdir($dir, 0755, true);
    }

    if (!file_exists(USERS_DATA_FILE))        save_json(USERS_DATA_FILE, []);
    if (!file_exists(BLOCKED_USERS_FILE))     save_json(BLOCKED_USERS_FILE, []);
    if (!file_exists(ACTIVITY_LOG_FILE))      save_json(ACTIVITY_LOG_FILE, []);
    if (!file_exists(TASK_SUBMISSIONS_FILE))  save_json(TASK_SUBMISSIONS_FILE, []);
    if (!file_exists(ADMIN_STATE_FILE))       save_json(ADMIN_STATE_FILE, []);
    if (!file_exists(PENDING_REFERRALS_FILE)) save_json(PENDING_REFERRALS_FILE, []);

    if (!file_exists(BOT_DATA_FILE)) {
        save_json(BOT_DATA_FILE, [
            'tasks'               => [],
            'withdrawal_requests' => [],
            'required_channels'   => [],
            'settings'            => [
                'min_withdrawal'          => MINIMUM_WITHDRAWAL,
                'referral_reward'         => REFERRAL_REWARD,
                'default_welcome_bonus'   => DEFAULT_WELCOME_BONUS,
                'referral_milestone_count'  => REFERRAL_MILESTONE_COUNT,
                'referral_milestone_reward' => REFERRAL_MILESTONE_REWARD,
            ],
        ]);
    } else {
        $bot_data = load_json(BOT_DATA_FILE, []);
        if (!isset($bot_data['required_channels'])) {
            $bot_data['required_channels'] = [];
            save_json(BOT_DATA_FILE, $bot_data);
        }
    }
}

// --- Users ---

function get_all_users(): array  { return load_json(USERS_DATA_FILE, []); }

function get_user_data(int $uid): array {
    return get_all_users()[(string)$uid] ?? [];
}

function user_exists(int $uid): bool {
    return isset(get_all_users()[(string)$uid]);
}

function create_user(int $uid, string $first_name, ?string $username, ?int $referrer_id = null): void {
    $users    = get_all_users();
    $bot_data = get_bot_data();
    $settings = $bot_data['settings'] ?? [];
    $welcome  = $settings['default_welcome_bonus'] ?? DEFAULT_WELCOME_BONUS;

    $users[(string)$uid] = [
        'id'          => $uid,
        'first_name'  => $first_name,
        'username'    => $username,
        'balance'     => 0,
        'total_earnings' => 0,
        'completed_tasks' => [],
        'referrals'   => 0,
        'referred_by' => $referrer_id,
        'joined_at'   => time(),
        'current_task'=> null,
        'language'    => 'hindi',
        'custom_settings' => [
            'referral_reward'  => null,
            'milestone_count'  => null,
            'milestone_reward' => null,
            'welcome_bonus'    => $welcome,
        ],
    ];
    create_backup(USERS_DATA_FILE);
    save_json(USERS_DATA_FILE, $users);
}

function add_user_balance(int $uid, float $amount): void {
    $users = get_all_users();
    if (!isset($users[(string)$uid])) return;
    $users[(string)$uid]['balance']        = ($users[(string)$uid]['balance']        ?? 0) + $amount;
    $users[(string)$uid]['total_earnings'] = ($users[(string)$uid]['total_earnings'] ?? 0) + $amount;
    create_backup(USERS_DATA_FILE);
    save_json(USERS_DATA_FILE, $users);
}

function deduct_user_balance(int $uid, float $amount): void {
    $users = get_all_users();
    if (!isset($users[(string)$uid])) return;
    $users[(string)$uid]['balance'] = max(0, ($users[(string)$uid]['balance'] ?? 0) - $amount);
    save_json(USERS_DATA_FILE, $users);
}

function add_completed_task(int $uid, string $task_id): void {
    $users = get_all_users();
    if (!isset($users[(string)$uid])) return;
    $done = $users[(string)$uid]['completed_tasks'] ?? [];
    if (!in_array($task_id, $done)) {
        $done[] = $task_id;
        $users[(string)$uid]['completed_tasks'] = $done;
        save_json(USERS_DATA_FILE, $users);
    }
}

function increment_user_referrals(int $uid): void {
    $users = get_all_users();
    if (!isset($users[(string)$uid])) return;
    $users[(string)$uid]['referrals'] = ($users[(string)$uid]['referrals'] ?? 0) + 1;
    save_json(USERS_DATA_FILE, $users);
}

function set_user_current_task(int $uid, ?string $task_id): void {
    $users = get_all_users();
    if (!isset($users[(string)$uid])) return;
    $users[(string)$uid]['current_task'] = $task_id;
    save_json(USERS_DATA_FILE, $users);
}

function clear_user_current_task(int $uid): void { set_user_current_task($uid, null); }

function get_user_language(int $uid): string {
    return get_user_data($uid)['language'] ?? 'hindi';
}

function set_user_language(int $uid, string $lang): void {
    $users = get_all_users();
    if (!isset($users[(string)$uid])) return;
    $users[(string)$uid]['language'] = $lang;
    save_json(USERS_DATA_FILE, $users);
}

function get_user_custom_setting(int $uid, string $key, $default = null) {
    $ud  = get_user_data($uid);
    $val = $ud['custom_settings'][$key] ?? null;
    return $val !== null ? $val : $default;
}

function set_user_custom_setting(int $uid, string $key, $value): void {
    $users = get_all_users();
    if (!isset($users[(string)$uid])) return;
    if (!isset($users[(string)$uid]['custom_settings'])) $users[(string)$uid]['custom_settings'] = [];
    $users[(string)$uid]['custom_settings'][$key] = $value;
    save_json(USERS_DATA_FILE, $users);
}

// --- Bot data ---

function get_bot_data(): array  { return load_json(BOT_DATA_FILE, []); }
function save_bot_data(array $d): void { save_json(BOT_DATA_FILE, $d); }

function add_withdrawal_request(array $req): void {
    $bd = get_bot_data();
    $bd['withdrawal_requests'][] = $req;
    save_bot_data($bd);
}

function update_withdrawal_request_status(string $req_id, string $status): void {
    $bd = get_bot_data();
    foreach ($bd['withdrawal_requests'] as &$r) {
        if ($r['id'] === $req_id) {
            $r['status']       = $status;
            $r['processed_at'] = time();
            break;
        }
    }
    save_bot_data($bd);
}

function add_task(array $task): void {
    $bd = get_bot_data();
    $bd['tasks'][] = $task;
    save_bot_data($bd);
}

// --- Blocked users ---

function get_blocked_users(): array  { return load_json(BLOCKED_USERS_FILE, []); }
function is_user_blocked(int $uid): bool { return in_array($uid, get_blocked_users()); }

function block_user(int $uid): void {
    $b = get_blocked_users();
    if (!in_array($uid, $b)) { $b[] = $uid; save_json(BLOCKED_USERS_FILE, $b); }
}

function unblock_user(int $uid): void {
    $b = array_values(array_filter(get_blocked_users(), fn($x) => $x !== $uid));
    save_json(BLOCKED_USERS_FILE, $b);
}

// --- Activity log ---

function log_activity(int $uid, string $action, array $data = []): void {
    try {
        $logs = load_json(ACTIVITY_LOG_FILE, []);
        $logs[] = [
            'timestamp' => time(),
            'user_id'   => $uid,
            'action'    => $action,
            'data'      => $data,
            'datetime'  => date('Y-m-d H:i:s'),
        ];
        if (count($logs) > 10000) $logs = array_slice($logs, -10000);
        save_json(ACTIVITY_LOG_FILE, $logs);
    } catch (\Throwable $e) { /* silent */ }
}

// --- Channels ---

function get_required_channels(): array { return get_bot_data()['required_channels'] ?? []; }

function add_required_channel(string $username, string $name): array {
    $username = ltrim(trim($username), '@');
    $bd = get_bot_data();
    if (!isset($bd['required_channels'])) $bd['required_channels'] = [];
    foreach ($bd['required_channels'] as $ch) {
        if (strtolower($ch['username']) === strtolower($username)) return [false, 'Channel already exists'];
    }
    $bd['required_channels'][] = ['username' => $username, 'name' => $name, 'added_at' => time()];
    save_bot_data($bd);
    return [true, 'Channel added successfully'];
}

function remove_required_channel(string $username): array {
    $bd = get_bot_data();
    if (!isset($bd['required_channels'])) return [false, 'No channels found'];
    $before = count($bd['required_channels']);
    $bd['required_channels'] = array_values(array_filter($bd['required_channels'], fn($c) => $c['username'] !== $username));
    if (count($bd['required_channels']) < $before) {
        save_bot_data($bd);
        return [true, 'Channel removed successfully'];
    }
    return [false, 'Channel not found'];
}

function check_user_joined_channels(int $uid): array {
    $channels    = get_required_channels();
    if (!$channels) return [true, [], []];
    $not_joined  = [];
    foreach ($channels as $ch) {
        $res = get_chat_member('@' . $ch['username'], $uid);
        $status = $res['result']['status'] ?? 'left';
        if (in_array($status, ['left', 'kicked'])) $not_joined[] = $ch;
    }
    return [empty($not_joined), $not_joined, $channels];
}

function create_join_channels_keyboard(array $channels): array {
    $rows = [];
    foreach ($channels as $ch) {
        $rows[] = [['text' => '📢 Join ' . $ch['name'], 'url' => 'https://t.me/' . $ch['username']]];
    }
    $rows[] = [['text' => '✅ Check Membership', 'callback_data' => 'check_membership']];
    return make_inline_keyboard($rows);
}

// --- Task categories ---

function get_task_categories(): array {
    $tasks = get_bot_data()['tasks'] ?? [];
    $cats  = [];
    foreach ($tasks as $t) {
        if ($t['active'] ?? true) $cats[] = $t['category'] ?? 'General';
    }
    $cats = array_values(array_unique($cats));
    sort($cats);
    return $cats;
}

function get_tasks_by_category(string $category, ?int $uid = null): array {
    $tasks      = get_bot_data()['tasks'] ?? [];
    $completed  = $uid ? (get_user_data($uid)['completed_tasks'] ?? []) : [];
    $result     = [];
    foreach ($tasks as $t) {
        if (!($t['active'] ?? true)) continue;
        if (($t['category'] ?? 'General') !== $category) continue;
        if (($t['completed_count'] ?? 0) >= ($t['quantity'] ?? 999999)) continue;
        if (in_array($t['id'], $completed)) continue;
        $result[] = $t;
    }
    return $result;
}

function create_category_keyboard(array $categories): array {
    $icons = [
        'Download & Register'    => '📥',
        'Join Telegram Channel'  => '📢',
        'Follow Social Media'    => '👥',
        'Referral Tasks'         => '🔗',
        'General'                => '🎯',
    ];
    $rows = [];
    foreach ($categories as $cat) {
        $icon   = $icons[$cat] ?? '📋';
        $rows[] = [['text' => "$icon $cat", 'callback_data' => 'category_' . $cat]];
    }
    return make_inline_keyboard($rows);
}

// --- Admin state ---

function get_admin_state(int $uid): ?array {
    $states = load_json(ADMIN_STATE_FILE, []);
    return $states[(string)$uid] ?? null;
}

function set_admin_state(int $uid, array $state): void {
    $states = load_json(ADMIN_STATE_FILE, []);
    $states[(string)$uid] = $state;
    save_json(ADMIN_STATE_FILE, $states);
}

function clear_admin_state(int $uid): void {
    $states = load_json(ADMIN_STATE_FILE, []);
    unset($states[(string)$uid]);
    save_json(ADMIN_STATE_FILE, $states);
}

// --- Pending referrals ---

function get_pending_referral(int $uid): ?int {
    return load_json(PENDING_REFERRALS_FILE, [])[(string)$uid] ?? null;
}

function set_pending_referral(int $uid, int $referrer_id): void {
    $p = load_json(PENDING_REFERRALS_FILE, []);
    $p[(string)$uid] = $referrer_id;
    save_json(PENDING_REFERRALS_FILE, $p);
}

function clear_pending_referral(int $uid): void {
    $p = load_json(PENDING_REFERRALS_FILE, []);
    unset($p[(string)$uid]);
    save_json(PENDING_REFERRALS_FILE, $p);
}

// --- Helpers ---

function is_admin(int $uid): bool { return in_array($uid, ADMIN_IDS); }

function broadcast_notification(string $text, ?int $exclude = null): array {
    $users = get_all_users();
    $ok = $fail = 0;
    foreach ($users as $uid_str => $ud) {
        $uid = (int)$uid_str;
        if ($exclude && $uid === $exclude) continue;
        if (is_user_blocked($uid)) continue;
        $res = send_message($uid, $text);
        $res ? $ok++ : $fail++;
        usleep(50000); // 50 ms
    }
    return [$ok, $fail];
}

// ===========================================================================
//  COMMAND HANDLERS
// ===========================================================================

function start_command(array $msg): void {
    $user_id  = $msg['from']['id'];
    $chat_id  = $msg['chat']['id'];
    $text     = $msg['text'];

    if (is_user_blocked($user_id)) {
        send_message($chat_id, '🚫 आप इस बॉट का उपयोग नहीं कर सकते / You are blocked from using this bot');
        return;
    }

    // Check for referral code
    $parts = explode(' ', $text);
    if (count($parts) > 1 && !user_exists($user_id)) {
        $referrer_id = (int)$parts[1];
        if ($referrer_id && user_exists($referrer_id) && $referrer_id !== $user_id) {
            set_pending_referral($user_id, $referrer_id);
        }
    }

    // Check channel membership
    [$has_joined, $not_joined, $all_channels] = check_user_joined_channels($user_id);
    if (!$has_joined) {
        $lang = user_exists($user_id) ? get_user_language($user_id) : 'hindi';
        $msg_text = $lang === 'hindi'
            ? "📢 **चैनल Join करें**\n\nबॉट का उपयोग करने के लिए पहले नीचे दिए गए चैनल्स को join करें:\n\n"
            : "📢 **Join Channels Required**\n\nTo use this bot, please join the following channels:\n\n";
        foreach ($not_joined as $i => $ch) $msg_text .= ($i+1) . ". {$ch['name']} (@{$ch['username']})\n";
        $msg_text .= $lang === 'hindi' ? "\n✅ सभी चैनल्स join करने के बाद 'Check Membership' बटन दबाएं" : "\n✅ After joining all channels, click 'Check Membership'";
        send_message($chat_id, $msg_text, ['reply_markup' => create_join_channels_keyboard($not_joined)]);
        return;
    }

    if (!user_exists($user_id)) {
        $bd = get_bot_data();
        $bonus = $bd['settings']['default_welcome_bonus'] ?? DEFAULT_WELCOME_BONUS;
        create_user($user_id, $msg['from']['first_name'], $msg['from']['username'] ?? null);
        add_user_balance($user_id, $bonus);
        log_activity($user_id, 'user_registered', ['referrer' => null]);
    }

    $lang = get_user_language($user_id);
    $bd   = get_bot_data();
    $s    = $bd['settings'] ?? [];

    $keyboard = make_reply_keyboard([
        [get_message($lang,'btn_new_task'), get_message($lang,'btn_balance')],
        [get_message($lang,'btn_withdrawal'), get_message($lang,'btn_refer')],
        [get_message($lang,'btn_help'), get_message($lang,'btn_language')],
    ]);

    $welcome = get_message($lang, 'welcome', [
        'min_withdrawal'  => $s['min_withdrawal']        ?? MINIMUM_WITHDRAWAL,
        'referral_reward' => $s['referral_reward']       ?? REFERRAL_REWARD,
        'welcome_bonus'   => $s['default_welcome_bonus'] ?? DEFAULT_WELCOME_BONUS,
    ]);

    send_message($chat_id, $welcome, ['reply_markup' => $keyboard]);
    log_activity($user_id, 'start_command', []);
}

function tasks_command(array $msg): void {
    $uid  = $msg['from']['id'];
    $cid  = $msg['chat']['id'];
    $lang = get_user_language($uid);

    if (is_user_blocked($uid)) { send_message($cid, get_message($lang,'user_blocked')); return; }
    if (!user_exists($uid))    { send_message($cid, get_message($lang,'start_first')); return; }

    [$has_joined, $not_joined] = check_user_joined_channels($uid);
    if (!$has_joined) {
        $t = "📢 Please join all required channels first:\n\n";
        foreach ($not_joined as $i => $ch) $t .= ($i+1) . ". {$ch['name']} (@{$ch['username']})\n";
        send_message($cid, $t, ['reply_markup' => create_join_channels_keyboard($not_joined)]);
        return;
    }

    $cats = get_task_categories();
    if (!$cats) { send_message($cid, get_message($lang,'no_tasks')); return; }

    send_message($cid, get_message($lang,'select_category'), ['reply_markup' => create_category_keyboard($cats)]);
    log_activity($uid, 'tasks_categories_viewed', ['categories' => count($cats)]);
}

function balance_command(array $msg): void {
    $uid  = $msg['from']['id'];
    $cid  = $msg['chat']['id'];
    $lang = get_user_language($uid);

    if (is_user_blocked($uid)) { send_message($cid, get_message($lang,'user_blocked')); return; }
    if (!user_exists($uid))    { send_message($cid, get_message($lang,'start_first')); return; }

    [$has_joined, $not_joined] = check_user_joined_channels($uid);
    if (!$has_joined) {
        $t = "📢 Please join all required channels first:\n\n";
        foreach ($not_joined as $i => $ch) $t .= ($i+1) . ". {$ch['name']} (@{$ch['username']})\n";
        send_message($cid, $t, ['reply_markup' => create_join_channels_keyboard($not_joined)]);
        return;
    }

    $ud = get_user_data($uid);
    send_message($cid, get_message($lang, 'balance_info', [
        'balance'         => $ud['balance'] ?? 0,
        'total_earnings'  => $ud['total_earnings'] ?? 0,
        'completed_tasks' => count($ud['completed_tasks'] ?? []),
        'referrals'       => $ud['referrals'] ?? 0,
    ]));
    log_activity($uid, 'balance_checked', ['balance' => $ud['balance'] ?? 0]);
}

function withdrawal_command(array $msg): void {
    $uid  = $msg['from']['id'];
    $cid  = $msg['chat']['id'];
    $lang = get_user_language($uid);

    if (is_user_blocked($uid)) { send_message($cid, get_message($lang,'user_blocked')); return; }
    if (!user_exists($uid))    { send_message($cid, get_message($lang,'start_first')); return; }

    [$has_joined, $not_joined] = check_user_joined_channels($uid);
    if (!$has_joined) {
        $t = "📢 Please join all required channels first:\n\n";
        foreach ($not_joined as $i => $ch) $t .= ($i+1) . ". {$ch['name']} (@{$ch['username']})\n";
        send_message($cid, $t, ['reply_markup' => create_join_channels_keyboard($not_joined)]);
        return;
    }

    $ud  = get_user_data($uid);
    $bd  = get_bot_data();
    $min = $bd['settings']['min_withdrawal'] ?? MINIMUM_WITHDRAWAL;
    $bal = $ud['balance'] ?? 0;

    if ($bal < $min) {
        send_message($cid, get_message($lang, 'insufficient_balance', ['balance' => $bal, 'min_withdrawal' => $min]));
        return;
    }

    // Store UPI waiting state
    set_admin_state($uid, ['action' => 'awaiting_upi', 'balance' => $bal]);
    send_message($cid, get_message($lang, 'enter_upi'));
    log_activity($uid, 'withdrawal_initiated', ['balance' => $bal]);
}

function refer_command(array $msg): void {
    $uid  = $msg['from']['id'];
    $cid  = $msg['chat']['id'];
    $lang = get_user_language($uid);

    if (is_user_blocked($uid)) { send_message($cid, get_message($lang,'user_blocked')); return; }
    if (!user_exists($uid))    { send_message($cid, get_message($lang,'start_first')); return; }

    [$has_joined, $not_joined] = check_user_joined_channels($uid);
    if (!$has_joined) {
        $t = "📢 Please join all required channels first:\n\n";
        foreach ($not_joined as $i => $ch) $t .= ($i+1) . ". {$ch['name']} (@{$ch['username']})\n";
        send_message($cid, $t, ['reply_markup' => create_join_channels_keyboard($not_joined)]);
        return;
    }

    $bd   = get_bot_data();
    $s    = $bd['settings'] ?? [];
    $botu = $s['bot_username'] ?? BOT_USERNAME;

    $ref_reward      = get_user_custom_setting($uid,'referral_reward',  $s['referral_reward']          ?? REFERRAL_REWARD);
    $milestone_count = get_user_custom_setting($uid,'milestone_count',  $s['referral_milestone_count']  ?? REFERRAL_MILESTONE_COUNT);
    $milestone_rew   = get_user_custom_setting($uid,'milestone_reward', $s['referral_milestone_reward'] ?? REFERRAL_MILESTONE_REWARD);

    $ud   = get_user_data($uid);
    $cnt  = $ud['referrals'] ?? 0;
    $link = "https://t.me/{$botu}?start={$uid}";

    send_message($cid, get_message($lang,'referral_info', [
        'referral_link'    => $link,
        'referrals_count'  => $cnt,
        'referral_earnings'=> $cnt * $ref_reward,
        'referral_reward'  => $ref_reward,
        'milestone_count'  => $milestone_count,
        'milestone_reward' => $milestone_rew,
    ]));
    log_activity($uid, 'referral_link_accessed', ['referrals_count' => $cnt]);
}

function help_command(array $msg): void {
    $uid  = $msg['from']['id'];
    $cid  = $msg['chat']['id'];
    $lang = get_user_language($uid);
    $bd   = get_bot_data();
    $min  = $bd['settings']['min_withdrawal'] ?? MINIMUM_WITHDRAWAL;
    send_message($cid, get_message($lang,'help', ['min_withdrawal' => $min]));
    log_activity($uid,'help_accessed',[]);
}

function language_command(array $msg): void {
    $uid  = $msg['from']['id'];
    $cid  = $msg['chat']['id'];
    $lang = get_user_language($uid);
    if (is_user_blocked($uid) || !user_exists($uid)) return;
    $kb = make_inline_keyboard([[
        ['text' => '🇮🇳 हिंदी',  'callback_data' => 'lang_hindi'],
        ['text' => '🇬🇧 English', 'callback_data' => 'lang_english'],
    ]]);
    send_message($cid, get_message($lang,'select_language'), ['reply_markup' => $kb]);
}

function handle_unknown_commands(array $msg): void {
    send_message($msg['chat']['id'], "❌ This command is not valid\n\n✅ Valid commands:\n• /start\n• /tasks\n• /balance\n• /withdrawal\n• /refer\n• /help");
}

function handle_text_messages(array $msg): void {
    // Check if user is waiting to enter UPI
    $uid   = $msg['from']['id'];
    $state = get_admin_state($uid);
    if ($state && ($state['action'] ?? '') === 'awaiting_upi') {
        process_upi_id($msg, $state['balance']);
        return;
    }
    send_message($msg['chat']['id'], "📋 मेनू के लिए /start दबाएं\nPress /start for menu");
}

// ===========================================================================
//  UPI / WITHDRAWAL PROCESSING
// ===========================================================================

function process_upi_id(array $msg, float $balance): void {
    $uid    = $msg['from']['id'];
    $cid    = $msg['chat']['id'];
    $lang   = get_user_language($uid);
    $upi_id = trim($msg['text']);

    clear_admin_state($uid);

    if (strpos($upi_id, '@') === false || strlen($upi_id) < 10) {
        send_message($cid, get_message($lang, 'invalid_format'));
        return;
    }

    $req = [
        'id'        => gen_uuid(),
        'user_id'   => $uid,
        'amount'    => $balance,
        'upi_id'    => $upi_id,
        'timestamp' => time(),
        'status'    => 'pending',
    ];
    add_withdrawal_request($req);
    deduct_user_balance($uid, $balance);

    send_message($cid, get_message($lang,'withdrawal_submitted', ['amount' => $balance, 'upi_id' => $upi_id]));

    $admin_msg = "💸 नया निकासी अनुरोध\n\n👤 User ID: {$uid}\n💰 Amount: ₹{$balance}\n💳 UPI ID: {$upi_id}\n🕐 Time: " . date('Y-m-d H:i:s') . "\n\nRequest ID: {$req['id']}";
    $kb = make_inline_keyboard([[
        ['text' => '✅ Approve Payment', 'callback_data' => 'approve_withdrawal_' . $req['id']],
        ['text' => '❌ Reject & Refund',  'callback_data' => 'reject_withdrawal_'  . $req['id']],
    ]]);
    send_message(ADMIN_ID, $admin_msg, ['reply_markup' => $kb]);
    log_activity($uid,'withdrawal_requested',['amount'=>$balance,'upi_id'=>$upi_id,'request_id'=>$req['id']]);
}

// ===========================================================================
//  SCREENSHOT HANDLER
// ===========================================================================

function handle_screenshot(array $msg): void {
    $uid   = $msg['from']['id'];
    $cid   = $msg['chat']['id'];
    $lang  = get_user_language($uid);
    $photos= $msg['photo'] ?? [];

    if (is_user_blocked($uid)) { send_message($cid, get_message($lang,'user_blocked')); return; }
    $ud = get_user_data($uid);
    if (!$ud)                  { send_message($cid, get_message($lang,'start_first')); return; }

    $task_id = $ud['current_task'] ?? null;
    if (!$task_id) { send_message($cid, get_message($lang,'no_active_task')); return; }

    $tasks = get_bot_data()['tasks'] ?? [];
    $task  = null;
    foreach ($tasks as $t) { if ($t['id'] === $task_id) { $task = $t; break; } }
    if (!$task) { send_message($cid, '❌ Task not found'); return; }

    if (in_array($task_id, $ud['completed_tasks'] ?? [])) {
        send_message($cid, "✅ यह कार्य पहले से पूरा है\n❌ एक कार्य केवल एक बार ही किया जा सकता है");
        clear_user_current_task($uid);
        return;
    }

    $caption = "📸 **Screenshot Verification**\n\n👤 **User Details:**\n• ID: {$uid}\n• Name: {$msg['from']['first_name']}\n• Username: @" . ($msg['from']['username'] ?? 'N/A') . "\n\n🎯 **Task Details:**\n• Title: {$task['title']}\n• Reward: ₹{$task['reward']}\n• Task ID: {$task_id}\n\n🕐 Submitted: " . date('Y-m-d H:i:s');
    $kb = make_inline_keyboard([[
        ['text' => '✅ Approve', 'callback_data' => "approve_{$uid}_{$task_id}"],
        ['text' => '❌ Reject',  'callback_data' => "reject_{$uid}_{$task_id}"],
    ],[
        ['text' => '🚫 Block User', 'callback_data' => "block_{$uid}"],
    ]]);

    $file_id = end($photos)['file_id'];
    send_photo(ADMIN_ID, $file_id, $caption, ['reply_markup' => $kb]);
    send_message($cid, get_message($lang,'screenshot_submitted'));
    log_activity($uid,'screenshot_submitted',['task_id'=>$task_id]);
}

// ===========================================================================
//  CALLBACK HANDLERS
// ===========================================================================

function handle_check_membership(array $call): void {
    $uid  = $call['from']['id'];
    $cid  = $call['message']['chat']['id'];
    $mid  = $call['message']['message_id'];
    $lang = user_exists($uid) ? get_user_language($uid) : 'hindi';

    [$has_joined, $not_joined, $all_channels] = check_user_joined_channels($uid);

    if ($has_joined) {
        $bd = get_bot_data();
        $s  = $bd['settings'] ?? [];

        if (!user_exists($uid)) {
            $referrer_id = get_pending_referral($uid);

            if ($referrer_id) {
                $ref_reward  = get_user_custom_setting($referrer_id, 'referral_reward',  $s['referral_reward']          ?? REFERRAL_REWARD);
                $ms_count    = get_user_custom_setting($referrer_id, 'milestone_count',  $s['referral_milestone_count']  ?? REFERRAL_MILESTONE_COUNT);
                $ms_reward   = get_user_custom_setting($referrer_id, 'milestone_reward', $s['referral_milestone_reward'] ?? REFERRAL_MILESTONE_REWARD);

                create_user($uid, $call['from']['first_name'], $call['from']['username'] ?? null, $referrer_id);
                add_user_balance($referrer_id, $ref_reward);
                increment_user_referrals($referrer_id);

                $new_count = get_user_data($referrer_id)['referrals'] ?? 0;
                if ($ms_count > 0 && ($new_count % $ms_count === 0)) {
                    add_user_balance($referrer_id, $ms_reward);
                    send_message($referrer_id, "🎉 Milestone Bonus!\n\nआपने {$ms_count} referrals complete किए हैं!\nबोनस: ₹{$ms_reward}");
                }
                send_message($referrer_id, "🎉 New Referral!\n\nआपका एक friend बॉट में join कर गया!\nरिवॉर्ड: ₹{$ref_reward}\nTotal Referrals: {$new_count}");

                $bonus = $s['default_welcome_bonus'] ?? DEFAULT_WELCOME_BONUS;
                add_user_balance($uid, $bonus);
                clear_pending_referral($uid);
                log_activity($uid,'new_user_registered',['referred_by'=>$referrer_id,'welcome_bonus'=>$bonus]);
            } else {
                $bonus = $s['default_welcome_bonus'] ?? DEFAULT_WELCOME_BONUS;
                create_user($uid, $call['from']['first_name'], $call['from']['username'] ?? null);
                add_user_balance($uid, $bonus);
                log_activity($uid,'new_user_registered',['referred_by'=>null,'welcome_bonus'=>$bonus]);
            }
        }

        $success = $lang === 'hindi'
            ? "✅ बधाई हो! आपने सभी चैनल्स join कर लिए हैं।\n\nअब आप बॉट का उपयोग कर सकते हैं। /start दबाएं"
            : "✅ Congratulations! You have joined all required channels.\n\nYou can now use the bot. Press /start";

        answer_callback_query($call['id'], '✅ Verification successful!');
        edit_message_text($cid, $mid, $success);
        log_activity($uid,'channel_membership_verified',['channels'=>count($all_channels)]);
    } else {
        $fail = $lang === 'hindi'
            ? "❌ आपने अभी तक सभी चैनल्स join नहीं किए हैं।\n\nकृपया नीचे दिए गए चैनल्स को join करें:\n\n"
            : "❌ You haven't joined all channels yet.\n\nPlease join the following channels:\n\n";
        foreach ($not_joined as $i => $ch) $fail .= ($i+1) . ". {$ch['name']} (@{$ch['username']})\n";
        $fail .= $lang === 'hindi' ? "\nजoin करने के बाद फिर से 'Check Membership' दबाएं" : "\nAfter joining, click 'Check Membership' again";

        answer_callback_query($call['id'], '❌ Please join all channels first');
        edit_message_text($cid, $mid, $fail, ['reply_markup' => create_join_channels_keyboard($not_joined)]);
    }
}

function handle_language_selection(array $call): void {
    $uid  = $call['from']['id'];
    $cid  = $call['message']['chat']['id'];
    $mid  = $call['message']['message_id'];
    $lang = str_replace('lang_', '', $call['data']);
    set_user_language($uid, $lang);
    edit_message_text($cid, $mid, get_message($lang,'language_changed'));
    send_message($uid, get_message($lang,'menu_text'));
    log_activity($uid,'language_changed',['language'=>$lang]);
}

function handle_category_selection(array $call): void {
    $uid      = $call['from']['id'];
    $cid      = $call['message']['chat']['id'];
    $mid      = $call['message']['message_id'];
    $lang     = get_user_language($uid);
    $category = substr($call['data'], strlen('category_'));

    if (is_user_blocked($uid)) { answer_callback_query($call['id'], get_message($lang,'user_blocked')); return; }

    $tasks = get_tasks_by_category($category, $uid);
    if (!$tasks) { answer_callback_query($call['id'], '❌ No tasks available in this category'); return; }

    $rows = [];
    foreach ($tasks as $t) {
        $rows[] = [['text' => "📝 {$t['title']} | 💰 ₹{$t['reward']}", 'callback_data' => 'view_task_' . $t['id']]];
    }
    $rows[] = [['text' => '🔙 Back to Categories', 'callback_data' => 'back_to_categories']];

    edit_message_text($cid, $mid, get_message($lang,'task_list_header'), ['reply_markup' => make_inline_keyboard($rows)]);
    log_activity($uid,'category_selected',['category'=>$category,'tasks_count'=>count($tasks)]);
}

function handle_back_to_categories(array $call): void {
    $uid  = $call['from']['id'];
    $cid  = $call['message']['chat']['id'];
    $mid  = $call['message']['message_id'];
    $lang = get_user_language($uid);
    $cats = get_task_categories();
    edit_message_text($cid, $mid, get_message($lang,'select_category'), ['reply_markup' => create_category_keyboard($cats)]);
}

function handle_view_task_callback(array $call): void {
    $uid     = $call['from']['id'];
    $cid     = $call['message']['chat']['id'];
    $mid     = $call['message']['message_id'];
    $lang    = get_user_language($uid);
    $task_id = substr($call['data'], strlen('view_task_'));

    if (is_user_blocked($uid)) { answer_callback_query($call['id'], get_message($lang,'user_blocked')); return; }

    $tasks = get_bot_data()['tasks'] ?? [];
    $task  = null;
    foreach ($tasks as $t) { if ($t['id'] === $task_id) { $task = $t; break; } }
    if (!$task) { answer_callback_query($call['id'], '❌ Task not found.'); return; }

    $ud = get_user_data($uid);
    if (in_array($task_id, $ud['completed_tasks'] ?? [])) {
        answer_callback_query($call['id'], '✅ You have already completed this task.');
        return;
    }

    set_user_current_task($uid, $task_id);
    edit_message_text($cid, $mid, get_message($lang,'task_assigned', [
        'title'       => $task['title'],
        'description' => $task['description'],
        'link'        => $task['link'],
        'reward'      => $task['reward'],
    ]));
    log_activity($uid,'task_selected',['task_id'=>$task_id]);
}

function handle_verification_callbacks(array $call): void {
    $data = $call['data'];
    $cid  = $call['message']['chat']['id'];
    $mid  = $call['message']['message_id'];

    if (!is_admin($call['from']['id'])) return;

    if (str_starts_with($data, 'approve_withdrawal_')) {
        $req_id = substr($data, strlen('approve_withdrawal_'));
        $bd     = get_bot_data();
        $req    = null;
        foreach ($bd['withdrawal_requests'] ?? [] as $r) { if ($r['id'] === $req_id) { $req = $r; break; } }
        if (!$req) { edit_message_text($cid, $mid, '❌ Withdrawal request not found'); return; }

        update_withdrawal_request_status($req_id, 'approved');
        edit_message_text($cid, $mid, "✅ **Withdrawal Approved**\n\n👤 User: {$req['user_id']}\n💰 Amount: ₹{$req['amount']}\n💳 UPI ID: {$req['upi_id']}\n✨ Payment approved");
        send_message($req['user_id'], "✅ **निकासी स्वीकृत**\n\n💰 राशि: ₹{$req['amount']}\n💳 UPI ID: {$req['upi_id']}\n✨ पेमेंट 24-48 घंटे में आपके खाते में आ जाएगी!");
        log_activity(ADMIN_ID,'withdrawal_approved',['request_id'=>$req_id,'user_id'=>$req['user_id'],'amount'=>$req['amount']]);

    } elseif (str_starts_with($data, 'reject_withdrawal_')) {
        $req_id = substr($data, strlen('reject_withdrawal_'));
        $bd     = get_bot_data();
        $req    = null;
        foreach ($bd['withdrawal_requests'] ?? [] as $r) { if ($r['id'] === $req_id) { $req = $r; break; } }
        if (!$req) { edit_message_text($cid, $mid, '❌ Withdrawal request not found'); return; }

        add_user_balance($req['user_id'], $req['amount']);
        update_withdrawal_request_status($req_id, 'rejected');
        edit_message_text($cid, $mid, "❌ **Withdrawal Rejected**\n\nUser: {$req['user_id']}\nAmount: ₹{$req['amount']}\nStatus: Rejected and refunded");
        send_message($req['user_id'], "❌ **निकासी अस्वीकृत**\n\n💰 राशि: ₹{$req['amount']}\n💸 राशि वापस आपके बैलेंस में जोड़ दी गई है");
        log_activity(ADMIN_ID,'withdrawal_rejected',['request_id'=>$req_id,'user_id'=>$req['user_id'],'amount'=>$req['amount']]);

    } else {
        // approve_USERID_TASKID / reject_USERID_TASKID / block_USERID
        $parts   = explode('_', $data, 3);
        $action  = $parts[0];
        $uid     = (int)$parts[1];
        $task_id = $parts[2] ?? null;

        if ($action === 'approve' && $task_id) {
            $tasks = get_bot_data()['tasks'] ?? [];
            $task  = null;
            foreach ($tasks as $t) { if ($t['id'] === $task_id) { $task = $t; break; } }
            if (!$task) { edit_message_text($cid, $mid, '❌ Task not found'); return; }

            add_user_balance($uid, $task['reward']);
            add_completed_task($uid, $task_id);
            clear_user_current_task($uid);

            // Increment completed_count
            $bd = get_bot_data();
            foreach ($bd['tasks'] as &$t) {
                if ($t['id'] === $task_id) { $t['completed_count'] = ($t['completed_count'] ?? 0) + 1; break; }
            }
            save_bot_data($bd);

            edit_message_caption($cid, $mid, "✅ **Task Approved**\n\nUser: {$uid}\nTask: {$task['title']}\nReward: ₹{$task['reward']}\nStatus: Approved");
            send_message($uid, "✅ **कार्य स्वीकृत / Task Approved**\n\n🎯 कार्य: {$task['title']}\n💰 रिवॉर्ड: ₹{$task['reward']}\n✨ आपके खाते में राशि जोड़ दी गई है!");
            log_activity($uid,'task_approved',['task_id'=>$task_id,'reward'=>$task['reward'],'approved_by'=>ADMIN_ID]);

        } elseif ($action === 'reject' && $task_id) {
            $tasks = get_bot_data()['tasks'] ?? [];
            $task  = null;
            foreach ($tasks as $t) { if ($t['id'] === $task_id) { $task = $t; break; } }
            if (!$task) { edit_message_text($cid, $mid, '❌ Task not found'); return; }

            clear_user_current_task($uid);
            edit_message_caption($cid, $mid, "❌ **Task Rejected**\n\nUser: {$uid}\nTask: {$task['title']}\nStatus: Rejected");
            send_message($uid, "❌ **कार्य अस्वीकृत / Task Rejected**\n\n🎯 कार्य: {$task['title']}\n⚠️ कृपया सही स्क्रीनशॉट के साथ पुनः प्रयास करें");
            log_activity($uid,'task_rejected',['task_id'=>$task_id,'rejected_by'=>ADMIN_ID]);

        } elseif ($action === 'block') {
            block_user($uid);
            edit_message_caption($cid, $mid, "🚫 **User Blocked**\n\nUser ID: {$uid}\nStatus: Blocked by admin");
            send_message($uid, "🚫 **खाता बंद / Account Blocked**\n\nआपका खाता नकली स्क्रीनशॉट भेजने के कारण बंद कर दिया गया है।");
            log_activity($uid,'user_blocked',['blocked_by'=>ADMIN_ID]);
        }
    }
}

// ===========================================================================
//  ADMIN PANEL
// ===========================================================================

function admin_panel_keyboard(): array {
    return make_inline_keyboard([
        [
            ['text' => '💸 Withdrawal Requests', 'callback_data' => 'admin_withdrawals'],
            ['text' => '🎯 Manage Tasks',         'callback_data' => 'admin_tasks'],
        ],
        [
            ['text' => '📊 User Statistics',   'callback_data' => 'admin_stats'],
            ['text' => '💰 Adjust Balance',    'callback_data' => 'admin_adjust_balance'],
        ],
        [
            ['text' => '🚫 Block/Unblock User', 'callback_data' => 'admin_block_user'],
            ['text' => '📨 Message Center',     'callback_data' => 'admin_message_center'],
        ],
        [
            ['text' => '🔗 Referral Settings', 'callback_data' => 'admin_referral_settings'],
            ['text' => '⚙️ Bot Settings',      'callback_data' => 'admin_global_settings'],
        ],
        [['text' => '📢 Manage Channels', 'callback_data' => 'admin_channels']],
        [['text' => '🔄 Refresh Panel',   'callback_data' => 'admin_refresh']],
    ]);
}

function admin_panel_text(): string {
    return "🔧 **Admin Panel**\n\nSelect an option:\n\n💸 Withdrawal Requests - Manage user withdrawals\n🎯 Manage Tasks - Add/Edit tasks\n📊 User Statistics - View all user stats\n💰 Adjust Balance - Add/deduct user balance\n🚫 Block/Unblock - Block or unblock users\n📨 Message Center - Broadcast messages\n🔗 Referral Settings - Per-user referral settings\n⚙️ Bot Settings - Global bot settings\n📢 Manage Channels - Add/Remove required channels\n🔄 Refresh Panel - Refresh this panel";
}

function admin_panel(array $msg): void {
    if (!is_admin($msg['from']['id'])) return;
    send_message($msg['chat']['id'], admin_panel_text(), ['reply_markup' => admin_panel_keyboard()]);
}

function handle_admin_callbacks(array $call): void {
    $uid  = $call['from']['id'];
    $cid  = $call['message']['chat']['id'];
    $mid  = $call['message']['message_id'];
    $data = $call['data'];

    if (!is_admin($uid)) return;

    // --- Refresh / Back ---
    if ($data === 'admin_refresh' || $data === 'admin_back') {
        edit_message_text($cid, $mid, admin_panel_text(), ['reply_markup' => admin_panel_keyboard()]);

    // --- Stats / Users list ---
    } elseif ($data === 'admin_stats' || $data === 'admin_users_list') {
        show_users_page($cid, $mid, 0, 10);

    } elseif (str_starts_with($data, 'admin_page_')) {
        $page = (int)substr($data, strlen('admin_page_'));
        show_users_page($cid, $mid, $page, 10);

    } elseif (str_starts_with($data, 'admin_view_user_')) {
        show_user_details($cid, $mid, (int)substr($data, strlen('admin_view_user_')));

    } elseif (str_starts_with($data, 'admin_edit_user_')) {
        show_user_edit_options($cid, $mid, (int)substr($data, strlen('admin_edit_user_')));

    // --- Withdrawal Requests ---
    } elseif ($data === 'admin_withdrawals') {
        $bd      = get_bot_data();
        $pending = array_filter($bd['withdrawal_requests'] ?? [], fn($w) => ($w['status'] ?? '') === 'pending');
        $pending = array_values($pending);
        if (!$pending) {
            $kb = make_inline_keyboard([[['text'=>'🔙 Back','callback_data'=>'admin_refresh']]]);
            edit_message_text($cid, $mid, '✅ कोई pending withdrawal नहीं है', ['reply_markup' => $kb]);
            return;
        }
        $msg_text = "💸 **Pending Withdrawals** (" . count($pending) . ")\n\n";
        foreach (array_slice($pending, 0, 5) as $w) {
            $msg_text .= "User: {$w['user_id']}\nAmount: ₹{$w['amount']}\nUPI: {$w['upi_id']}\n\n";
        }
        $kb = make_inline_keyboard([[['text'=>'🔙 Back','callback_data'=>'admin_refresh']]]);
        edit_message_text($cid, $mid, $msg_text, ['reply_markup' => $kb]);

    // --- Tasks ---
    } elseif ($data === 'admin_tasks') {
        show_task_management($cid, $mid);

    } elseif ($data === 'admin_task_add') {
        $res = edit_message_text($cid, $mid, '➕ **Add New Task**\n\n📝 Task का Title enter करें:');
        set_admin_state($uid, ['action'=>'task_add_title','message_id'=>$mid,'task_data'=>[]]);

    } elseif (str_starts_with($data, 'admin_task_view_')) {
        show_task_view($cid, $mid, (int)substr($data, strlen('admin_task_view_')));

    } elseif (str_starts_with($data, 'admin_task_toggle_')) {
        $task_id = substr($data, strlen('admin_task_toggle_'));
        $bd = get_bot_data();
        foreach ($bd['tasks'] as &$t) {
            if ($t['id'] === $task_id) {
                $t['active'] = !($t['active'] ?? true);
                save_bot_data($bd);
                $status = $t['active'] ? 'Active' : 'Inactive';
                answer_callback_query($call['id'], "✅ Task is now $status!");
                if ($t['active']) {
                    broadcast_notification("🔔 **New Task Available!**\n\n📋 {$t['title']}\n💰 Reward: ₹{$t['reward']}\n\nGet task now: /tasks");
                }
                break;
            }
        }
        show_task_management($cid, $mid);

    } elseif (str_starts_with($data, 'admin_task_delete_')) {
        $task_id = substr($data, strlen('admin_task_delete_'));
        $bd = get_bot_data();
        $bd['tasks'] = array_values(array_filter($bd['tasks'], fn($t) => $t['id'] !== $task_id));
        save_bot_data($bd);
        answer_callback_query($call['id'], '✅ Task deleted!');
        show_task_management($cid, $mid);

    } elseif (str_starts_with($data, 'admin_task_edit_title_')) {
        $tid = substr($data, strlen('admin_task_edit_title_'));
        edit_message_text($cid, $mid, '📝 नया Task Title enter करें:');
        set_admin_state($uid, ['action'=>'task_edit_title','task_id'=>$tid,'message_id'=>$mid]);

    } elseif (str_starts_with($data, 'admin_task_edit_desc_')) {
        $tid = substr($data, strlen('admin_task_edit_desc_'));
        edit_message_text($cid, $mid, '📄 नया Task Description enter करें:');
        set_admin_state($uid, ['action'=>'task_edit_desc','task_id'=>$tid,'message_id'=>$mid]);

    } elseif (str_starts_with($data, 'admin_task_edit_link_')) {
        $tid = substr($data, strlen('admin_task_edit_link_'));
        edit_message_text($cid, $mid, '🔗 नया Task Link enter करें:');
        set_admin_state($uid, ['action'=>'task_edit_link','task_id'=>$tid,'message_id'=>$mid]);

    } elseif (str_starts_with($data, 'admin_task_edit_reward_')) {
        $tid = substr($data, strlen('admin_task_edit_reward_'));
        edit_message_text($cid, $mid, '💰 नया Task Reward enter करें (रुपये में):');
        set_admin_state($uid, ['action'=>'task_edit_reward','task_id'=>$tid,'message_id'=>$mid]);

    } elseif (str_starts_with($data, 'admin_task_edit_qty_')) {
        $tid = substr($data, strlen('admin_task_edit_qty_'));
        edit_message_text($cid, $mid, '📊 नया Task Quantity enter करें:');
        set_admin_state($uid, ['action'=>'task_edit_qty','task_id'=>$tid,'message_id'=>$mid]);

    } elseif (str_starts_with($data, 'admin_task_edit_category_')) {
        $tid = substr($data, strlen('admin_task_edit_category_'));
        edit_message_text($cid, $mid, "📂 **Edit Task Category**\n\nAvailable categories:\n1️⃣ Download & Register\n2️⃣ Join Telegram Channel\n3️⃣ Follow Social Media\n4️⃣ Referral Tasks\n5️⃣ General\n\nया कोई अन्य category का नाम type करें:");
        set_admin_state($uid, ['action'=>'task_edit_category','task_id'=>$tid,'message_id'=>$mid]);

    } elseif (str_starts_with($data, 'admin_task_edit_')) {
        $tid = substr($data, strlen('admin_task_edit_'));
        show_task_edit($cid, $mid, $tid);

    // --- Manage categories ---
    } elseif ($data === 'admin_manage_categories') {
        show_categories_management($cid, $mid);

    } elseif (str_starts_with($data, 'admin_edit_category_')) {
        $cat = substr($data, strlen('admin_edit_category_'));
        show_category_edit($cid, $mid, $cat);

    } elseif (str_starts_with($data, 'admin_rename_category_')) {
        $cat = substr($data, strlen('admin_rename_category_'));
        edit_message_text($cid, $mid, "📝 **Rename Category**\n\nCurrent name: $cat\n\nEnter new category name:");
        set_admin_state($uid, ['action'=>'rename_category','old_category'=>$cat,'message_id'=>$mid]);

    } elseif (str_starts_with($data, 'admin_move_category_')) {
        $cat = substr($data, strlen('admin_move_category_'));
        $bd  = get_bot_data();
        $cnt = 0;
        foreach ($bd['tasks'] as &$t) { if (($t['category']??'General') === $cat) { $t['category'] = 'General'; $cnt++; } }
        save_bot_data($bd);
        answer_callback_query($call['id'], "✅ Moved $cnt tasks to General");
        show_categories_management($cid, $mid);

    } elseif (str_starts_with($data, 'admin_delete_all_category_')) {
        $cat = substr($data, strlen('admin_delete_all_category_'));
        $bd  = get_bot_data();
        $before = count($bd['tasks']);
        $bd['tasks'] = array_values(array_filter($bd['tasks'], fn($t) => ($t['category']??'General') !== $cat));
        save_bot_data($bd);
        $deleted = $before - count($bd['tasks']);
        answer_callback_query($call['id'], "✅ Deleted $deleted tasks");
        show_categories_management($cid, $mid);

    // --- Block user ---
    } elseif ($data === 'admin_block_user') {
        $res = edit_message_text($cid, $mid, '🔍 User ID enter करें जिसे block/unblock करना है:');
        set_admin_state($uid, ['action'=>'search_user_for_block','message_id'=>$mid]);

    } elseif (str_starts_with($data, 'admin_block_')) {
        $target = (int)substr($data, strlen('admin_block_'));
        block_user($target);
        answer_callback_query($call['id'], "✅ User $target blocked!");
        edit_message_text($cid, $mid, "🚫 User $target has been blocked");
        send_message($target, '🚫 आपका account admin द्वारा block कर दिया गया है।');
        log_activity(ADMIN_ID,'user_blocked_by_admin',['user_id'=>$target]);

    } elseif (str_starts_with($data, 'admin_unblock_')) {
        $target = (int)substr($data, strlen('admin_unblock_'));
        unblock_user($target);
        answer_callback_query($call['id'], "✅ User $target unblocked!");
        edit_message_text($cid, $mid, "✅ User $target has been unblocked");
        send_message($target, '✅ आपका account unblock कर दिया गया है। अब आप bot use कर सकते हैं।');
        log_activity(ADMIN_ID,'user_unblocked_by_admin',['user_id'=>$target]);

    // --- Adjust balance ---
    } elseif ($data === 'admin_adjust_balance') {
        $res = edit_message_text($cid, $mid, '🔍 User ID enter करें जिसका balance adjust करना है:');
        set_admin_state($uid, ['action'=>'search_user_for_balance','message_id'=>$mid]);

    } elseif (str_starts_with($data, 'admin_add_balance_')) {
        $target = (int)substr($data, strlen('admin_add_balance_'));
        edit_message_text($cid, $mid, "💰 User $target के balance में add करने के लिए amount enter करें:");
        set_admin_state($uid, ['action'=>'add_balance','user_id'=>$target,'message_id'=>$mid]);

    } elseif (str_starts_with($data, 'admin_deduct_balance_')) {
        $target = (int)substr($data, strlen('admin_deduct_balance_'));
        edit_message_text($cid, $mid, "💸 User $target के balance से deduct करने के लिए amount enter करें:");
        set_admin_state($uid, ['action'=>'deduct_balance','user_id'=>$target,'message_id'=>$mid]);

    // --- Referral settings ---
    } elseif ($data === 'admin_referral_settings') {
        $res = edit_message_text($cid, $mid, '🔍 User ID enter करें जिसके referral settings change करने हैं:');
        set_admin_state($uid, ['action'=>'search_user_for_referral','message_id'=>$mid]);

    } elseif (str_starts_with($data, 'admin_set_ref_reward_')) {
        $target = (int)substr($data, strlen('admin_set_ref_reward_'));
        edit_message_text($cid, $mid, "💰 User $target के लिए Referral Reward enter करें:\n\n(रुपये में, या 'default' type करें)");
        set_admin_state($uid, ['action'=>'set_ref_reward','user_id'=>$target,'message_id'=>$mid]);

    } elseif (str_starts_with($data, 'admin_set_milestone_count_')) {
        $target = (int)substr($data, strlen('admin_set_milestone_count_'));
        edit_message_text($cid, $mid, "🎯 User $target के लिए Milestone Count enter करें:");
        set_admin_state($uid, ['action'=>'set_milestone_count','user_id'=>$target,'message_id'=>$mid]);

    } elseif (str_starts_with($data, 'admin_set_milestone_reward_')) {
        $target = (int)substr($data, strlen('admin_set_milestone_reward_'));
        edit_message_text($cid, $mid, "🎁 User $target के लिए Milestone Reward enter करें:");
        set_admin_state($uid, ['action'=>'set_milestone_reward','user_id'=>$target,'message_id'=>$mid]);

    } elseif (str_starts_with($data, 'admin_set_welcome_bonus_')) {
        $target = (int)substr($data, strlen('admin_set_welcome_bonus_'));
        edit_message_text($cid, $mid, "🎉 User $target के लिए Welcome Bonus enter करें:");
        set_admin_state($uid, ['action'=>'set_welcome_bonus','user_id'=>$target,'message_id'=>$mid]);

    // --- Global settings ---
    } elseif ($data === 'admin_global_settings') {
        show_global_settings($cid, $mid);

    } elseif ($data === 'admin_edit_global_min_withdrawal') {
        edit_message_text($cid, $mid, '💸 सभी users के लिए Minimum Withdrawal amount enter करें (रुपये में):');
        set_admin_state($uid, ['action'=>'edit_global_min_withdrawal','message_id'=>$mid]);

    } elseif ($data === 'admin_edit_global_ref_reward') {
        edit_message_text($cid, $mid, '🔗 सभी users के लिए Referral Reward enter करें (रुपये में):');
        set_admin_state($uid, ['action'=>'edit_global_ref_reward','message_id'=>$mid]);

    } elseif ($data === 'admin_edit_global_milestone_count') {
        edit_message_text($cid, $mid, '🎯 सभी users के लिए Milestone Count enter करें:');
        set_admin_state($uid, ['action'=>'edit_global_milestone_count','message_id'=>$mid]);

    } elseif ($data === 'admin_edit_global_milestone_reward') {
        edit_message_text($cid, $mid, '🎁 सभी users के लिए Milestone Reward enter करें (रुपये में):');
        set_admin_state($uid, ['action'=>'edit_global_milestone_reward','message_id'=>$mid]);

    } elseif ($data === 'admin_edit_global_welcome_bonus') {
        edit_message_text($cid, $mid, '🎉 सभी users के लिए Welcome Bonus enter करें (रुपये में):');
        set_admin_state($uid, ['action'=>'edit_global_welcome_bonus','message_id'=>$mid]);

    // --- Message center ---
    } elseif ($data === 'admin_message_center') {
        $msg_txt = "📨 **Message Center**\n\nChoose message type:\n\n👤 **Single User** - Send message to specific user\n📢 **Broadcast** - Send message to all users";
        $kb = make_inline_keyboard([
            [['text'=>'👤 Send to Single User',      'callback_data'=>'admin_msg_single']],
            [['text'=>'📢 Broadcast to All Users',   'callback_data'=>'admin_msg_broadcast']],
            [['text'=>'🔙 Back',                     'callback_data'=>'admin_refresh']],
        ]);
        edit_message_text($cid, $mid, $msg_txt, ['reply_markup'=>$kb]);

    } elseif ($data === 'admin_msg_single') {
        edit_message_text($cid, $mid, '👤 **Send Message to Single User**\n\nUser ID enter करें:');
        set_admin_state($uid, ['action'=>'msg_single_get_user','message_id'=>$mid]);

    } elseif ($data === 'admin_msg_broadcast') {
        edit_message_text($cid, $mid, '📢 **Broadcast Message**\n\nवह message type करें जो सभी users को भेजना है:');
        set_admin_state($uid, ['action'=>'msg_broadcast_get_message','message_id'=>$mid]);

    // --- Channels ---
    } elseif ($data === 'admin_channels') {
        show_channels_management($cid, $mid);

    } elseif ($data === 'admin_channel_add') {
        edit_message_text($cid, $mid, "➕ **Add Required Channel**\n\n📝 Send in format:\n`channel_username|channel_name`\n\nExample:\n`myawesomechannel|My Awesome Channel`\n\n⚠️ Channel must be public and bot must be admin.");
        set_admin_state($uid, ['action'=>'channel_add_details','message_id'=>$mid]);

    } elseif (str_starts_with($data, 'admin_channel_remove_')) {
        $ch_username = substr($data, strlen('admin_channel_remove_'));
        [$ok, $rmsg] = remove_required_channel($ch_username);
        answer_callback_query($call['id'], $ok ? '✅ Channel removed!' : "❌ $rmsg");
        log_activity($uid, 'channel_removed', ['channel_username'=>$ch_username]);
        show_channels_management($cid, $mid);
    }
}

// ===========================================================================
//  ADMIN INPUT HANDLER
// ===========================================================================

function handle_admin_input(array $msg): void {
    $uid   = $msg['from']['id'];
    $cid   = $msg['chat']['id'];
    $text  = trim($msg['text'] ?? '');
    $state = get_admin_state($uid);
    if (!$state) return;

    $action = $state['action'] ?? '';

    // --- UPI from regular user ---
    if ($action === 'awaiting_upi') {
        process_upi_id($msg, $state['balance'] ?? 0);
        return;
    }

    if (!is_admin($uid)) return;

    // --- Admin actions ---
    if ($action === 'search_user_for_block') {
        $target = (int)$text;
        if ($target && user_exists($target)) {
            $ud  = get_user_data($target);
            $blk = is_user_blocked($target);
            $kb  = make_inline_keyboard([[
                ['text' => $blk ? '✅ Unblock User' : '🚫 Block User',
                 'callback_data' => ($blk ? 'admin_unblock_' : 'admin_block_') . $target],
            ],[
                ['text' => '🔙 Back', 'callback_data' => 'admin_refresh'],
            ]]);
            $status = $blk ? '🚫 Blocked' : '✅ Active';
            edit_message_text($cid, $state['message_id'], "🚫 **Block/Unblock User**\n\nUser ID: `$target`\nName: " . ($ud['first_name']??'N/A') . "\nStatus: $status\n\nChoose action:", ['reply_markup'=>$kb]);
        } else {
            send_message($cid, "❌ User ID $target not found");
        }
        clear_admin_state($uid);

    } elseif ($action === 'search_user_for_balance') {
        $target = (int)$text;
        if ($target && user_exists($target)) {
            $ud = get_user_data($target);
            $kb = make_inline_keyboard([[
                ['text'=>'➕ Add Balance',    'callback_data'=>"admin_add_balance_$target"],
                ['text'=>'➖ Deduct Balance', 'callback_data'=>"admin_deduct_balance_$target"],
            ],[
                ['text'=>'🔙 Back','callback_data'=>'admin_refresh'],
            ]]);
            edit_message_text($cid, $state['message_id'], "💰 **Adjust Balance**\n\nUser ID: `$target`\nName: " . ($ud['first_name']??'N/A') . "\nCurrent Balance: ₹" . ($ud['balance']??0) . "\n\nChoose action:", ['reply_markup'=>$kb]);
        } else {
            send_message($cid, "❌ User ID not found");
        }
        clear_admin_state($uid);

    } elseif ($action === 'search_user_for_referral') {
        $target = (int)$text;
        if ($target && user_exists($target)) {
            show_user_edit_options($cid, $state['message_id'], $target);
        } else {
            send_message($cid, "❌ User ID not found");
        }
        clear_admin_state($uid);

    } elseif ($action === 'add_balance') {
        $amount = (float)$text;
        $target = $state['user_id'];
        add_user_balance($target, $amount);
        send_message($cid, "✅ User $target के balance में ₹$amount add हो गया");
        log_activity($uid,'admin_add_balance',['user_id'=>$target,'amount'=>$amount]);
        clear_admin_state($uid);

    } elseif ($action === 'deduct_balance') {
        $amount = (float)$text;
        $target = $state['user_id'];
        deduct_user_balance($target, $amount);
        send_message($cid, "✅ User $target के balance से ₹$amount deduct हो गया");
        log_activity($uid,'admin_deduct_balance',['user_id'=>$target,'amount'=>$amount]);
        clear_admin_state($uid);

    } elseif ($action === 'set_ref_reward') {
        $target = $state['user_id'];
        if (strtolower($text) === 'default') {
            set_user_custom_setting($target,'referral_reward',null);
            send_message($cid, "✅ User $target का Referral Reward default पर set हो गया");
        } else {
            $amount = (float)$text;
            set_user_custom_setting($target,'referral_reward',$amount);
            send_message($cid, "✅ User $target का Referral Reward ₹$amount set हो गया");
        }
        clear_admin_state($uid);

    } elseif ($action === 'set_milestone_count') {
        $target = $state['user_id'];
        if (strtolower($text) === 'default') {
            set_user_custom_setting($target,'milestone_count',null);
            send_message($cid, "✅ Default पर set हो गया");
        } else {
            set_user_custom_setting($target,'milestone_count',(int)$text);
            send_message($cid, "✅ Milestone Count " . (int)$text . " set हो गया");
        }
        clear_admin_state($uid);

    } elseif ($action === 'set_milestone_reward') {
        $target = $state['user_id'];
        if (strtolower($text) === 'default') {
            set_user_custom_setting($target,'milestone_reward',null);
            send_message($cid, "✅ Default पर set हो गया");
        } else {
            set_user_custom_setting($target,'milestone_reward',(float)$text);
            send_message($cid, "✅ Milestone Reward ₹$text set हो गया");
        }
        clear_admin_state($uid);

    } elseif ($action === 'set_welcome_bonus') {
        $target = $state['user_id'];
        if (strtolower($text) === 'default') {
            set_user_custom_setting($target,'welcome_bonus',null);
            send_message($cid, "✅ Default पर set हो गया");
        } else {
            set_user_custom_setting($target,'welcome_bonus',(float)$text);
            send_message($cid, "✅ Welcome Bonus ₹$text set हो गया");
        }
        clear_admin_state($uid);

    } elseif ($action === 'edit_global_min_withdrawal') {
        $amount = (float)$text;
        $bd = get_bot_data(); $bd['settings']['min_withdrawal'] = $amount; save_bot_data($bd);
        send_message($cid, "✅ Minimum Withdrawal ₹$amount set हो गया!");
        clear_admin_state($uid);

    } elseif ($action === 'edit_global_ref_reward') {
        $amount = (float)$text;
        $bd = get_bot_data(); $bd['settings']['referral_reward'] = $amount; save_bot_data($bd);
        send_message($cid, "✅ Referral Reward ₹$amount set हो गया!");
        [$ok,$fail] = broadcast_notification("🔔 **Referral Reward Updated!**\n\n💰 New reward: ₹$amount per referral");
        send_message($cid, "📢 Notification sent!\n✅ Success: $ok\n❌ Failed: $fail");
        clear_admin_state($uid);

    } elseif ($action === 'edit_global_milestone_count') {
        $count = (int)$text;
        $bd = get_bot_data(); $bd['settings']['referral_milestone_count'] = $count; save_bot_data($bd);
        send_message($cid, "✅ Milestone Count $count set हो गया!");
        [$ok,$fail] = broadcast_notification("🔔 **Milestone Updated!**\n\n🎯 New milestone: Every $count referrals");
        send_message($cid, "📢 Notification sent!\n✅ Success: $ok\n❌ Failed: $fail");
        clear_admin_state($uid);

    } elseif ($action === 'edit_global_milestone_reward') {
        $amount = (float)$text;
        $bd = get_bot_data(); $bd['settings']['referral_milestone_reward'] = $amount; save_bot_data($bd);
        send_message($cid, "✅ Milestone Reward ₹$amount set हो गया!");
        [$ok,$fail] = broadcast_notification("🔔 **Milestone Reward Updated!**\n\n🏆 New bonus: ₹$amount");
        send_message($cid, "📢 Notification sent!\n✅ Success: $ok\n❌ Failed: $fail");
        clear_admin_state($uid);

    } elseif ($action === 'edit_global_welcome_bonus') {
        $amount = (float)$text;
        $bd = get_bot_data(); $bd['settings']['default_welcome_bonus'] = $amount; save_bot_data($bd);
        send_message($cid, "✅ Welcome Bonus ₹$amount set हो गया!");
        [$ok,$fail] = broadcast_notification("🔔 **Welcome Bonus Updated!**\n\n🎁 New users get ₹$amount bonus!");
        send_message($cid, "📢 Notification sent!\n✅ Success: $ok\n❌ Failed: $fail");
        clear_admin_state($uid);

    } elseif ($action === 'msg_single_get_user') {
        $target = (int)$text;
        if ($target && user_exists($target)) {
            $ud = get_user_data($target);
            send_message($cid, "✅ User मिल गया!\n\n👤 ID: $target\n📝 Name: " . ($ud['first_name']??'N/A') . "\n\nअब वह message type करें जो इस user को भेजना है:");
            set_admin_state($uid, ['action'=>'msg_single_send','user_id'=>$target]);
        } else {
            send_message($cid, "❌ User ID not found.");
            clear_admin_state($uid);
        }

    } elseif ($action === 'msg_single_send') {
        $target = $state['user_id'];
        send_message($target, "📩 **Message from Admin**\n\n$text");
        send_message($cid, "✅ Message sent to User $target!");
        log_activity($uid,'admin_message_single',['user_id'=>$target,'message'=>substr($text,0,100)]);
        clear_admin_state($uid);

    } elseif ($action === 'msg_broadcast_get_message') {
        $users = get_all_users();
        send_message($cid, "📢 Broadcast शुरू हो रहा है...\n\n👥 Total Users: " . count($users) . "\n⏳ कृपया थोड़ा wait करें...");
        $ok = $fail = $blocked = 0;
        foreach ($users as $uid_str => $ud) {
            $tuid = (int)$uid_str;
            if (is_user_blocked($tuid)) { $blocked++; continue; }
            $res = send_message($tuid, "📢 **Broadcast Message**\n\n$text");
            $res ? $ok++ : $fail++;
            usleep(50000);
        }
        send_message($cid, "✅ **Broadcast Complete!**\n\n📊 Statistics:\n• Total Users: " . count($users) . "\n• ✅ Sent: $ok\n• ❌ Failed: $fail\n• 🚫 Blocked: $blocked");
        log_activity($uid,'admin_broadcast',['total'=>count($users),'success'=>$ok,'failed'=>$fail,'blocked'=>$blocked]);
        clear_admin_state($uid);

    } elseif ($action === 'channel_add_details') {
        $parts = explode('|', $text, 2);
        if (count($parts) !== 2 || !trim($parts[0]) || !trim($parts[1])) {
            send_message($cid, "❌ Invalid format!\n\nकृपया सही format में भेजें:\n`channel_username|channel_name`");
            clear_admin_state($uid);
            return;
        }
        [$ok, $rmsg] = add_required_channel(trim($parts[0]), trim($parts[1]));
        if ($ok) {
            send_message($cid, "✅ Channel Added!\n\n📢 " . trim($parts[1]) . "\n@" . ltrim(trim($parts[0]),'@') . "\n\n⚠️ Bot must be admin in channel!\n✅ Users need to join to use bot.");
            log_activity($uid,'channel_added',['channel_username'=>trim($parts[0]),'channel_name'=>trim($parts[1])]);
        } else {
            send_message($cid, "❌ $rmsg");
        }
        clear_admin_state($uid);

    // --- Task add flow ---
    } elseif ($action === 'task_add_title') {
        $state['task_data']['title'] = $text;
        $state['action'] = 'task_add_desc';
        set_admin_state($uid, $state);
        send_message($cid, '📄 अब Task का Description enter करें:');

    } elseif ($action === 'task_add_desc') {
        $state['task_data']['description'] = $text;
        $state['action'] = 'task_add_link';
        set_admin_state($uid, $state);
        send_message($cid, '🔗 अब Task का Link enter करें:');

    } elseif ($action === 'task_add_link') {
        $state['task_data']['link'] = $text;
        $state['action'] = 'task_add_reward';
        set_admin_state($uid, $state);
        send_message($cid, '💰 अब Task का Reward enter करें (रुपये में):');

    } elseif ($action === 'task_add_reward') {
        $state['task_data']['reward'] = (float)$text;
        $state['action'] = 'task_add_qty';
        set_admin_state($uid, $state);
        send_message($cid, '📊 अब Task की Quantity enter करें (कितने users कर सकते हैं):');

    } elseif ($action === 'task_add_qty') {
        $state['task_data']['quantity'] = (int)$text;
        $state['action'] = 'task_add_category';
        set_admin_state($uid, $state);
        send_message($cid, "📂 **Select Task Category**\n\nAvailable categories:\n1️⃣ Download & Register\n2️⃣ Join Telegram Channel\n3️⃣ Follow Social Media\n4️⃣ Referral Tasks\n5️⃣ General\n\nया कोई अन्य category का नाम type करें:");

    } elseif ($action === 'task_add_category') {
        $state['task_data']['category']        = $text;
        $state['task_data']['id']              = gen_uuid();
        $state['task_data']['active']          = true;
        $state['task_data']['completed_count'] = 0;
        $state['task_data']['created_at']      = time();
        $bd = get_bot_data();
        $bd['tasks'][] = $state['task_data'];
        save_bot_data($bd);
        $td = $state['task_data'];
        send_message($cid, "✅ Task successfully created!\n\n📝 Title: {$td['title']}\n📄 Description: {$td['description']}\n🔗 Link: {$td['link']}\n💰 Reward: ₹{$td['reward']}\n📊 Quantity: {$td['quantity']}\n📂 Category: {$td['category']}");
        [$ok,$fail] = broadcast_notification("🔔 **New Task Available!**\n\n📋 {$td['title']}\n📂 Category: {$td['category']}\n💰 Reward: ₹{$td['reward']}\n\nGet task now: /tasks");
        send_message($cid, "📢 Notification sent!\n✅ Success: $ok\n❌ Failed: $fail");
        log_activity($uid,'admin_task_added',['task_id'=>$td['id'],'title'=>$td['title'],'category'=>$td['category'],'reward'=>$td['reward']]);
        clear_admin_state($uid);

    // --- Task edit flow ---
    } elseif ($action === 'task_edit_title') {
        update_task_field($state['task_id'], 'title', $text);
        send_message($cid, "✅ Task title updated to: $text");
        log_activity($uid,'admin_task_edited',['task_id'=>$state['task_id'],'field'=>'title','new_value'=>$text]);
        clear_admin_state($uid);

    } elseif ($action === 'task_edit_desc') {
        update_task_field($state['task_id'], 'description', $text);
        send_message($cid, "✅ Task description updated!");
        log_activity($uid,'admin_task_edited',['task_id'=>$state['task_id'],'field'=>'description']);
        clear_admin_state($uid);

    } elseif ($action === 'task_edit_link') {
        update_task_field($state['task_id'], 'link', $text);
        send_message($cid, "✅ Task link updated to: $text");
        log_activity($uid,'admin_task_edited',['task_id'=>$state['task_id'],'field'=>'link']);
        clear_admin_state($uid);

    } elseif ($action === 'task_edit_reward') {
        update_task_field($state['task_id'], 'reward', (float)$text);
        send_message($cid, "✅ Task reward updated to: ₹$text");
        log_activity($uid,'admin_task_edited',['task_id'=>$state['task_id'],'field'=>'reward','new_value'=>(float)$text]);
        clear_admin_state($uid);

    } elseif ($action === 'task_edit_qty') {
        update_task_field($state['task_id'], 'quantity', (int)$text);
        send_message($cid, "✅ Task quantity updated to: $text");
        log_activity($uid,'admin_task_edited',['task_id'=>$state['task_id'],'field'=>'quantity','new_value'=>(int)$text]);
        clear_admin_state($uid);

    } elseif ($action === 'task_edit_category') {
        update_task_field($state['task_id'], 'category', $text);
        send_message($cid, "✅ Task category updated to: $text");
        log_activity($uid,'admin_task_edited',['task_id'=>$state['task_id'],'field'=>'category','new_value'=>$text]);
        clear_admin_state($uid);

    // --- Category rename ---
    } elseif ($action === 'rename_category') {
        $old_cat = $state['old_category'];
        $new_cat = $text;
        if (!$new_cat || $old_cat === $new_cat) {
            send_message($cid, '❌ Invalid category name.');
            clear_admin_state($uid);
            return;
        }
        $bd = get_bot_data();
        $cnt = 0;
        foreach ($bd['tasks'] as &$t) {
            if (($t['category']??'General') === $old_cat) { $t['category'] = $new_cat; $cnt++; }
        }
        save_bot_data($bd);
        send_message($cid, "✅ Category Renamed!\n\n📝 Old name: $old_cat\n📝 New name: $new_cat\n📊 Tasks updated: $cnt");
        log_activity($uid,'admin_category_renamed',['old'=>$old_cat,'new'=>$new_cat,'tasks_updated'=>$cnt]);
        clear_admin_state($uid);
    }
}

// ===========================================================================
//  ADMIN UI HELPERS
// ===========================================================================

function show_users_page(int $cid, int $mid, int $page, int $per_page): void {
    $users    = get_all_users();
    $list     = array_keys($users);
    $total    = count($list);
    $pages    = max(1, (int)ceil($total / $per_page));
    $start    = $page * $per_page;
    $slice    = array_slice($list, $start, $per_page);

    $msg = "👥 **All Users** (Page " . ($page+1) . "/$pages)\n\n";
    $rows = [];
    foreach ($slice as $uid_str) {
        $ud   = $users[$uid_str];
        $name = $ud['first_name'] ?? 'Unknown';
        $bal  = $ud['balance']    ?? 0;
        $done = count($ud['completed_tasks'] ?? []);
        $rows[] = [['text' => "$name (ID: $uid_str) - ₹$bal | $done tasks", 'callback_data' => "admin_view_user_$uid_str"]];
    }

    $nav = [];
    if ($page > 0)       $nav[] = ['text' => '◀️ Previous', 'callback_data' => 'admin_page_' . ($page-1)];
    if ($page < $pages-1)$nav[] = ['text' => 'Next ▶️',    'callback_data' => 'admin_page_' . ($page+1)];
    if ($nav) $rows[] = $nav;
    $rows[] = [['text'=>'🔙 Back to Menu','callback_data'=>'admin_back']];

    edit_message_text($cid, $mid, $msg, ['reply_markup' => make_inline_keyboard($rows)]);
}

function show_user_details(int $cid, int $mid, int $target): void {
    $ud = get_user_data($target);
    if (!$ud) { edit_message_text($cid, $mid, '❌ User not found'); return; }

    $bd = get_bot_data();
    $s  = $bd['settings'] ?? [];

    $ref_rew   = get_user_custom_setting($target,'referral_reward', null);
    $ms_count  = get_user_custom_setting($target,'milestone_count', null);
    $ms_rew    = get_user_custom_setting($target,'milestone_reward', null);
    $wb        = get_user_custom_setting($target,'welcome_bonus', null);

    $ref_rew_d  = $ref_rew  !== null ? "₹$ref_rew (Custom)"  : '₹' . ($s['referral_reward']          ?? REFERRAL_REWARD)          . ' (Default)';
    $ms_cnt_d   = $ms_count !== null ? "$ms_count (Custom)"   :       ($s['referral_milestone_count']  ?? REFERRAL_MILESTONE_COUNT)  . ' (Default)';
    $ms_rew_d   = $ms_rew   !== null ? "₹$ms_rew (Custom)"   : '₹' . ($s['referral_milestone_reward'] ?? REFERRAL_MILESTONE_REWARD) . ' (Default)';
    $wb_d       = $wb       !== null ? "₹$wb (Custom)"       : '₹' . ($s['default_welcome_bonus']    ?? DEFAULT_WELCOME_BONUS)    . ' (Default)';

    $join_date = date('Y-m-d H:i', $ud['joined_at'] ?? 0);

    $msg = "👤 **User Details**\n\n**Basic Info:**\n• ID: `$target`\n• Name: " . ($ud['first_name']??'N/A') . "\n• Username: @" . ($ud['username']??'N/A') . "\n• Language: " . ($ud['language']??'hindi') . "\n• Joined: $join_date\n\n**Balance & Earnings:**\n• Current Balance: ₹" . ($ud['balance']??0) . "\n• Total Earnings: ₹" . ($ud['total_earnings']??0) . "\n\n**Activity:**\n• Completed Tasks: " . count($ud['completed_tasks']??[]) . "\n• Referrals: " . ($ud['referrals']??0) . "\n• Referred By: " . ($ud['referred_by']??'None') . "\n\n**Custom Settings:**\n• Referral Reward: $ref_rew_d\n• Milestone Count: $ms_cnt_d\n• Milestone Reward: $ms_rew_d\n• Welcome Bonus: $wb_d";

    $kb = make_inline_keyboard([
        [['text'=>'✏️ Edit Settings','callback_data'=>"admin_edit_user_$target"]],
        [['text'=>'🔙 Back','callback_data'=>'admin_users_list']],
    ]);
    edit_message_text($cid, $mid, $msg, ['reply_markup'=>$kb]);
}

function show_user_edit_options(int $cid, int $mid, int $target): void {
    $kb = make_inline_keyboard([
        [['text'=>'💰 Set Referral Reward',  'callback_data'=>"admin_set_ref_reward_$target"]],
        [['text'=>'🎯 Set Milestone Count',  'callback_data'=>"admin_set_milestone_count_$target"]],
        [['text'=>'🎁 Set Milestone Reward', 'callback_data'=>"admin_set_milestone_reward_$target"]],
        [['text'=>'🎉 Set Welcome Bonus',    'callback_data'=>"admin_set_welcome_bonus_$target"]],
        [['text'=>'➕ Add Balance',          'callback_data'=>"admin_add_balance_$target"]],
        [['text'=>'➖ Deduct Balance',       'callback_data'=>"admin_deduct_balance_$target"]],
        [['text'=>'🔙 Back',                 'callback_data'=>"admin_view_user_$target"]],
    ]);
    edit_message_text($cid, $mid, "✏️ **Edit User Settings**\n\nUser ID: `$target`\n\nक्या edit करना चाहते हैं?", ['reply_markup'=>$kb]);
}

function show_task_management(int $cid, int $mid): void {
    $bd    = get_bot_data();
    $tasks = $bd['tasks'] ?? [];
    $active   = array_filter($tasks, fn($t) => $t['active'] ?? true);
    $inactive = array_filter($tasks, fn($t) => !($t['active'] ?? true));

    $msg = "🎯 **Task Management**\n\n📋 Total Tasks: " . count($tasks) . "\n✅ Active: " . count($active) . "\n❌ Inactive: " . count($inactive) . "\n\n";
    foreach (array_slice($tasks, 0, 5) as $i => $t) {
        $st = ($t['active']??true) ? '✅' : '❌';
        $msg .= ($i+1) . ". $st {$t['title']}\n   Reward: ₹{$t['reward']} | Done: " . ($t['completed_count']??0) . "/" . ($t['quantity']??999999) . "\n\n";
    }

    $rows = [[
        ['text'=>'➕ Add New Task',      'callback_data'=>'admin_task_add'],
        ['text'=>'📂 Manage Categories', 'callback_data'=>'admin_manage_categories'],
    ]];
    if ($tasks) $rows[] = [['text'=>'📋 View All Tasks','callback_data'=>'admin_task_view_0']];
    $rows[] = [['text'=>'🔙 Back','callback_data'=>'admin_refresh']];
    edit_message_text($cid, $mid, $msg, ['reply_markup'=>make_inline_keyboard($rows)]);
}

function show_task_view(int $cid, int $mid, int $page): void {
    $bd    = get_bot_data();
    $tasks = $bd['tasks'] ?? [];
    $per   = 5;
    $total = max(1,(int)ceil(count($tasks)/$per));
    $slice = array_slice($tasks, $page*$per, $per);

    $msg = "📋 **All Tasks** (Page " . ($page+1) . "/$total)\n\n";
    foreach ($slice as $i => $t) {
        $st = ($t['active']??true) ? '✅ Active' : '❌ Inactive';
        $msg .= "**" . ($page*$per+$i+1) . ". {$t['title']}**\n   Status: $st\n   Reward: ₹{$t['reward']}\n   Completed: " . ($t['completed_count']??0) . "/" . ($t['quantity']??999999) . "\n   Link: " . substr($t['link'],0,30) . "...\n\n";
    }

    $rows = [];
    foreach ($slice as $t) {
        $rows[] = [
            ['text'=>'✏️ Edit',   'callback_data'=>'admin_task_edit_' . $t['id']],
            ['text'=>'🔄 Toggle', 'callback_data'=>'admin_task_toggle_' . $t['id']],
            ['text'=>'🗑 Delete', 'callback_data'=>'admin_task_delete_' . $t['id']],
        ];
    }
    $nav = [];
    if ($page > 0)       $nav[] = ['text'=>'⬅️ Previous', 'callback_data'=>'admin_task_view_' . ($page-1)];
    if ($page < $total-1)$nav[] = ['text'=>'➡️ Next',     'callback_data'=>'admin_task_view_' . ($page+1)];
    if ($nav) $rows[] = $nav;
    $rows[] = [['text'=>'🔙 Back to Tasks','callback_data'=>'admin_tasks']];
    edit_message_text($cid, $mid, $msg, ['reply_markup'=>make_inline_keyboard($rows)]);
}

function show_task_edit(int $cid, int $mid, string $task_id): void {
    $tasks = get_bot_data()['tasks'] ?? [];
    foreach ($tasks as $t) {
        if ($t['id'] !== $task_id) continue;
        $msg = "✏️ **Edit Task**\n\n📝 Title: {$t['title']}\n📄 Description: {$t['description']}\n🔗 Link: {$t['link']}\n💰 Reward: ₹{$t['reward']}\n📊 Quantity: " . ($t['quantity']??999999) . "\n📂 Category: " . ($t['category']??'General') . "\n✅ Status: " . (($t['active']??true)?'Active':'Inactive') . "\n\nSelect what to edit:";
        $kb = make_inline_keyboard([
            [
                ['text'=>'📝 Title',       'callback_data'=>"admin_task_edit_title_$task_id"],
                ['text'=>'📄 Description', 'callback_data'=>"admin_task_edit_desc_$task_id"],
            ],
            [
                ['text'=>'🔗 Link',   'callback_data'=>"admin_task_edit_link_$task_id"],
                ['text'=>'💰 Reward', 'callback_data'=>"admin_task_edit_reward_$task_id"],
            ],
            [
                ['text'=>'📊 Quantity', 'callback_data'=>"admin_task_edit_qty_$task_id"],
                ['text'=>'📂 Category', 'callback_data'=>"admin_task_edit_category_$task_id"],
            ],
            [['text'=>'🔙 Back','callback_data'=>'admin_task_view_0']],
        ]);
        edit_message_text($cid, $mid, $msg, ['reply_markup'=>$kb]);
        return;
    }
    edit_message_text($cid, $mid, '❌ Task not found');
}

function show_categories_management(int $cid, int $mid): void {
    $cats = get_task_categories();
    $msg  = "📂 **Task Categories Management**\n\nAvailable Categories:\n\n";
    foreach ($cats as $i => $cat) {
        $cnt  = count(get_tasks_by_category($cat));
        $msg .= ($i+1) . ". $cat ($cnt tasks)\n";
    }
    if (!$cats) $msg .= "No categories found yet.\n";
    $rows = [];
    foreach ($cats as $cat) {
        $rows[] = [['text'=>"📝 Edit: $cat",'callback_data'=>'admin_edit_category_' . $cat]];
    }
    $rows[] = [['text'=>'🔙 Back to Tasks','callback_data'=>'admin_tasks']];
    edit_message_text($cid, $mid, $msg, ['reply_markup'=>make_inline_keyboard($rows)]);
}

function show_category_edit(int $cid, int $mid, string $cat): void {
    $tasks = get_tasks_by_category($cat);
    $msg   = "📝 **Edit Category: $cat**\n\n📊 Tasks: " . count($tasks) . "\n\n**Tasks:**\n";
    foreach ($tasks as $i => $t) $msg .= ($i+1) . ". {$t['title']}\n   Reward: ₹{$t['reward']}\n";
    $kb = make_inline_keyboard([
        [['text'=>'✏️ Rename Category', 'callback_data'=>'admin_rename_category_' . $cat]],
        [['text'=>'🗑 Delete Category', 'callback_data'=>'admin_delete_category_' . $cat]],
        [['text'=>'🔙 Back to Categories','callback_data'=>'admin_manage_categories']],
    ]);
    edit_message_text($cid, $mid, $msg, ['reply_markup'=>$kb]);
}

function show_channels_management(int $cid, int $mid): void {
    $channels = get_required_channels();
    $msg = "📢 **Manage Required Channels**\n\n📋 Total Channels: " . count($channels) . "\n\n";
    foreach ($channels as $i => $ch) $msg .= ($i+1) . ". **{$ch['name']}**\n   @{$ch['username']}\n\n";
    if (!$channels) $msg .= "⚠️ No required channels set\n\n";
    $rows = [[['text'=>'➕ Add Channel','callback_data'=>'admin_channel_add']]];
    foreach ($channels as $ch) {
        $rows[] = [['text'=>"🗑 Remove {$ch['name']}",'callback_data'=>'admin_channel_remove_' . $ch['username']]];
    }
    $rows[] = [['text'=>'🔙 Back','callback_data'=>'admin_refresh']];
    edit_message_text($cid, $mid, $msg, ['reply_markup'=>make_inline_keyboard($rows)]);
}

function show_global_settings(int $cid, int $mid): void {
    $bd = get_bot_data();
    $s  = $bd['settings'] ?? [];
    $msg = "⚙️ **Global Default Settings**\n\n💸 Min Withdrawal: ₹" . ($s['min_withdrawal']??MINIMUM_WITHDRAWAL) . "\n🔗 Referral Reward: ₹" . ($s['referral_reward']??REFERRAL_REWARD) . "\n🎯 Milestone Count: " . ($s['referral_milestone_count']??REFERRAL_MILESTONE_COUNT) . "\n🎁 Milestone Reward: ₹" . ($s['referral_milestone_reward']??REFERRAL_MILESTONE_REWARD) . "\n🎉 Welcome Bonus: ₹" . ($s['default_welcome_bonus']??DEFAULT_WELCOME_BONUS) . "\n\nℹ️ These are default values for ALL users.";
    $kb = make_inline_keyboard([
        [['text'=>'💸 Edit Min Withdrawal',   'callback_data'=>'admin_edit_global_min_withdrawal']],
        [['text'=>'🔗 Edit Referral Reward',  'callback_data'=>'admin_edit_global_ref_reward']],
        [['text'=>'🎯 Edit Milestone Count',  'callback_data'=>'admin_edit_global_milestone_count']],
        [['text'=>'🎁 Edit Milestone Reward', 'callback_data'=>'admin_edit_global_milestone_reward']],
        [['text'=>'🎉 Edit Welcome Bonus',    'callback_data'=>'admin_edit_global_welcome_bonus']],
        [['text'=>'🔙 Back',                  'callback_data'=>'admin_back']],
    ]);
    edit_message_text($cid, $mid, $msg, ['reply_markup'=>$kb]);
}

// --- Task field helper ---
function update_task_field(string $task_id, string $field, $value): void {
    $bd = get_bot_data();
    foreach ($bd['tasks'] as &$t) {
        if ($t['id'] === $task_id) { $t[$field] = $value; break; }
    }
    save_bot_data($bd);
}

// --- UUID generator ---
function gen_uuid(): string {
    return sprintf('%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
        mt_rand(0,0xffff), mt_rand(0,0xffff),
        mt_rand(0,0xffff),
        mt_rand(0,0x0fff)|0x4000,
        mt_rand(0,0x3fff)|0x8000,
        mt_rand(0,0xffff), mt_rand(0,0xffff), mt_rand(0,0xffff)
    );
}
