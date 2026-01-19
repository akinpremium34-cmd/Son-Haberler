<?php
declare(strict_types=1);

/**
 * TEK DOSYA INDEX.PHP (Birleştirilmiş)
 * - Liste + Arama + Kategori + Sayfalama
 * - Tek dosyada detay görünümü: index.php?id=123
 * - Ana sayfa görsel: 364x217
 * - Detay görsel: orijinal oran (responsive)
 * - (1) Son Dakika bandı
 * - (4) Benzer haberler
 * - (7) Zengin içerik (güvenli HTML render)
 * - (8) Arama önerileri (bu dosyadan JSON endpoint)
 * - (9) Arama geçmişi (localStorage)
 * - (10) Okumaya devam et (önceki/sonraki)
 * - (11) Lazy-load görseller
 */

/* ===== DB AYARLARI ===== */
$dbHost = 'localhost';
$dbName = 'haber_site'; // <-- kendi veritabani adin
$dbUser = 'root';
$dbPass = '';
$dbCharset = 'utf8mb4';
$table = 'news';        // <-- tablo adin farkliysa degistir (posts vb.)

/* ===== Utils ===== */
function h(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }

/** İçerikte basic HTML'e izin ver (7) */
function sanitize_html(string $html): string {
  $allowed = '<b><strong><i><em><u><br><p><ul><ol><li><blockquote><h2><h3><a>';
  $clean = strip_tags($html, $allowed);

  // Link güvenliği: javascript: vb engelle
  $clean = preg_replace_callback('/<a\s+[^>]*href\s*=\s*("|\')(.*?)\1[^>]*>/i', function($m){
    $href = $m[2] ?? '';
    $hrefTrim = trim($href);
    if ($hrefTrim === '') return '<a href="#">';

    // javascript:, data: gibi şüpheli protokoller engelle
    if (preg_match('/^\s*(javascript|data):/i', $hrefTrim)) {
      return '<a href="#">';
    }
    // target + rel ekle
    return '<a href="'.h($hrefTrim).'" target="_blank" rel="noopener noreferrer">';
  }, $clean);

  return $clean;
}

/** Liste excerpt için: tagleri temizle, kısalt */
function excerpt_plain(string $s, int $len = 150): string {
  $s = trim(strip_tags($s));
  if (mb_strlen($s) <= $len) return $s;
  return mb_substr($s, 0, $len) . '...';
}

/** Basit vurgulama (7: arama deneyimini iyileştirir) */
function highlight_safe(string $plainText, string $q): string {
  $plainText = h($plainText);
  $q = trim($q);
  if ($q === '') return $plainText;

  $parts = preg_split('/\s+/', $q);
  $parts = array_values(array_filter($parts, fn($p) => mb_strlen($p) >= 2));
  if (!$parts) return $plainText;

  foreach ($parts as $p) {
    $pEsc = preg_quote(h($p), '/');
    $plainText = preg_replace('/(' . $pEsc . ')/iu', '<mark>$1</mark>', $plainText);
  }
  return $plainText;
}

$categoryLabels = [
  'ALL' => 'Tüm Kategoriler',
  'GUNDEM' => 'Gündem',
  'EKONOMI' => 'Ekonomi',
  'SPOR' => 'Spor',
  'MAGAZIN' => 'Magazin',
  'TEKNOLOJI' => 'Teknoloji',
];

/* ===== DB Connect ===== */
try {
  $dsn = "mysql:host={$dbHost};dbname={$dbName};charset={$dbCharset}";
  $pdo = new PDO($dsn, $dbUser, $dbPass, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
  ]);
} catch (Throwable $e) {
  http_response_code(500);
  echo "<pre style='padding:16px;background:#111;color:#fff;border-radius:12px;max-width:900px;margin:20px auto;white-space:pre-wrap'>";
  echo "DB bağlantı hatası:\n" . h($e->getMessage()) . "\n\n";
  echo "index.php üstündeki ayarları düzelt: \$dbName, \$dbUser, \$dbPass, \$table\n";
  echo "</pre>";
  exit;
}

