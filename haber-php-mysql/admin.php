<?php
require_once __DIR__ . '/auth.php';
$config = require __DIR__ . '/config.php';
$categories = $config['categories'];

$err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'login') {
  $u = trim($_POST['username'] ?? '');
  $p = $_POST['password'] ?? '';
  if (login($u, $p)) {
    header('Location: admin.php');
    exit;
  }
  $err = 'Kullanıcı adı veya şifre yanlış.';
}

$pdo = db();
$news = $pdo->query('SELECT id, title, category, created_at, image_path FROM news ORDER BY created_at DESC, id DESC LIMIT 100')->fetchAll();

function h($s){return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');}
?>
<!doctype html>
<html lang="tr">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width,initial-scale=1" />
  <title>Admin - HABER</title>
  <link rel="stylesheet" href="./assets/style.css" />
</head>
<body>
  <header class="topbar">
    <div class="container topbar-inner">
      <div class="brand">
        <div class="logo">ADMIN</div>
        <div class="brand-sub">Haber yönetimi</div>
      </div>
      <div class="topbar-actions">
        <button class="btn btn-ghost" type="button" onclick="toggleDarkMode()" aria-label="Karanlık mod">
          <span class="moon">🌙</span>
          <span class="sun">☀️</span>
        </button>
        <a class="btn btn-ghost" href="index.php">Siteye Dön</a>
        <?php if (is_logged_in()): ?>
          <a class="btn btn-red" href="logout.php">Çıkış</a>
        <?php endif; ?>
      </div>
    </div>
  </header>

  <main class="container" style="padding-top:18px">

    <?php if (!is_logged_in()): ?>
      <div class="card" style="max-width:520px;margin:auto">
        <h2 style="margin-top:0">Giriş</h2>
        <?php if ($err): ?>
          <div class="note" style="border-color:#ffb3b3;background:rgba(255,0,0,.08)"><?php echo h($err); ?></div>
        <?php endif; ?>
        <form method="post" class="form">
          <input type="hidden" name="action" value="login" />
          <label>Kullanıcı Adı
            <input name="username" required autocomplete="username" />
          </label>
          <label>Şifre
            <input name="password" type="password" required autocomplete="current-password" />
          </label>
          <button class="btn btn-red" type="submit">Giriş Yap</button>
          <p class="muted" style="margin:10px 0 0">İlk kurulum varsayılan: <b>admin</b> / <b>admin123</b> (schema.sql içinde)</p>
        </form>
      </div>
    <?php else: ?>

      <div class="card">
        <div class="admin-head">
          <h2 style="margin:0">Haber Ekle</h2>
          <div class="muted">Görsel URL yok — dosya yüklenir (uploads/)</div>
        </div>

        <?php if (!empty($_GET['ok'])): ?>
          <div class="note">✅ Haber eklendi.</div>
        <?php endif; ?>
        <?php if (!empty($_GET['del'])): ?>
          <div class="note">🗑️ Haber silindi.</div>
        <?php endif; ?>
        <?php if (!empty($_GET['err'])): ?>
          <div class="note" style="border-color:#ffb3b3;background:rgba(255,0,0,.08)">❌ <?php echo h($_GET['err']); ?></div>
        <?php endif; ?>

        <form class="form" method="post" action="save.php" enctype="multipart/form-data">
          <label>Başlık
            <input name="title" maxlength="200" required />
          </label>
          <label>Kategori
            <select name="category" required>
              <?php foreach ($categories as $k => $label): ?>
                <option value="<?php echo h($k); ?>"><?php echo h($label); ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <label>İçerik
            <textarea name="content" rows="6" required></textarea>
          </label>
          <label>Görsel (JPG/PNG/WEBP)
            <input name="image" type="file" accept="image/jpeg,image/png,image/webp" required />
          </label>
          <button class="btn btn-red" type="submit">Kaydet</button>
        </form>
      </div>

      <div style="height:14px"></div>

      <div class="card">
        <div class="admin-head">
          <h2 style="margin:0">Haberler</h2>
          <div class="muted">Son 100 kayıt</div>
        </div>

        <?php if (!$news): ?>
          <div class="muted">Henüz haber yok.</div>
        <?php else: ?>
          <div class="table">
            <div class="row head">
              <div>Başlık</div>
              <div>Kategori</div>
              <div>Tarih</div>
              <div style="text-align:right">İşlem</div>
            </div>
            <?php foreach ($news as $n): ?>
              <div class="row">
                <div>
                  <div style="font-weight:700"><?php echo h($n['title']); ?></div>
                  <div class="muted" style="font-size:12px">#<?php echo (int)$n['id']; ?></div>
                </div>
                <div><?php echo h($n['category']); ?></div>
                <div class="muted"><?php echo h($n['created_at']); ?></div>
                <div style="text-align:right">
                  <a class="btn btn-ghost" href="index.php#news-<?php echo (int)$n['id']; ?>" target="_blank">Görüntüle</a>
                  <a class="btn btn-red" href="delete.php?id=<?php echo (int)$n['id']; ?>" onclick="return confirmDelete('<?php echo h($n['title']); ?>');">Sil</a>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>

    <?php endif; ?>

  </main>

  <script src="./assets/app.js"></script>
</body>
</html>
<input type="text" name="title">
<textarea name="content"></textarea>
<select name="category">...</select>
<label style="display:flex;align-items:center;gap:8px;margin-top:6px">
  <input type="checkbox" name="is_featured" value="1">
  Manşete al
</label>

