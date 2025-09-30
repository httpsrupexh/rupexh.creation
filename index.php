<?php
// Enable error reporting for debugging
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Define the path for composer autoload
require_once __DIR__ . '/vendor/autoload.php';

// Bot configuration from environment variables with fallbacks
$BOT_TOKEN = getenv('BOT_TOKEN') ?: "8327595453:AAEhtWxGI8-jZff3A5uWENSr6Xb9SAc2LVE";
$CHANNEL_ID = getenv('CHANNEL_ID') ?: -1002734198370;
$CHANNEL_LINK = getenv('CHANNEL_LINK') ?: "https://t.me/+6jJq_C_dzExiNDg1";
$SIGMA_KEY = getenv('SIGMA_KEY') ?: "15DxKINGOFNOBITGxysc9dlv";
$MOD_LINK = getenv('MOD_LINK') ?: "https://t.me/c/2734198370/37";
$WEBHOOK_URL = getenv('WEBHOOK_URL');

// Storage files
$USERS_FILE = __DIR__ . '/users.json';
$ERROR_LOG = __DIR__ . '/error.log';

// Initialize users.json if it doesn't exist
if (!file_exists($USERS_FILE)) {
    file_put_contents($USERS_FILE, json_encode([]));
    chmod($USERS_FILE, 0644);
}

// Initialize error log if it doesn't exist
if (!file_exists($ERROR_LOG)) {
    file_put_contents($ERROR_LOG, '');
    chmod($ERROR_LOG, 0666);
}

/**
 * Log error messages to error log file
 * @param string $message The error message to log
 */
function log_error($message) {
    global $ERROR_LOG;
    $timestamp = date('Y-m-d H:i:s');
    $log_message = "[{$timestamp}] ERROR: {$message}\n";
    file_put_contents($ERROR_LOG, $log_message, FILE_APPEND | LOCK_EX);
}

/**
 * Get chat data from JSON storage
 * @return array Chat data array
 */
function get_chat_data() {
    global $USERS_FILE;
    try {
        if (!file_exists($USERS_FILE)) {
            return [];
        }
        $data = file_get_contents($USERS_FILE);
        if ($data === false) {
            log_error("Failed to read users.json file");
            return [];
        }
        $decoded = json_decode($data, true);
        return is_array($decoded) ? $decoded : [];
    } catch (Exception $e) {
        log_error("Error reading chat data: " . $e->getMessage());
        return [];
    }
}

/**
 * Save chat data to JSON storage
 * @param array $data Chat data to save
 */
function save_chat_data($data) {
    global $USERS_FILE;
    try {
        $json_data = json_encode($data, JSON_PRETTY_PRINT);
        if ($json_data === false) {
            log_error("Failed to encode JSON data");
            return false;
        }
        $result = file_put_contents($USERS_FILE, $json_data, LOCK_EX);
        if ($result === false) {
            log_error("Failed to write to users.json");
            return false;
        }
        return true;
    } catch (Exception $e) {
        log_error("Error saving chat data: " . $e->getMessage());
        return false;
    }
}

/**
 * Send request to Telegram API
 * @param string $method Telegram API method
 * @param array $parameters Method parameters
 * @return array API response
 */
function send_telegram_request($method, $parameters) {
    global $BOT_TOKEN;
    
    $url = "https://api.telegram.org/bot{$BOT_TOKEN}/{$method}";
    
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($parameters));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Content-Type: application/json',
        'Content-Length: ' . strlen(json_encode($parameters))
    ]);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    
    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    
    if (curl_error($ch)) {
        $error_msg = curl_error($ch);
        curl_close($ch);
        log_error("cURL Error: {$error_msg}");
        return ['ok' => false, 'error' => $error_msg];
    }
    
    curl_close($ch);
    
    if ($http_code !== 200) {
        log_error("HTTP Error: {$http_code}, Response: {$response}");
        return ['ok' => false, 'http_code' => $http_code];
    }
    
    $decoded_response = json_decode($response, true);
    if ($decoded_response === null) {
        log_error("Invalid JSON response: {$response}");
        return ['ok' => false, 'error' => 'Invalid JSON response'];
    }
    
    return $decoded_response;
}

