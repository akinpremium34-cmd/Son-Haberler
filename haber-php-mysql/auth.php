<?php
require_once __DIR__ . '/db.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
  session_start();
}

function is_logged_in(): bool {
  return !empty($_SESSION['user_id']);
}

function require_login(): void {
  if (!is_logged_in()) {
    header('Location: admin.php');
    exit;
  }
}

function login(string $username, string $password): bool {
  $pdo = db();
  $stmt = $pdo->prepare('SELECT id, password_hash FROM users WHERE username = ?');
  $stmt->execute([$username]);
  $row = $stmt->fetch();
  if (!$row) return false;
  if (!password_verify($password, $row['password_hash'])) return false;

  $_SESSION['user_id'] = (int)$row['id'];
  $_SESSION['username'] = $username;
  return true;
}

function logout(): void {
  $_SESSION = [];
  if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
      $params['path'], $params['domain'], $params['secure'], $params['httponly']
    );
  }
  session_destroy();
}
