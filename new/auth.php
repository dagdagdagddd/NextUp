<?php

ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');

function mailSettings()
{
    $login = getenv('NEXTUP_SMTP_USER');
    $password = getenv('NEXTUP_SMTP_PASSWORD');
    $folder = getenv('LOCALAPPDATA');
    if (!$login && $folder && is_readable($folder . '/NextUp/smtp.json')) {
        $settings = json_decode(file_get_contents($folder . '/NextUp/smtp.json'), true);
        $login = $settings['email'] ?? '';
        $password = $settings['password'] ?? '';
    }

    $host = getenv('NEXTUP_SMTP_HOST');
    $port = (int) (getenv('NEXTUP_SMTP_PORT') ?: ($host ? 587 : 465));
    if (!$host && filter_var($login, FILTER_VALIDATE_EMAIL)) {
        $domain = strtolower(substr(strrchr($login, '@'), 1));
        $host = match ($domain) {
            'gmail.com', 'googlemail.com' => 'smtp.gmail.com',
            'yandex.ru', 'ya.ru', 'yandex.com', 'yandex.kz', 'yandex.by' => 'smtp.yandex.ru',
            'mail.ru', 'inbox.ru', 'list.ru', 'bk.ru', 'internet.ru' => 'smtp.mail.ru',
            default => ''
        };
    }
    $from = getenv('NEXTUP_SMTP_FROM') ?: $login;

    if (!$host || !$login || !$password || !filter_var($from, FILTER_VALIDATE_EMAIL)) {
        return null;
    }
    $protocol = $port === 465 ? 'smtps' : 'smtp';
    return [
        'url' => "{$protocol}://{$host}:$port",
        'login' => $login,
        'password' => $password,
        'from' => $from
    ];
}

function sendCode($settings, $email, $code, $action)
{
    $from = $settings['from'];
    $purpose = $action === 'register' ? 'регистрации' : 'входа';
    $subject = base64_encode("Код для $purpose в NextUp");
    $message = "From: NextUp <$from>\r\n"
        . "To: <$email>\r\n"
        . "Date: " . date(DATE_RFC2822) . "\r\n"
        . "Subject: =?UTF-8?B?$subject?=\r\n"
        . "MIME-Version: 1.0\r\n"
        . "Content-Type: text/plain; charset=UTF-8\r\n"
        . "Content-Transfer-Encoding: 8bit\r\n\r\n"
        . "Ваш код для $purpose в NextUp: $code\r\n\r\n"
        . "Код действует 10 минут. Никому его не сообщайте.\r\n"
        . "Если вы не запрашивали код, проигнорируйте это письмо.\r\n";

    $curl = curl_init($settings['url']);
    $ready = curl_setopt_array($curl, [
        CURLOPT_USE_SSL => CURLUSESSL_ALL,
        CURLOPT_USERNAME => $settings['login'],
        CURLOPT_PASSWORD => $settings['password'],
        CURLOPT_MAIL_FROM => "<$from>",
        CURLOPT_MAIL_RCPT => ["<$email>"],
        CURLOPT_UPLOAD => true,
        CURLOPT_READFUNCTION => function ($curl, $stream, $size) use (&$message) {
            $part = substr($message, 0, $size);
            $message = substr($message, $size);
            return $part;
        },
        CURLOPT_INFILESIZE => strlen($message),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 15
    ]);
    return $ready && curl_exec($curl) !== false;
}