/**
 * Send message to Telegram chat
 * @param int $chat_id Chat ID
 * @param string $text Message text
 * @param array|null $reply_markup Reply markup for buttons
 * @return array API response
 */
function send_message($chat_id, $text, $reply_markup = null) {
    $parameters = [
        'chat_id' => $chat_id,
        'text' => $text,
        'parse_mode' => 'HTML'
    ];
    
    if ($reply_markup !== null) {
        $parameters['reply_markup'] = $reply_markup;
    }
    
    return send_telegram_request('sendMessage', $parameters);
}

/**
 * Delete a message from Telegram chat
 * @param int $chat_id Chat ID
 * @param int $message_id Message ID to delete
 * @return array API response
 */
function delete_message($chat_id, $message_id) {
    $parameters = [
        'chat_id' => $chat_id,
        'message_id' => $message_id
    ];
    
    return send_telegram_request('deleteMessage', $parameters);
}

/**
 * Get chat member information
 * @param int $chat_id Chat ID
 * @param int $user_id User ID
 * @return array API response
 */
function get_chat_member($chat_id, $user_id) {
    $parameters = [
        'chat_id' => $chat_id,
        'user_id' => $user_id
    ];
    
    return send_telegram_request('getChatMember', $parameters);
}

/**
 * Answer callback query
 * @param string $callback_query_id Callback query ID
 * @param string $text Text to show
 * @return array API response
 */
function answer_callback_query($callback_query_id, $text) {
    $parameters = [
        'callback_query_id' => $callback_query_id,
        'text' => $text
    ];
    
    return send_telegram_request('answerCallbackQuery', $parameters);
}

/**
 * Set webhook URL
 * @param string $url Webhook URL
 * @return array API response
 */
function set_webhook($url) {
    $parameters = [
        'url' => $url,
        'drop_pending_updates' => true
    ];
    
    return send_telegram_request('setWebhook', $parameters);
}

/**
 * Delete webhook
 * @return array API response
 */
function delete_webhook() {
    return send_telegram_request('deleteWebhook', ['drop_pending_updates' => true]);
}

