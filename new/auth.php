<?php

header('Content-Type: application/json; charset=utf-8');

function connectDatabase()
{
    $host = '127.0.0.1';
    $user = 'root';
    $password = '';
    $port = 3306;

    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    $link = mysqli_connect($host, $user, $password, null, $port);
    mysqli_set_charset($link, 'utf8mb4');

    mysqli_query($link, 'CREATE DATABASE IF NOT EXISTS nextup
        CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    mysqli_select_db($link, 'nextup');
    mysqli_query($link, 'CREATE TABLE IF NOT EXISTS users (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(60) NOT NULL,
        email VARCHAR(254) NOT NULL UNIQUE,
        password VARCHAR(255) NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');

    return $link;
}

session_name('nextup_session');
session_start([
    'use_strict_mode' => true,
    'cookie_httponly' => true,
    'cookie_samesite' => 'Lax',
    'cookie_secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'
]);

if (empty($_SESSION['token'])) {
    $_SESSION['token'] = bin2hex(random_bytes(32));
}

function respond($message = '')
{
    echo json_encode([
        'user' => $_SESSION['user'] ?? null,
        'token' => $_SESSION['token'],
        'message' => $message
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

function field($key)
{
    if (isset($_POST[$key]) && is_string($_POST[$key])) {
        return $_POST[$key];
    }
    return '';
}

function signIn($id, $name, $email)
{
    session_regenerate_id(true);
    $_SESSION['user'] = ['id' => $id, 'name' => $name, 'email' => $email];
    $_SESSION['token'] = bin2hex(random_bytes(32));
    respond();
}

function processForm($action, $name, $email, $password)
{
    if (!hash_equals($_SESSION['token'], field('token'))) {
        return 'Сессия истекла. Повторите действие.';
    }

    if ($action === 'logout') {
        $_SESSION = [];
        session_regenerate_id(true);
        $_SESSION['token'] = bin2hex(random_bytes(32));
        respond();
    }

    if (isset($_SESSION['user']) || !in_array($action, ['register', 'login'], true)) {
        return 'Обновите страницу и повторите действие.';
    }

    if (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return 'Введите корректный адрес электронной почты.';
    }

    if ($action === 'register' && ($name === '' || mb_strlen($name, 'UTF-8') > 60)) {
        return 'Введите имя длиной от 1 до 60 символов.';
    }

    if (mb_strlen($password, 'UTF-8') < 6 || strpos($password, "\0") !== false) {
        return 'Введите пароль длиной от 6 символов.';
    }
    if (strlen($password) > 72) {
        return 'Пароль слишком длинный. Допустимо до 72 байт.';
    }

    try {
        $link = connectDatabase();

        if ($action === 'register') {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $query = 'INSERT INTO users (name, email, password) VALUES (?, ?, ?)';
            $stmt = mysqli_prepare($link, $query);
            mysqli_stmt_bind_param($stmt, 'sss', $name, $email, $hash);
            mysqli_stmt_execute($stmt);
            signIn(mysqli_insert_id($link), $name, $email);
        }

        $query = 'SELECT id, name, email, password FROM users WHERE email = ?';
        $stmt = mysqli_prepare($link, $query);
        mysqli_stmt_bind_param($stmt, 's', $email);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        $user = mysqli_fetch_assoc($result);

        if ($user && password_verify($password, $user['password'])) {
            signIn($user['id'], $user['name'], $user['email']);
        }
        return 'Неверная почта или пароль.';
    } catch (mysqli_sql_exception $error) {
        if ($error->getCode() == 1062) {
            return 'Эта почта уже зарегистрирована. Войдите в аккаунт.';
        }
        error_log('NextUp MySQL: ' . $error->getCode());
        return 'База данных недоступна. Попробуйте ещё раз позже.';
    }
}

$action = field('action');
$name = trim(field('name'));
$email = strtolower(trim(field('email')));
$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $message = processForm($action, $name, $email, field('password'));
}

respond($message);
