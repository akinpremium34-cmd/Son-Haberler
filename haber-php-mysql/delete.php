<?php
require_once __DIR__ . '/auth.php';
require_login();

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) {
  header('Location: admin.php');
  exit;
}

$pdo = db();
$stmt = $pdo->prepare('SELECT image_path FROM news WHERE id = ?');
$stmt->execute([$id]);
$row = $stmt->fetch();

$del = $pdo->prepare('DELETE FROM news WHERE id = ?');
$del->execute([$id]);

if ($row && !empty($row['image_path'])) {
  $path = __DIR__ . '/' . $row['image_path'];
  if (is_file($path)) {
    @unlink($path);
  }
}

header('Location: admin.php');
exit;