function connectDatabase()
{
    $host = '127.0.0.1';
    $user = 'root';
    $password = '';
    $port = (int) (getenv('NEXTUP_DB_PORT') ?: 3306);

    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    $link = mysqli_connect($host, $user, $password, null, $port);
    mysqli_set_charset($link, 'utf8mb4');
    mysqli_query($link, 'CREATE DATABASE IF NOT EXISTS nextup
        CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    mysqli_select_db($link, 'nextup');

    $query = 'CREATE TABLE IF NOT EXISTS users (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(60) NOT NULL,
        email VARCHAR(254) NOT NULL UNIQUE,
        password VARCHAR(255) NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    mysqli_query($link, $query);

    $query = 'CREATE TABLE IF NOT EXISTS mail_limits (
        email VARCHAR(254) PRIMARY KEY,
        next_send INT UNSIGNED NOT NULL,
        INDEX (next_send)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    mysqli_query($link, $query);
    return $link;
}

function findUser($link, $email)
{
    $query = 'SELECT id, name, email, password FROM users WHERE email = ?';
    $result = mysqli_execute_query($link, $query, [$email]);
    return mysqli_fetch_assoc($result);
}

function addUser($link, $name, $email, $hash)
{
    $query = 'INSERT INTO users SET name = ?, email = ?, password = ?';
    mysqli_execute_query($link, $query, [$name, $email, $hash]);
    return mysqli_insert_id($link);
}

function reserveMail($link, $email, $nextSend)
{
    mysqli_query($link, 'DELETE FROM mail_limits WHERE next_send <= UNIX_TIMESTAMP()');
    $query = 'INSERT IGNORE INTO mail_limits SET email = ?, next_send = ?';
    mysqli_execute_query($link, $query, [$email, $nextSend]);
    return mysqli_affected_rows($link) === 1;
}

function clearMailLimit($link, $email, $nextSend)
{
    $query = 'DELETE FROM mail_limits WHERE email = ? AND next_send = ?';
    mysqli_execute_query($link, $query, [$email, $nextSend]);
}

session_name('nextup_session');
session_start([
    'use_strict_mode' => true,
    'cookie_httponly' => true,
    'cookie_samesite' => 'Lax',
    'cookie_secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'
]);

$_SESSION['token'] ??= bin2hex(random_bytes(32));
if (isset($_SESSION['pending']) && time() >= max($_SESSION['pending']['until'], $_SESSION['pending']['expires'])) {
    unset($_SESSION['pending']);
}

function respond($message = '')
{
    $pending = $_SESSION['pending'] ?? null;
    echo json_encode([
        'user' => $_SESSION['user'] ?? null,
        'token' => $_SESSION['token'],
        'message' => $message,
        'pending' => $pending ? [
            'email' => $pending['email'],
            'action' => $pending['action'],
            'wait' => max(0, $pending['nextSend'] - time()),
            'expiresIn' => max(0, $pending['expires'] - time()),
            'attempts' => $pending['attempts']
        ] : null
    ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function field($key)
{
    return is_string($_POST[$key] ?? null) ? $_POST[$key] : '';
}

function resetSession()
{
    $_SESSION = [];
    session_regenerate_id(true);
    $_SESSION['token'] = bin2hex(random_bytes(32));
}

function requestCode($link, $pending)
{
    $settings = mailSettings();
    if (!$settings) {
        return 'Отправка писем ещё не настроена. Проверьте настройки SMTP.';
    }

    $email = $pending['email'];
    $nextSend = time() + 60;
    if (!reserveMail($link, $email, $nextSend)) {
        return 'Код уже отправлен. Подождите минуту перед повторным запросом.';
    }

    $code = (string) random_int(100000, 999999);
    $pending['codeHash'] = password_hash($code, PASSWORD_DEFAULT);
    if (!sendCode($settings, $email, $code, $pending['action'])) {
        clearMailLimit($link, $email, $nextSend);
        return 'Не удалось отправить письмо. Проверьте адрес и повторите попытку.';
    }

    $pending['nextSend'] = $nextSend;
    $pending['expires'] = time() + 600;
    $pending['attempts'] = 5;
    $_SESSION['pending'] = $pending;
    return '';
}

function startAuth($action)
{
    $name = trim(field('name'));
    $email = strtolower(trim(field('email')));
    $password = field('password');

    if (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return 'Введите корректный адрес электронной почты.';
    }
    if ($action === 'register' && ($name === '' || mb_strlen($name, 'UTF-8') > 60)) {
        return 'Введите имя длиной от 1 до 60 символов.';
    }
    if (mb_strlen($password, 'UTF-8') < 6 || str_contains($password, "\0")) {
        return 'Введите пароль длиной от 6 символов.';
    }
    if (strlen($password) > 72) {
        return 'Пароль слишком длинный. Допустимо до 72 байт.';
    }

    $link = connectDatabase();
    $user = findUser($link, $email);
    $pending = ['action' => $action, 'email' => $email, 'until' => time() + 1800];

    if ($action === 'register') {
        if ($user) {
            return 'Эта почта уже зарегистрирована. Войдите в аккаунт.';
        }
        $pending['name'] = $name;
        $pending['hash'] = password_hash($password, PASSWORD_DEFAULT);
    } else {
        if (!$user || !password_verify($password, $user['password'])) {
            return 'Неверная почта или пароль.';
        }
        $pending['id'] = $user['id'];
        $pending['hash'] = $user['password'];
        $pending['email'] = $user['email'];
    }

    return requestCode($link, $pending);
}

function verifyCode($pending)
{
    if ($pending['expires'] <= time()) {
        return 'Срок действия кода истёк. Запросите новый.';
    }
    if ($pending['attempts'] <= 0) {
        return 'Попытки закончились. Запросите новый код.';
    }

    $code = trim(field('code'));
    if (!preg_match('/^[0-9]{6}$/D', $code)) {
        return 'Введите шесть цифр из письма.';
    }
    if (!password_verify($code, $pending['codeHash'])) {
        $left = --$_SESSION['pending']['attempts'];
        return $left ? "Неверный код. Осталось попыток: $left." : 'Попытки закончились. Запросите новый код.';
    }

    $link = connectDatabase();
    $email = $pending['email'];
    clearMailLimit($link, $email, $pending['nextSend']);
    if ($pending['action'] === 'register') {

        $name = $pending['name'];
        $id = addUser($link, $name, $email, $pending['hash']);
    } else {
        $user = findUser($link, $email);
        if (!$user || $user['id'] != $pending['id'] || $user['password'] !== $pending['hash']) {
            unset($_SESSION['pending']);
            return 'Данные аккаунта изменились. Войдите заново.';
        }
        $id = $user['id'];
        $name = $user['name'];
    }

    resetSession();
    $_SESSION['user'] = ['id' => $id, 'name' => $name, 'email' => $email];
    return '';
}

function processForm($action)
{
    if (!hash_equals($_SESSION['token'], field('token'))) {
        return 'Сессия истекла. Повторите действие.';
    }
    if ($action === 'logout') {
        resetSession();
        return '';
    }
    if (isset($_SESSION['user'])) {
        return 'Вы уже вошли в аккаунт.';
    }
    if ($action === 'cancel') {
        unset($_SESSION['pending']);
        return '';
    }
    $pending = $_SESSION['pending'] ?? null;
    if ($pending && $action === 'verify') {
        return verifyCode($pending);
    }
    if ($pending && $action === 'resend') {
        if (time() >= $pending['until']) {
            unset($_SESSION['pending']);
            return 'Подтвердите данные заново, чтобы получить код.';
        }
        return requestCode(connectDatabase(), $pending);
    }
    if (!$pending && in_array($action, ['register', 'login'], true)) {
        return startAuth($action);
    }
    return 'Обновите данные и повторите действие.';
}

try {
    respond($_SERVER['REQUEST_METHOD'] === 'POST' ? processForm(field('action')) : '');
} catch (mysqli_sql_exception $error) {
    if ($error->getCode() == 1062) {
        unset($_SESSION['pending']);
        respond('Эта почта уже зарегистрирована. Войдите в аккаунт.');
    }
    error_log('NextUp MySQL: ' . $error->getCode());
    respond('База данных недоступна. Попробуйте ещё раз позже.');
} catch (Throwable $error) {
    error_log('NextUp: ' . get_class($error) . ' in ' . basename($error->getFile()) . ' line ' . $error->getLine());
    respond('Ошибка сервера. Проверьте настройки PHP и SMTP.');
}