// Handle webhook setup via GET request
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    if (isset($_GET['setup'])) {
        // Setup webhook
        if ($WEBHOOK_URL) {
            $webhook_url = $WEBHOOK_URL . '/webhook';
            $result = set_webhook($webhook_url);
            header('Content-Type: application/json');
            echo json_encode([
                'action' => 'webhook_setup',
                'webhook_url' => $webhook_url,
                'result' => $result
            ]);
        } else {
            header('Content-Type: application/json');
            echo json_encode([
                'error' => 'WEBHOOK_URL environment variable not set',
                'available_endpoints' => [
                    'GET /?setup=1 - Setup webhook',
                    'GET /?remove=1 - Remove webhook',
                    'GET /?info=1 - Bot info',
                    'POST /webhook - Telegram webhook endpoint'
                ]
            ]);
        }
        exit;
    }
    
    if (isset($_GET['remove'])) {
        // Remove webhook
        $result = delete_webhook();
        header('Content-Type: application/json');
        echo json_encode([
            'action' => 'webhook_removed',
            'result' => $result
        ]);
        exit;
    }
    
    if (isset($_GET['info'])) {
        // Show bot information
        $chat_data = get_chat_data();
        header('Content-Type: application/json');
        echo json_encode([
            'status' => 'online',
            'bot_token_set' => !empty($BOT_TOKEN),
            'channel_id' => $CHANNEL_ID,
            'webhook_url_set' => !empty($WEBHOOK_URL),
            'stored_chats_count' => count($chat_data),
            'timestamp' => date('Y-m-d H:i:s')
        ]);
        exit;
    }
    
    if (isset($_GET['test'])) {
        // Test message to specific chat
        if (isset($_GET['chat_id'])) {
            $chat_id = $_GET['chat_id'];
            $result = send_message($chat_id, "🤖 Bot test message from webhook!\n\nTimestamp: " . date('Y-m-d H:i:s'));
            header('Content-Type: application/json');
            echo json_encode([
                'action' => 'test_message',
                'chat_id' => $chat_id,
                'result' => $result
            ]);
        } else {
            header('Content-Type: application/json');
            echo json_encode([
                'error' => 'chat_id parameter required for test',
                'usage' => '/?test=1&chat_id=YOUR_CHAT_ID'
            ]);
        }
        exit;
    }
    
    // Default response for GET requests
    header('Content-Type: text/html; charset=utf-8');
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Telegram Bot - RUPEXH CREATION</title>
        <style>
            body {
                font-family: Arial, sans-serif;
                max-width: 800px;
                margin: 0 auto;
                padding: 20px;
                background-color: #f5f5f5;
            }
            .container {
                background: white;
                padding: 30px;
                border-radius: 10px;
                box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            }
            h1 {
                color: #333;
                text-align: center;
            }
            .status {
                background: #e8f5e8;
                padding: 15px;
                border-radius: 5px;
                margin: 20px 0;
            }
            .endpoints {
                background: #f0f8ff;
                padding: 15px;
                border-radius: 5px;
                margin: 20px 0;
            }
            code {
                background: #f4f4f4;
                padding: 2px 5px;
                border-radius: 3px;
                font-family: monospace;
            }
            .btn {
                display: inline-block;
                padding: 10px 20px;
                margin: 5px;
                background: #007bff;
                color: white;
                text-decoration: none;
                border-radius: 5px;
            }
            .btn:hover {
                background: #0056b3;
            }
        </style>
    </head>
    <body>
        <div class="container">
            <h1>🤖 Telegram Bot - RUPEXH CREATION</h1>
            
            <div class="status">
                <h3>🟢 Bot Status: Online</h3>
                <p><strong>Bot Token:</strong> <?php echo !empty($BOT_TOKEN) ? '✅ Set' : '❌ Not set'; ?></p>
                <p><strong>Channel ID:</strong> <?php echo $CHANNEL_ID; ?></p>
                <p><strong>Webhook URL:</strong> <?php echo !empty($WEBHOOK_URL) ? '✅ Set' : '❌ Not set'; ?></p>
                <p><strong>Server Time:</strong> <?php echo date('Y-m-d H:i:s'); ?></p>
            </div>
            
            <div class="endpoints">
                <h3>🔗 Available Endpoints:</h3>
                <ul>
                    <li><code>GET <a href="/?setup=1">/?setup=1</a></code> - Setup webhook</li>
                    <li><code>GET <a href="/?remove=1">/?remove=1</a></code> - Remove webhook</li>
                    <li><code>GET <a href="/?info=1">/?info=1</a></code> - Bot information</li>
                    <li><code>POST /webhook</code> - Telegram webhook endpoint</li>
                </ul>
            </div>
            
            <div style="text-align: center; margin-top: 20px;">
                <a href="/?setup=1" class="btn">Setup Webhook</a>
                <a href="/?info=1" class="btn">Bot Info</a>
            </div>
        </div>
    </body>
    </html>
    <?php
    exit;
}