/* ===== (8) Arama önerileri endpoint: index.php?suggest=1&q=... ===== */
if (isset($_GET['suggest']) && $_GET['suggest'] === '1') {
  header('Content-Type: application/json; charset=utf-8');

  $q = trim($_GET['q'] ?? '');
  if ($q === '' || mb_strlen($q) < 2) {
    echo json_encode(['items' => []], JSON_UNESCAPED_UNICODE);
    exit;
  }

  // Başlığa öncelik ver
  $stmt = $pdo->prepare("
    SELECT id, title
    FROM {$table}
    WHERE title LIKE ?
    ORDER BY created_at DESC
    LIMIT 8
  ");
  $stmt->execute(['%'.$q.'%']);
  $items = $stmt->fetchAll();

  echo json_encode(['items' => $items], JSON_UNESCAPED_UNICODE);
  exit;
}

/* ===== Detay modu ===== */
$id = (int)($_GET['id'] ?? 0);
$detail = null;
if ($id > 0) {
  $stmt = $pdo->prepare("SELECT id, title, content, category, image_path, created_at FROM {$table} WHERE id=? LIMIT 1");
  $stmt->execute([$id]);
  $detail = $stmt->fetch() ?: null;
  if (!$detail) { http_response_code(404); }
}

/* ===== (1) Son Dakika ===== */
$breaking = [];
try {
  $breaking = $pdo->query("SELECT id, title FROM {$table} ORDER BY created_at DESC LIMIT 12")->fetchAll();
} catch (Throwable $e) { $breaking = []; }

/* ===== Liste parametreleri ===== */
$q    = trim($_GET['q'] ?? '');
$cat  = $_GET['cat'] ?? 'ALL';
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 10;
$offset = ($page - 1) * $perPage;

$where = [];
$params = [];

/* Kategori filtresi */
if ($cat !== 'ALL' && $cat !== '') {
  $where[] = "category = ?";
  $params[] = $cat;
}

/* Arama filtresi */
$hasSearch = ($q !== '');
if ($hasSearch) {
  $where[] = "(title LIKE ? OR content LIKE ?)";
  $params[] = "%$q%";
  $params[] = "%$q%";
}

$whereSql = $where ? ("WHERE " . implode(" AND ", $where)) : "";

/* (7) Arama sıralaması: title’a ağırlık */
$orderSql = "ORDER BY created_at DESC";
$orderParams = [];
if ($hasSearch) {
  $orderSql = "
    ORDER BY
      (CASE WHEN title LIKE ? THEN 4 ELSE 0 END) +
      (CASE WHEN title LIKE ? THEN 2 ELSE 0 END) +
      (CASE WHEN content LIKE ? THEN 1 ELSE 0 END) DESC,
      created_at DESC
  ";
  $orderParams = ["%$q%", "%$q%", "%$q%"];
}

/* Toplam */
$stmt = $pdo->prepare("SELECT COUNT(*) FROM {$table} {$whereSql}");
$stmt->execute($params);
$total = (int)$stmt->fetchColumn();
$totalPages = max(1, (int)ceil($total / $perPage));

/* Liste */
$sql = "SELECT id, title, content, category, image_path, created_at
        FROM {$table}
        {$whereSql}
        {$orderSql}
        LIMIT {$perPage} OFFSET {$offset}";
$stmt = $pdo->prepare($sql);
$stmt->execute(array_merge($params, $orderParams));
$news = $stmt->fetchAll();

/* (4) Benzer haberler */
$related = [];
if ($detail) {
  $stmt = $pdo->prepare("SELECT id, title, content, category, image_path, created_at
                         FROM {$table}
                         WHERE category = ? AND id <> ?
                         ORDER BY created_at DESC
                         LIMIT 6");
  $stmt->execute([$detail['category'], $detail['id']]);
  $related = $stmt->fetchAll();
}

/* (10) Okumaya devam: önceki/sonraki */
$prev = $next = null;
if ($detail) {
  // Sonraki (daha yeni)
  $stmt = $pdo->prepare("SELECT id, title, image_path, created_at
                         FROM {$table}
                         WHERE created_at > ?
                         ORDER BY created_at ASC
                         LIMIT 1");
  $stmt->execute([$detail['created_at']]);
  $next = $stmt->fetch() ?: null;

  // Önceki (daha eski)
  $stmt = $pdo->prepare("SELECT id, title, image_path, created_at
                         FROM {$table}
                         WHERE created_at < ?
                         ORDER BY created_at DESC
                         LIMIT 1");
  $stmt->execute([$detail['created_at']]);
  $prev = $stmt->fetch() ?: null;
}

/* (8) Karışık düzen */
$big = $news[0] ?? null;
$small = array_slice($news, 1, 4);
$rest = array_slice($news, 5);

?>
<!doctype html>
<html lang="tr">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width,initial-scale=1" />
  <title><?= $detail ? (h($detail['title'])." - HABER") : "HABER" ?></title>

  <style>
    :root{--bg:#f5f6fa;--card:#fff;--text:#1b1f2a;--muted:rgba(0,0,0,.55);--line:rgba(0,0,0,.10);--brand:#c40000;--shadow:0 10px 28px rgba(0,0,0,.06)}
    :root.dark{--bg:#0f1115;--card:#171a21;--text:#e9e9ee;--muted:rgba(255,255,255,.55);--line:rgba(255,255,255,.10);--shadow:none}
    *{box-sizing:border-box}
    body{margin:0;background:var(--bg);color:var(--text);font-family:ui-sans-serif,system-ui,-apple-system,Segoe UI,Roboto,Arial;line-height:1.45}
    a{text-decoration:none;color:inherit}
    .wrap{max-width:1160px;margin:0 auto;padding:0 16px}
    mark{background:rgba(255, 199, 0, .35);color:inherit;padding:0 2px;border-radius:6px}

    /* Top */
    .top{position:sticky;top:0;z-index:60;background:color-mix(in srgb, var(--bg) 85%, transparent);backdrop-filter:blur(10px);border-bottom:1px solid var(--line)}
    .top-inner{display:flex;align-items:center;justify-content:space-between;padding:14px 0}
    .brand{display:flex;align-items:center;gap:10px}
    .brand-badge{width:38px;height:38px;border-radius:14px;background:var(--brand);color:#fff;display:flex;align-items:center;justify-content:center;font-weight:950}
    .brand-text{font-weight:950;letter-spacing:.4px}
    .actions{display:flex;gap:10px;align-items:center}
    .btn{padding:9px 12px;border-radius:14px;border:1px solid var(--line);background:var(--card);cursor:pointer;font-weight:900;color:var(--text);box-shadow:var(--shadow)}
    .btn-ghost{background:transparent;box-shadow:none}

    /* (1) Son Dakika bandı */
    .breaking{border-top:1px solid var(--line);border-bottom:1px solid var(--line);background:color-mix(in srgb, var(--card) 92%, transparent)}
    .breaking-inner{display:flex;gap:12px;align-items:center;padding:10px 0;overflow:hidden}
    .breaking-badge{flex:0 0 auto;background:var(--brand);color:#fff;font-weight:1000;padding:6px 10px;border-radius:999px;font-size:12px}
    .ticker{position:relative;flex:1;overflow:hidden;white-space:nowrap}
    .ticker-track{display:inline-flex;gap:22px;align-items:center;animation: scroll 28s linear infinite;will-change: transform}
    .ticker a{color:color-mix(in srgb, var(--text) 90%, transparent);font-weight:900}
    .dotsep{opacity:.35}
    @keyframes scroll {0%{transform:translateX(0)}100%{transform:translateX(-50%)}}

    /* Search */
    .search-row{padding:12px 0 14px; position:relative;}
    .search{display:flex;gap:10px;flex-wrap:wrap;align-items:center; position:relative;}
    .search-input{flex:1;min-width:240px;padding:12px 12px;border-radius:16px;border:1px solid var(--line);outline:none;background:var(--card);color:var(--text)}
    .search-select{padding:12px 12px;border-radius:16px;border:1px solid var(--line);background:var(--card);color:var(--text)}
    .search-btn{padding:12px 14px;border-radius:16px;border:none;background:var(--brand);color:#fff;font-weight:950;cursor:pointer}
    .search-clear{padding:12px 12px;border-radius:16px;border:1px dashed color-mix(in srgb, var(--line) 60%, transparent);background:transparent;font-weight:900;color:var(--text)}
    .hint{margin-top:10px;color:var(--muted);display:flex;gap:8px;flex-wrap:wrap}

    /* (8) Öneri dropdown */
    .suggest{
      position:absolute; left:0; right:0;
      top:52px;
      background:var(--card);
      border:1px solid var(--line);
      border-radius:16px;
      box-shadow:var(--shadow);
      overflow:hidden;
      display:none;
      z-index:70;
      max-height:280px;
    }
    .suggest.show{display:block}
    .suggest-item{display:flex;gap:10px;align-items:center;padding:10px 12px;border-top:1px solid color-mix(in srgb, var(--line) 70%, transparent)}
    .suggest-item:first-child{border-top:none}
    .suggest-item:hover{background:color-mix(in srgb, var(--brand) 7%, transparent)}
    .suggest-badge{font-size:12px;font-weight:1000;color:var(--muted)}
    .suggest-title{font-weight:900}
    .suggest-tools{display:flex;gap:8px;flex-wrap:wrap;margin-top:10px}
    .chip{padding:8px 10px;border-radius:999px;border:1px solid var(--line);background:var(--card);font-weight:900;cursor:pointer}

    main{padding:18px 0 28px}

    /* (8) Karışık düzen */
    .mix{display:grid;grid-template-columns: 1.35fr .65fr;gap:14px;margin-bottom:14px}
    @media (max-width:1000px){.mix{grid-template-columns:1fr}}

    .big-card{background:var(--card);border:1px solid var(--line);border-radius:20px;overflow:hidden;box-shadow:var(--shadow);transition:transform .2s ease, box-shadow .2s ease;display:block}
    .big-card:hover{transform:translateY(-4px);box-shadow:0 16px 34px rgba(0,0,0,.10)}
    :root.dark .big-card:hover{box-shadow:none}
    .big-media{position:relative;aspect-ratio:16/9;background:#000}
    .big-media img{width:100%;height:100%;object-fit:cover;display:block;opacity:.92}
    .big-title{position:absolute;left:0;right:0;bottom:0;padding:16px;color:#fff;font-weight:1000;font-size:26px;background:linear-gradient(transparent, rgba(0,0,0,.80));line-height:1.15}
    .big-body{padding:14px}

    .small-grid{display:grid;grid-template-columns:1fr;gap:14px}
    @media (max-width:1000px){.small-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}
    @media (max-width:700px){.small-grid{grid-template-columns:1fr}}

    .row{display:flex;gap:10px;align-items:center;flex-wrap:wrap}
    .pill{display:inline-flex;align-items:center;padding:4px 10px;border-radius:999px;background:rgba(196,0,0,.12);color:var(--brand);font-weight:950;font-size:12px;border:1px solid rgba(196,0,0,.22)}
    .muted{color:var(--muted);font-size:12px}

    .small-card{display:flex;gap:12px;background:var(--card);border:1px solid var(--line);border-radius:18px;padding:12px;align-items:flex-start;box-shadow:var(--shadow);transition:transform .2s ease, box-shadow .2s ease}
    .small-card:hover{transform:translateY(-3px);box-shadow:0 16px 34px rgba(0,0,0,.10)}
    :root.dark .small-card:hover{box-shadow:none}
    .mini{position:relative;width:100px;height:72px;flex:0 0 100px;border-radius:14px;overflow:hidden;background:#000}
    .mini img{width:100%;height:100%;object-fit:cover;display:block}

    /* Liste kartları (364x217) */
    .list{display:grid;grid-template-columns:1fr;gap:14px}
    .card{display:flex;gap:14px;background:var(--card);border:1px solid var(--line);border-radius:18px;padding:12px;align-items:flex-start;box-shadow:var(--shadow);transition:transform .2s ease, box-shadow .2s ease}
    .card:hover{transform:translateY(-4px);box-shadow:0 16px 34px rgba(0,0,0,.10)}
    :root.dark .card:hover{box-shadow:none}

    .thumb{position:relative;width:364px;height:217px;flex:0 0 364px;border-radius:18px;overflow:hidden;background:#000}
    .thumb img{width:364px;height:217px;object-fit:cover;display:block;transition:transform .2s ease;opacity:.92}
    .card:hover .thumb img{transform:scale(1.04)}
    .thumb-title{position:absolute;left:0;right:0;bottom:0;padding:10px 12px;font-size:14px;font-weight:1000;color:#fff;background:linear-gradient(transparent, rgba(0,0,0,.78));line-height:1.15}

    .body{flex:1;min-width:0}
    .title{margin:10px 0 8px 0;font-weight:1000;font-size:18px;line-height:1.2}
    .excerpt{margin:0;color:color-mix(in srgb, var(--text) 72%, transparent)}

    @media (max-width:900px){
      .card{flex-direction:column}
      .thumb{width:100%;height:auto;aspect-ratio:364/217;flex:auto}
      .thumb img{width:100%;height:100%}
    }

    /* Pagination */
    .pager{display:flex;gap:8px;flex-wrap:wrap;margin:16px 0}
    .page{padding:9px 12px;border-radius:14px;background:var(--card);border:1px solid var(--line);box-shadow:var(--shadow);font-weight:900}
    .page.active{background:var(--brand);color:#fff;border-color:var(--brand)}

    /* Detay */
    .detail{max-width:980px;margin:0 auto;background:var(--card);border:1px solid var(--line);border-radius:20px;overflow:hidden;box-shadow:var(--shadow)}
    .detail-media img{max-width:100%;height:auto;display:block}
    .detail-body{padding:16px}
    .detail h1{margin:10px 0 12px;font-size:30px;line-height:1.12}
    .detail-text{white-space:pre-wrap}
    .detail-text p{margin:0 0 12px}
    .backbar{display:flex;gap:10px;align-items:center;justify-content:space-between;margin:0 0 14px}
    .link{font-weight:1000;color:var(--brand)}
    .subgrid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px;margin-top:14px}
    @media (max-width:900px){.subgrid{grid-template-columns:1fr}}
    .empty{padding:18px;border-radius:18px;background:var(--card);border:1px dashed var(--line)}

    /* (10) Continue */
    .continue{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px;margin-top:14px}
    @media (max-width:900px){.continue{grid-template-columns:1fr}}
    .continue-card{display:flex;gap:12px;align-items:flex-start;background:var(--card);border:1px solid var(--line);border-radius:18px;padding:12px;box-shadow:var(--shadow)}
    .continue-title{font-weight:1000;margin:0 0 6px}
    .continue-meta{color:var(--muted);font-size:12px}

    /* (9) Skeleton */
    body.skeleton .real{display:none}
    .sk{background:linear-gradient(90deg,color-mix(in srgb, var(--card) 70%, transparent),color-mix(in srgb, var(--card) 95%, transparent),color-mix(in srgb, var(--card) 70%, transparent));
        background-size:200% 100%;animation: sk 1.1s ease-in-out infinite;border-radius:14px}
    @keyframes sk{0%{background-position:200% 0}100%{background-position:-200% 0}}
    .sk-row{height:14px;margin:10px 0}
    .sk-title{height:22px;margin:12px 0}
    .sk-thumb{width:364px;height:217px}
    .sk-card{display:flex;gap:14px;background:var(--card);border:1px solid var(--line);border-radius:18px;padding:12px;box-shadow:var(--shadow)}
    @media (max-width:900px){.sk-card{flex-direction:column}.sk-thumb{width:100%;height:auto;aspect-ratio:364/217}}
  </style>
</head>

<body class="skeleton">
<header class="top">
  <div class="wrap top-inner">
    <a class="brand" href="./">
      <span class="brand-badge">H</span>
      <span class="brand-text">HABER</span>
    </a>
    <div class="actions">
      <a class="btn" href="/haber-php-mysql/haber-php-mysql/admin.php">Admin</a>
      <button class="btn btn-ghost" id="themeBtn" type="button">🌙</button>
    </div>
  </div>

  <?php if (!empty($breaking) && !$detail): ?>
    <div class="breaking">
      <div class="wrap breaking-inner">
        <div class="breaking-badge">SON DAKİKA</div>
        <div class="ticker" aria-label="Son dakika akışı">
          <?php $items = array_merge($breaking, $breaking); ?>
          <div class="ticker-track">
            <?php foreach ($items as $b): ?>
              <a href="?id=<?= (int)$b['id'] ?>"><?= h($b['title']) ?></a>
              <span class="dotsep">•</span>
            <?php endforeach; ?>
          </div>
        </div>
      </div>
    </div>
  <?php endif; ?>

  <?php if (!$detail): ?>
    <div class="wrap search-row">
      <form class="search" method="get" action="" autocomplete="off">
        <input class="search-input" id="q" name="q" placeholder="Haber ara (başlık / içerik)..." value="<?= h($q) ?>">
        <select class="search-select" name="cat">
          <?php foreach ($categoryLabels as $k => $label): ?>
            <option value="<?= h($k) ?>" <?= ($cat === $k) ? 'selected' : '' ?>><?= h($label) ?></option>
          <?php endforeach; ?>
        </select>
        <button class="search-btn" type="submit">Ara</button>
        <?php if ($q !== '' || ($cat !== 'ALL' && $cat !== '')): ?>
          <a class="search-clear" href="./">Temizle</a>
        <?php endif; ?>

        <!-- (8)+(9) Öneri/Geçmiş dropdown -->
        <div class="suggest" id="suggest"></div>
      </form>

      <div class="suggest-tools" id="historyTools" style="display:none"></div>

      <div class="hint">
        <span>Toplam <b><?= (int)$total ?></b> haber</span>
        <?php if ($q !== ''): ?><span>• “<b><?= h($q) ?></b>” araması</span><?php endif; ?>
        <?php if ($cat !== 'ALL' && $cat !== ''): ?><span>• Kategori: <b><?= h($cat) ?></b></span><?php endif; ?>
      </div>
    </div>
  <?php endif; ?>
</header>

<main class="wrap">
  <?php if (!$detail): ?>
    <!-- (9) Skeleton alanı -->
    <div class="sk-zone">
      <div class="sk-card">
        <div class="sk sk-thumb"></div>
        <div style="flex:1">
          <div class="sk sk-row" style="width:40%"></div>
          <div class="sk sk-title" style="width:85%"></div>
          <div class="sk sk-row" style="width:95%"></div>
          <div class="sk sk-row" style="width:80%"></div>
        </div>
      </div>
      <div style="height:12px"></div>
      <div class="sk-card">
        <div class="sk sk-thumb"></div>
        <div style="flex:1">
          <div class="sk sk-row" style="width:30%"></div>
          <div class="sk sk-title" style="width:75%"></div>
          <div class="sk sk-row" style="width:92%"></div>
        </div>
      </div>
    </div>
  <?php endif; ?>

  <div class="real">
  <?php if ($detail): ?>

    <div class="backbar">
      <a class="link" href="./">← Ana Sayfa</a>
      <span class="muted"><?= date('d.m.Y H:i', strtotime($detail['created_at'])) ?></span>
    </div>

    <?php if (!$detail): ?>
      <div class="empty">Haber bulunamadı.</div>
    <?php else: ?>
      <article class="detail">
        <div class="detail-media">
          <?php if (!empty($detail['image_path'])): ?>
            <img loading="lazy" decoding="async" src="<?= h($detail['image_path']) ?>" alt="<?= h($detail['title']) ?>">
          <?php endif; ?>
        </div>

        <div class="detail-body">
          <div class="row">
            <span class="pill"><?= h($detail['category']) ?></span>
            <span class="muted"><?= date('d.m.Y H:i', strtotime($detail['created_at'])) ?></span>
          </div>

          <h1><?= $hasSearch ? highlight_safe($detail['title'], $q) : h($detail['title']) ?></h1>

          <!-- (7) Zengin içerik: güvenli HTML render -->
          <div class="detail-text">
            <?php
              $content = (string)($detail['content'] ?? '');
              // Eğer içerik düz metinse satır sonlarını <br> yap
              $maybeHtml = (strip_tags($content) !== $content);
              if ($maybeHtml) {
                echo sanitize_html($content);
              } else {
                echo nl2br(h($content));
              }
            ?>
          </div>

          <!-- (10) Okumaya devam: önceki / sonraki -->
          <?php if ($prev || $next): ?>
            <h2 style="margin:18px 0 10px;font-size:18px">Okumaya devam et</h2>
            <div class="continue">
              <?php if ($prev): ?>
                <a class="continue-card" href="?id=<?= (int)$prev['id'] ?>">
                  <div class="mini">
                    <?php if (!empty($prev['image_path'])): ?>
                      <img loading="lazy" decoding="async" src="<?= h($prev['image_path']) ?>" alt="">
                    <?php endif; ?>
                  </div>
                  <div class="body">
                    <div class="continue-meta">Önceki</div>
                    <div class="continue-title"><?= h($prev['title']) ?></div>
                    <div class="continue-meta"><?= date('d.m.Y H:i', strtotime($prev['created_at'])) ?></div>
                  </div>
                </a>
              <?php endif; ?>

              <?php if ($next): ?>
                <a class="continue-card" href="?id=<?= (int)$next['id'] ?>">
                  <div class="mini">
                    <?php if (!empty($next['image_path'])): ?>
                      <img loading="lazy" decoding="async" src="<?= h($next['image_path']) ?>" alt="">
                    <?php endif; ?>
                  </div>
                  <div class="body">
                    <div class="continue-meta">Sonraki</div>
                    <div class="continue-title"><?= h($next['title']) ?></div>
                    <div class="continue-meta"><?= date('d.m.Y H:i', strtotime($next['created_at'])) ?></div>
                  </div>
                </a>
              <?php endif; ?>
            </div>
          <?php endif; ?>

          <!-- (4) Benzer Haberler -->
          <?php if (!empty($related)): ?>
            <h2 style="margin:18px 0 10px;font-size:18px">Benzer Haberler</h2>
            <div class="subgrid">
              <?php foreach ($related as $r): ?>
                <a class="small-card" href="?id=<?= (int)$r['id'] ?>">
                  <div class="mini">
                    <img loading="lazy" decoding="async" src="<?= h($r['image_path']) ?>" alt="<?= h($r['title']) ?>">
                  </div>
                  <div class="body">
                    <div class="row">
                      <span class="pill"><?= h($r['category']) ?></span>
                      <span class="muted"><?= date('d.m.Y H:i', strtotime($r['created_at'])) ?></span>
                    </div>
                    <div class="title" style="font-size:15px;margin:6px 0 6px">
                      <?= h($r['title']) ?>
                    </div>
                    <p class="excerpt"><?= h(excerpt_plain((string)$r['content'], 110)) ?></p>
                  </div>
                </a>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>

        </div>
      </article>
    <?php endif; ?>

  <?php else: ?>

    <?php if (empty($news)): ?>
      <div class="empty">Sonuç bulunamadı.</div>
    <?php endif; ?>

    <?php if ($big): ?>
      <section class="mix">
        <a class="big-card" href="?id=<?= (int)$big['id'] ?>">
          <div class="big-media">
            <img loading="lazy" decoding="async" src="<?= h($big['image_path']) ?>" alt="<?= h($big['title']) ?>">
            <div class="big-title"><?= $hasSearch ? highlight_safe($big['title'], $q) : h($big['title']) ?></div>
          </div>
          <div class="big-body">
            <div class="row">
              <span class="pill"><?= h($big['category']) ?></span>
              <span class="muted"><?= date('d.m.Y H:i', strtotime($big['created_at'])) ?></span>
            </div>
            <p style="margin:10px 0 0;color:color-mix(in srgb, var(--text) 72%, transparent)">
              <?= $hasSearch ? highlight_safe(excerpt_plain((string)$big['content'], 220), $q) : h(excerpt_plain((string)$big['content'], 220)) ?>
            </p>
          </div>
        </a>

        <div class="small-grid">
          <?php foreach ($small as $s): ?>
            <a class="small-card" href="?id=<?= (int)$s['id'] ?>">
              <div class="mini">
                <img loading="lazy" decoding="async" src="<?= h($s['image_path']) ?>" alt="<?= h($s['title']) ?>">
              </div>
              <div class="body">
                <div class="row">
                  <span class="pill"><?= h($s['category']) ?></span>
                  <span class="muted"><?= date('d.m.Y H:i', strtotime($s['created_at'])) ?></span>
                </div>
                <div class="title" style="font-size:15px;margin:6px 0 6px">
                  <?= $hasSearch ? highlight_safe($s['title'], $q) : h($s['title']) ?>
                </div>
                <p class="excerpt"><?= $hasSearch ? highlight_safe(excerpt_plain((string)$s['content'], 105), $q) : h(excerpt_plain((string)$s['content'], 105)) ?></p>
              </div>
            </a>
          <?php endforeach; ?>
        </div>
      </section>
    <?php endif; ?>

    <section class="list">
      <?php foreach ($rest as $n): ?>
        <a class="card" href="?id=<?= (int)$n['id'] ?>">
          <div class="thumb">
            <img loading="lazy" decoding="async" src="<?= h($n['image_path']) ?>" alt="<?= h($n['title']) ?>">
            <div class="thumb-title"><?= $hasSearch ? highlight_safe($n['title'], $q) : h($n['title']) ?></div>
          </div>

          <div class="body">
            <div class="row">
              <span class="pill"><?= h($n['category']) ?></span>
              <span class="muted"><?= date('d.m.Y H:i', strtotime($n['created_at'])) ?></span>
            </div>
            <h3 class="title"><?= $hasSearch ? highlight_safe($n['title'], $q) : h($n['title']) ?></h3>
            <p class="excerpt"><?= $hasSearch ? highlight_safe(excerpt_plain((string)$n['content'], 150), $q) : h(excerpt_plain((string)$n['content'], 150)) ?></p>
          </div>
        </a>
      <?php endforeach; ?>
    </section>

    <?php if ($totalPages > 1): ?>
      <nav class="pager" aria-label="Sayfalama">
        <?php
          $qs = $_GET;
          for ($p=1; $p<=$totalPages; $p++):
            $qs['page'] = $p;
            $url = '?' . http_build_query($qs);
        ?>
          <a class="page <?= $p===$page ? 'active' : '' ?>" href="<?= h($url) ?>"><?= $p ?></a>
        <?php endfor; ?>
      </nav>
    <?php endif; ?>

  <?php endif; ?>
  </div><!-- /.real -->
</main>

<script>
/* Dark mode */
const THEME_KEY="theme_mode";
function applyTheme(){
  const m = localStorage.getItem(THEME_KEY) || "light";
  document.documentElement.classList.toggle("dark", m==="dark");
  const b=document.getElementById("themeBtn");
  if(b) b.textContent = (m==="dark") ? "☀️" : "🌙";
}

/* (9) Search history */
const HIST_KEY="search_history_v1";
function loadHistory(){
  try { return JSON.parse(localStorage.getItem(HIST_KEY) || "[]"); } catch(e){ return []; }
}
function saveHistory(arr){
  localStorage.setItem(HIST_KEY, JSON.stringify(arr.slice(0, 8)));
}
function addHistory(q){
  q = (q||"").trim();
  if(q.length < 2) return;
  let arr = loadHistory();
  arr = arr.filter(x => x.toLowerCase() !== q.toLowerCase());
  arr.unshift(q);
  saveHistory(arr);
}
function renderHistoryChips(){
  const box = document.getElementById("historyTools");
  if(!box) return;
  const arr = loadHistory();
  box.innerHTML = "";
  if(arr.length === 0){ box.style.display="none"; return; }
  box.style.display="flex";
  arr.forEach(q=>{
    const b = document.createElement("button");
    b.type="button";
    b.className="chip";
    b.textContent = q;
    b.onclick = ()=>{ const inp=document.getElementById("q"); if(inp){ inp.value=q; inp.focus(); fetchSuggest(q); } };
    box.appendChild(b);
  });
  const clear = document.createElement("button");
  clear.type="button";
  clear.className="chip";
  clear.textContent="Geçmişi temizle";
  clear.onclick=()=>{ localStorage.removeItem(HIST_KEY); renderHistoryChips(); };
  box.appendChild(clear);
}

/* (8) Suggestions */
let suggestTimer = null;
async function fetchSuggest(q){
  const box = document.getElementById("suggest");
  if(!box) return;
  q = (q||"").trim();
  if(q.length < 2){ box.classList.remove("show"); box.innerHTML=""; return; }

  try{
    const res = await fetch(`?suggest=1&q=${encodeURIComponent(q)}`);
    const data = await res.json();
    const items = data.items || [];
    box.innerHTML = "";

    if(items.length === 0){
      box.classList.remove("show");
      return;
    }

    items.forEach((it, idx)=>{
      const a = document.createElement("a");
      a.className = "suggest-item";
      a.href = `?id=${it.id}`;
      a.innerHTML = `<span class="suggest-badge">${idx+1}</span><span class="suggest-title">${escapeHtml(it.title)}</span>`;
      box.appendChild(a);
    });

    box.classList.add("show");
  } catch(e){
    box.classList.remove("show");
  }
}
function escapeHtml(s){
  return (s||"").replaceAll("&","&amp;").replaceAll("<","&lt;").replaceAll(">","&gt;").replaceAll('"',"&quot;").replaceAll("'","&#039;");
}

document.addEventListener("DOMContentLoaded", ()=>{
  applyTheme();
  const b=document.getElementById("themeBtn");
  if(b) b.onclick=()=>{
    const m = localStorage.getItem(THEME_KEY) || "light";
    localStorage.setItem(THEME_KEY, m==="dark" ? "light" : "dark");
    applyTheme();
  };

  // (9) Skeleton kapat
  setTimeout(()=>{ document.body.classList.remove('skeleton'); }, 140);

  // (9) Geçmiş chipleri göster
  renderHistoryChips();

  // Arama input olayları (liste sayfasında varsa)
  const inp = document.getElementById("q");
  const sug = document.getElementById("suggest");
  if(inp){
    inp.addEventListener("input", ()=>{
      clearTimeout(suggestTimer);
      const val = inp.value;
      suggestTimer = setTimeout(()=>fetchSuggest(val), 180);
    });

    inp.addEventListener("focus", ()=>{
      renderHistoryChips();
      if(inp.value.trim().length >= 2) fetchSuggest(inp.value);
    });

    document.addEventListener("click", (e)=>{
      if(!sug) return;
      const within = sug.contains(e.target) || inp.contains(e.target);
      if(!within) sug.classList.remove("show");
    });

    // Form submit olduğunda geçmişe kaydet
    const form = inp.closest("form");
    if(form){
      form.addEventListener("submit", ()=>{
        addHistory(inp.value);
      });
    }
  }
});
</script>
</body>
</html>
