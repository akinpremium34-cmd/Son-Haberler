<?php
require_once __DIR__ . '/auth.php';
require_login();

$config = require __DIR__ . '/config.php';
$categories = $config['categories'];

function h($s){return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');}

$title = trim($_POST['title'] ?? '');
$content = trim($_POST['content'] ?? '');
$categoryKey = strtoupper(trim($_POST['category'] ?? ''));

if ($title === '' || $content === '' || !isset($categories[$categoryKey])) {
  header('Location: admin.php?msg=' . urlencode('Lütfen tüm alanları doldur.'));
  exit;
}

if (empty($_FILES['image']) || $_FILES['image']['error'] !== UPLOAD_ERR_OK) {
  header('Location: admin.php?msg=' . urlencode('Görsel yüklenemedi.'));
  exit;
}

$maxBytes = (int)$config['max_upload_mb'] * 1024 * 1024;
if ($_FILES['image']['size'] > $maxBytes) {
  header('Location: admin.php?msg=' . urlencode('Görsel çok büyük. (Maks ' . $config['max_upload_mb'] . 'MB)'));
  exit;
}

$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime = $finfo->file($_FILES['image']['tmp_name']);
$allowed = [
  'image/jpeg' => 'jpg',
  'image/png' => 'png',
  'image/webp' => 'webp',
];
if (!isset($allowed[$mime])) {
  header('Location: admin.php?msg=' . urlencode('Sadece JPG/PNG/WEBP kabul edilir.'));
  exit;
}

$ext = $allowed[$mime];
$filename = bin2hex(random_bytes(16)) . '.' . $ext;
$uploadDir = __DIR__ . '/uploads';
if (!is_dir($uploadDir)) {
  mkdir($uploadDir, 0755, true);
}
$dest = $uploadDir . '/' . $filename;
if (!move_uploaded_file($_FILES['image']['tmp_name'], $dest)) {
  header('Location: admin.php?msg=' . urlencode('Dosya taşınamadı.'));
  exit;
}

$imagePath = 'uploads/' . $filename;
$category = $categories[$categoryKey];

$pdo = db();
$stmt = $pdo->prepare('INSERT INTO news (title, content, category, image_path) VALUES (?, ?, ?, ?)');
$stmt->execute([$title, $content, $category, $imagePath]);

header('Location: admin.php?msg=' . urlencode('Haber eklendi.'));
exit;