// Main webhook handler for POST requests
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Get the input data from Telegram
    $input = file_get_contents('php://input');
    $update = json_decode($input, true);
    
    // Log the incoming update for debugging
    file_put_contents($ERROR_LOG, "[" . date('Y-m-d H:i:s') . "] INCOMING: " . $input . "\n", FILE_APPEND | LOCK_EX);
    
    if (!$update) {
        log_error("Invalid JSON received from Telegram");
        http_response_code(400);
        echo 'Invalid JSON';
        exit;
    }
    
    // Handle message updates
    if (isset($update['message'])) {
        $message = $update['message'];
        $chat_id = $message['chat']['id'];
        $text = isset($message['text']) ? $message['text'] : '';
        
        if ($text === '/start') {
            // Create inline keyboard markup
            $keyboard = [
                'inline_keyboard' => [
                    [
                        ['text' => '📢 Join Channel', 'url' => $CHANNEL_LINK],
                        ['text' => '✅ Verify', 'callback_data' => 'verify']
                    ]
                ]
            ];
            
            // Send welcome message with buttons
            $sent_message = send_message(
                $chat_id,
                "🫶🏻 𝙒𝙀𝙇𝘾𝙊𝙈𝙀 𝙏𝙊 𝙍𝙐𝙋𝙀𝙓𝙃 𝘾𝙍𝙀𝘼𝙏𝙄𝙊𝙉 𝘽𝙊𝙋  🫶🏻\n\n" .
                "⚠️ 10 Bando ko bot share karna zaroori hai ⚠️\n\n" .
                "𝘚𝘢𝘢𝘳𝘦 𝘤𝘩𝘢𝘯𝘯𝘦𝘭 𝘫𝘰𝘪𝘯 𝘬𝘢𝘳𝘰 𝘢𝘶𝘳 𝘯𝘪𝘤𝘤𝘩𝘦 𝘷𝘦𝘳𝘪𝘧𝘺 𝘱𝘦 𝘵𝘢𝘱 𝘬𝘢𝘳𝘰 " .
                "𝘵𝘢𝘣𝘩𝘪 𝘧𝘳𝘦𝘦 𝘬𝘦𝘺 𝘮𝘪𝘭𝘦𝘨𝘢 𝘢𝘶𝘳 𝘮𝘰𝘥 𝘢𝘱𝘬 🗿💔",
                $keyboard
            );
            
            // Store the message ID for later deletion
            if (isset($sent_message['result']['message_id'])) {
                $chat_data = get_chat_data();
                $chat_data[$chat_id] = ['verify_message_id' => $sent_message['result']['message_id']];
                save_chat_data($chat_data);
                log_error("Welcome message sent to chat {$chat_id}, message ID: {$sent_message['result']['message_id']}");
            } else {
                log_error("Failed to send welcome message to chat {$chat_id}");
            }
        } else {
            // Handle other messages
            send_message($chat_id, "❌ Galat command!\n👉 Sirf /start bheje.");
        }
    }
    
    // Handle callback query updates (button clicks)
    if (isset($update['callback_query'])) {
        $callback = $update['callback_query'];
        $chat_id = $callback['message']['chat']['id'];
        $user_id = $callback['from']['id'];
        $data = $callback['data'];
        
        if ($data === 'verify') {
            // Check if user is member of the channel
            $member_info = get_chat_member($CHANNEL_ID, $user_id);
            
            if (isset($member_info['ok']) && $member_info['ok']) {
                $status = $member_info['result']['status'];
                $joined = in_array($status, ['member', 'creator', 'administrator', 'restricted']);
                
                if ($joined) {
                    $chat_data = get_chat_data();
                    
                    // Delete welcome message if exists
                    if (isset($chat_data[$chat_id]['verify_message_id'])) {
                        $delete_result = delete_message($chat_id, $chat_data[$chat_id]['verify_message_id']);
                        if (isset($delete_result['ok']) && $delete_result['ok']) {
                            log_error("Deleted welcome message for chat {$chat_id}");
                        } else {
                            log_error("Failed to delete welcome message for chat {$chat_id}");
                        }
                        unset($chat_data[$chat_id]);
                        save_chat_data($chat_data);
                    }
                    
                    // Send final key and mod link
                    $key_message = send_message(
                        $chat_id,
                        "🔱║ 𝙍𝙐𝙋𝙀𝙓𝙃 𝘾𝙍𝙀𝘼𝙏𝙄𝙊𝙉 ║🔱\n\n" .
                        "15𝖣𝖺𝗒𝗌 𝖪𝖾𝗒 — {$SIGMA_KEY}\n\n" .
                        "𝖬𝗈𝖽 — {$MOD_LINK}"
                    );
                    
                    if (isset($key_message['ok']) && $key_message['ok']) {
                        answer_callback_query($callback['id'], "Key + Mod sent ✅");
                        log_error("Key sent to user {$user_id} in chat {$chat_id}");
                    } else {
                        answer_callback_query($callback['id'], "Error sending key");
                        log_error("Failed to send key to user {$user_id} in chat {$chat_id}");
                    }
                } else {
                    answer_callback_query($callback['id'], "❌ Channel join nahi kiya!");
                    send_message($chat_id, "🚫 Pehle channel join karein phir Verify dabaye.");
                    log_error("User {$user_id} not member of channel, chat {$chat_id}");
                }
            } else {
                answer_callback_query($callback['id'], "⚠️ Error checking channel");
                log_error("Error checking channel membership for user {$user_id}");
            }
        }
    }
    
    // Send OK response to Telegram
    http_response_code(200);
    echo 'OK';
    exit;
}

// If reached here, it's an unsupported request method
http_response_code(405);
echo 'Method Not Allowed';
?>