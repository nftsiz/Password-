<?php
// El Izi web sitesi - icerik yonetimi (PHP 7.4+).
// Herkes: icerigi okur. Kasanin super kullanicilari (admin): duyuru, etkinlik, fotograf ve yazilari duzenler.
// Giris, kasa uygulamasinin oturumuyla ortaktir (kasa/api.php). Icerik kasa/data icinde, fotograflar yuklemeler/ klasorunde durur.
declare(strict_types=1);

$KASA_DATA = __DIR__ . '/kasa/data';
$ICERIK    = $KASA_DATA . '/site-icerik.php';
$YUKLEME   = __DIR__ . '/yuklemeler';
$OTURUM_GUN = 30;   // kasa/api.php ile ayni olmali

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function cevap(int $kod, array $d): void { http_response_code($kod); echo json_encode($d, JSON_UNESCAPED_UNICODE); exit; }
function hata(int $kod, string $m): void { cevap($kod, ['hata' => $m]); }
function oku(string $yol) {
    if (!is_file($yol)) return null;
    $t = (string)file_get_contents($yol); $i = strpos($t, "\n");
    return $i === false ? null : json_decode(substr($t, $i + 1), true);
}
function yaz(string $yol, array $d): void {
    $t = "<?php http_response_code(403); exit; ?>\n" . json_encode($d, JSON_UNESCAPED_UNICODE);
    $g = $yol . '.tmp';
    if (file_put_contents($g, $t, LOCK_EX) === false) hata(500, 'Dosya yazılamadı. kasa/data klasörünün yazma iznini kontrol edin.');
    rename($g, $yol);
}

// ---- Varsayilan icerik (yonetici hic kaydetmediyse gosterilir) ----
function varsayilan(): array {
    return [
        'rev' => 0,
        'genel' => [
            'etiket' => 'Kadın el emeği topluluğu',
            'slogan' => 'El emeğiyle *örülen* bir topluluk.',
            'altyazi' => 'El İzi; ören, işleyen, diken, tasarlayan ve en çok da paylaşan kadınların buluşma noktası. Birlikte üretiyor, birbirimize öğretiyor, emeğimizi sevenleriyle buluşturuyoruz.',
            'manifesto' => 'Her birimizin elinden çıkan küçük bir iz, birlikte büyük bir hikâyeye dönüşüyor.',
            'kapaklar' => [],
        ],
        'hakkimizda' => [
            'baslik' => 'Biz kimiz?',
            'metin' => "El İzi, el emeğine gönül vermiş kadınların kurduğu bir topluluktur. Kimimiz yıllardır örüyor, kimimiz ilk ilmeğini burada attı.\n\nAtölyelerde birbirimize öğretiyor, kermes ve sergilerde ürettiklerimizi paylaşıyor, ihtiyaç anında birbirimizin yanında oluyoruz.",
            'gorsel' => '',
            'alinti' => 'El emeği, göz nuru.',
        ],
        'faaliyetler' => [
            ['ikon' => 'yumak',  'baslik' => 'Örgü ve dantel', 'metin' => 'Şiş, tığ ve dantelle her mevsime yakışan işler.'],
            ['ikon' => 'igne',   'baslik' => 'Nakış ve işleme', 'metin' => 'Geleneksel motifleri bugüne taşıyoruz.'],
            ['ikon' => 'taki',   'baslik' => 'Takı tasarımı', 'metin' => 'Boncuk, taş ve telden kendine has tasarımlar.'],
            ['ikon' => 'makas',  'baslik' => 'Atölyeler', 'metin' => 'Bilen öğretir, merak eden öğrenir.'],
            ['ikon' => 'canta',  'baslik' => 'Kermes ve sergiler', 'metin' => 'Emeğimizi sevenleriyle buluşturuyoruz.'],
            ['ikon' => 'kalp',   'baslik' => 'Dayanışma', 'metin' => 'Zor günde de iyi günde de yan yanayız.'],
        ],
        'iletisim' => [
            'eposta' => 'info@elizi.org', 'telefon' => '', 'whatsapp' => '', 'instagram' => '', 'adres' => '',
            'katilMetin' => "Örmeyi, işlemeyi, üretmeyi seviyorsanız ya da öğrenmek istiyorsanız aramıza bekleriz.",
        ],
        'duyurular' => [],
        'etkinlikler' => [],
        'kisiler' => [],
    ];
}

$a = $_GET['a'] ?? '';

// ---- Herkese acik: icerik ----
if ($a === 'icerik') {
    header('Cache-Control: no-cache');
    $d = uyarla(oku($ICERIK) ?: varsayilan());
    // gizlenen duyuru/etkinlik/kisiler ve ic bilgiler ziyaretcilere gonderilmez
    foreach (['duyurular', 'etkinlikler', 'kisiler'] as $k) $d[$k] = array_values(array_filter($d[$k] ?? [], function ($x) { return empty($x['gizli']); }));
    unset($d['guncelleyen'], $d['guncelleme']);
    cevap(200, $d);
}

// ---- Bundan sonrasi oturum ister (kasa ile ayni oturum) ----
$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
if (!is_dir($KASA_DATA . '/oturum')) hata(500, 'Kasa kurulu değil (kasa/data bulunamadı).');
session_save_path($KASA_DATA . '/oturum');
ini_set('session.gc_maxlifetime', (string)($OTURUM_GUN * 86400));
session_name('kasa');
session_set_cookie_params(['lifetime' => $OTURUM_GUN * 86400, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
session_start();
if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));

// Rol her istekte kullanici dosyasindan dogrulanir (kullanici silinmis ya da yetkisi alinmis olabilir).
function yoneticiMi(): bool {
    global $KASA_DATA;
    $ad = $_SESSION['ad'] ?? ''; if ($ad === '') return false;
    $k = oku($KASA_DATA . '/kullanicilar.php') ?: [];
    return isset($k[$ad]) && ($k[$ad]['rol'] ?? '') === 'admin';
}

if ($a === 'ben') cevap(200, ['giris' => !empty($_SESSION['ad']), 'kullanici' => $_SESSION['ad'] ?? null, 'yonetici' => yoneticiMi(), 'csrf' => $_SESSION['csrf']]);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') hata(405, 'Geçersiz istek.');
if (!hash_equals($_SESSION['csrf'], (string)($_SERVER['HTTP_X_CSRF'] ?? ''))) hata(403, 'Güvenlik doğrulaması başarısız. Sayfayı yenileyin.');
if (!yoneticiMi()) hata(403, 'Bu işlem için yönetici girişi gerekir.');
session_write_close();

// ---- Temizleme yardimcilari ----
function yazi($v, int $max): string {
    $s = str_replace("\r", '', trim((string)$v));
    $s = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $s) ?? '';
    return mb_substr($s, 0, $max);
}
function resimAdi($v): string { $v = (string)$v; return preg_match('/^[a-f0-9]{24}\.(jpg|png|webp)$/', $v) ? $v : ''; }
function tarih($v): string { $v = (string)$v; return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : ''; }
function kimlik($v): string { $v = (string)$v; return preg_match('/^[a-z0-9]{6,16}$/', $v) ? $v : substr(bin2hex(random_bytes(6)), 0, 10); }
$IKONLAR = ['yumak', 'igne', 'taki', 'canta', 'makas', 'kalp', 'cicek', 'firca', 'yildiz', 'ev'];
function resimler($l, int $max): array {
    $o = [];
    foreach (array_slice((array)$l, 0, $max * 2) as $f) { $f = resimAdi($f); if ($f !== '' && !in_array($f, $o, true)) $o[] = $f; }
    return array_slice($o, 0, $max);
}
function instagram($v): string { return substr(ltrim(preg_replace('/[^A-Za-z0-9._]/', '', preg_replace('~^.*instagram\.com/~i', '', trim((string)$v))) ?? '', '.'), 0, 30); }

function temizle(array $g): array {
    global $IKONLAR;
    $v = varsayilan();
    $G = $g['genel'] ?? []; $H = $g['hakkimizda'] ?? []; $I = $g['iletisim'] ?? [];
    $d = [
        'genel' => ['etiket' => yazi($G['etiket'] ?? '', 80), 'slogan' => yazi($G['slogan'] ?? '', 90) ?: $v['genel']['slogan'],
                    'altyazi' => yazi($G['altyazi'] ?? '', 500), 'manifesto' => yazi($G['manifesto'] ?? '', 300),
                    'kapaklar' => resimler($G['kapaklar'] ?? [], 6)],
        'hakkimizda' => ['baslik' => yazi($H['baslik'] ?? '', 80), 'metin' => yazi($H['metin'] ?? '', 3000),
                         'gorsel' => resimAdi($H['gorsel'] ?? ''), 'alinti' => yazi($H['alinti'] ?? '', 120)],
        'faaliyetler' => [],
        'iletisim' => ['eposta' => filter_var(trim((string)($I['eposta'] ?? '')), FILTER_VALIDATE_EMAIL) ?: '',
                       'telefon' => yazi($I['telefon'] ?? '', 30), 'whatsapp' => substr(preg_replace('/\D/', '', (string)($I['whatsapp'] ?? '')) ?? '', 0, 15),
                       'instagram' => instagram($I['instagram'] ?? ''),
                       'adres' => yazi($I['adres'] ?? '', 300), 'katilMetin' => yazi($I['katilMetin'] ?? '', 600)],
        'duyurular' => [], 'etkinlikler' => [], 'kisiler' => [],
    ];
    foreach (array_slice((array)($g['faaliyetler'] ?? []), 0, 12) as $f) {
        if (!is_array($f) || yazi($f['baslik'] ?? '', 60) === '') continue;
        $d['faaliyetler'][] = ['ikon' => in_array($f['ikon'] ?? '', $IKONLAR, true) ? $f['ikon'] : 'kalp', 'baslik' => yazi($f['baslik'], 60), 'metin' => yazi($f['metin'] ?? '', 300)];
    }
    foreach (array_slice((array)($g['duyurular'] ?? []), 0, 100) as $x) {
        if (!is_array($x) || yazi($x['baslik'] ?? '', 120) === '') continue;
        $d['duyurular'][] = ['id' => kimlik($x['id'] ?? ''), 'baslik' => yazi($x['baslik'], 120), 'metin' => yazi($x['metin'] ?? '', 4000),
            'tarih' => tarih($x['tarih'] ?? '') ?: date('Y-m-d'), 'gorsel' => resimAdi($x['gorsel'] ?? ''), 'sabit' => !empty($x['sabit']), 'gizli' => !empty($x['gizli'])];
    }
    $kimlikler = [];
    foreach (array_slice((array)($g['kisiler'] ?? []), 0, 300) as $x) {
        if (!is_array($x) || yazi($x['ad'] ?? '', 80) === '') continue;
        $et = [];
        foreach (array_slice((array)($x['etiketler'] ?? []), 0, 8) as $t) { $t = yazi($t, 24); if ($t !== '' && !in_array($t, $et, true)) $et[] = $t; }
        $id = kimlik($x['id'] ?? ''); $kimlikler[$id] = true;
        $d['kisiler'][] = ['id' => $id, 'ad' => yazi($x['ad'], 80), 'unvan' => yazi($x['unvan'] ?? '', 80), 'metin' => yazi($x['metin'] ?? '', 2000),
            'instagram' => instagram($x['instagram'] ?? ''), 'foto' => resimAdi($x['foto'] ?? ''), 'etiketler' => $et,
            'fotograflar' => resimler($x['fotograflar'] ?? [], 24), 'gizli' => !empty($x['gizli'])];
    }
    foreach (array_slice((array)($g['etkinlikler'] ?? []), 0, 300) as $x) {
        if (!is_array($x) || yazi($x['baslik'] ?? '', 120) === '') continue;
        $ks = array_values(array_filter(array_unique(array_map('strval', (array)($x['kisiler'] ?? []))), function ($k) use ($kimlikler) { return isset($kimlikler[$k]); }));
        $d['etkinlikler'][] = ['id' => kimlik($x['id'] ?? ''), 'baslik' => yazi($x['baslik'], 120), 'tarih' => tarih($x['tarih'] ?? '') ?: date('Y-m-d'),
            'saat' => preg_match('/^\d{2}:\d{2}$/', (string)($x['saat'] ?? '')) ? $x['saat'] : '', 'yer' => yazi($x['yer'] ?? '', 160),
            'adres' => yazi($x['adres'] ?? '', 300), 'metin' => yazi($x['metin'] ?? '', 6000), 'fotograflar' => resimler($x['fotograflar'] ?? [], 80),
            'kisiler' => array_slice($ks, 0, 100), 'gizli' => !empty($x['gizli'])];
    }
    return $d;
}
function kullanilanResimler(array $d): array {
    $l = array_merge($d['genel']['kapaklar'], [$d['hakkimizda']['gorsel']]);
    foreach ($d['duyurular'] as $x) $l[] = $x['gorsel'];
    foreach ($d['etkinlikler'] as $x) foreach ($x['fotograflar'] as $f) $l[] = $f;
    foreach ($d['kisiler'] as $x) { $l[] = $x['foto']; foreach ($x['fotograflar'] as $f) $l[] = $f; }
    return array_filter($l);
}
// Eski surumle kaydedilmis icerigi yeni yapiya uyarlar
function uyarla(array $d): array {
    $v = varsayilan();
    foreach ($v as $k => $x) if (!isset($d[$k])) $d[$k] = $x;
    if (!isset($d['genel']['kapaklar'])) $d['genel']['kapaklar'] = !empty($d['genel']['heroGorsel']) ? [$d['genel']['heroGorsel']] : [];
    if (!isset($d['genel']['manifesto'])) $d['genel']['manifesto'] = $v['genel']['manifesto'];
    unset($d['genel']['heroGorsel']);
    foreach ($d['etkinlikler'] as &$e) { $e += ['adres' => '', 'kisiler' => []]; } unset($e);
    return $d;
}

switch ($a) {
case 'tam':   // yonetim paneli icin gizliler dahil tum icerik
    cevap(200, uyarla(oku($ICERIK) ?: varsayilan()));

case 'kaydet':
    $g = json_decode((string)file_get_contents('php://input'), true);
    if (!is_array($g) || !is_array($g['icerik'] ?? null)) hata(400, 'Geçersiz veri.');
    $f = fopen($KASA_DATA . '/site-kilit.lock', 'c'); flock($f, LOCK_EX);
    $eski = oku($ICERIK); $rev = (int)($eski['rev'] ?? 0);
    if ((int)($g['rev'] ?? -1) !== $rev) hata(409, 'Site başka bir yerden değiştirilmiş. Sayfa yenileniyor, değişikliğinizi tekrar yapın.');
    $d = temizle($g['icerik']); $d['rev'] = $rev + 1; $d['guncelleyen'] = $_SESSION['ad'] ?? ''; $d['guncelleme'] = date('c');
    // gunluk yedek (son 60 gun)
    if ($eski) {
        @mkdir($KASA_DATA . '/yedek', 0750, true);
        $y = $KASA_DATA . '/yedek/site-' . date('Y-m-d') . '.php';
        if (!is_file($y)) { @copy($ICERIK, $y); $l = glob($KASA_DATA . '/yedek/site-*.php') ?: []; sort($l); foreach (array_slice($l, 0, max(0, count($l) - 60)) as $s) @unlink($s); }
    }
    yaz($ICERIK, $d);
    // kullanilmayan ve 1 gunden eski fotograflari sil
    $kul = array_flip(kullanilanResimler($d));
    foreach (glob($YUKLEME . '/*.{jpg,png,webp}', GLOB_BRACE) ?: [] as $p) {
        $b = basename($p); if (!isset($kul[$b]) && resimAdi($b) !== '' && filemtime($p) < time() - 86400) @unlink($p);
    }
    cevap(200, ['rev' => $d['rev']]);

case 'resim':
    // Tarayici fotografi zaten kucultup gonderir; sunucu yine de dogrular ve (GD varsa) yeniden kaydeder.
    if (!is_dir($YUKLEME) && !@mkdir($YUKLEME, 0755, true)) hata(500, 'yuklemeler klasörü oluşturulamadı.');
    if (!is_writable($YUKLEME)) hata(500, 'yuklemeler klasörüne yazma izni yok.');
    $dosya = $_FILES['resim'] ?? null;
    if (!$dosya || ($dosya['error'] ?? 1) !== UPLOAD_ERR_OK) hata(400, 'Fotoğraf yüklenemedi' . (($dosya['error'] ?? 0) === UPLOAD_ERR_INI_SIZE ? ': dosya çok büyük.' : '.'));
    if ($dosya['size'] > 8 * 1024 * 1024) hata(400, 'Fotoğraf 8 MB\'tan büyük olamaz.');
    $bilgi = @getimagesize($dosya['tmp_name']);
    $tur = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'][$bilgi[2] ?? 0] ?? null;
    if (!$bilgi || !$tur) hata(400, 'Yalnızca JPG, PNG veya WEBP fotoğraf yüklenebilir.');
    if ($bilgi[0] * $bilgi[1] > 40000000) hata(400, 'Fotoğraf çözünürlüğü çok yüksek.');
    $ad = bin2hex(random_bytes(12));
    $hedef = $YUKLEME . '/' . $ad . '.jpg';
    $tamam = false;
    if (function_exists('imagecreatefromstring')) {
        // GD ile yeniden kaydet: gizli veriler (konum vb.) silinir, en fazla 1800 piksel
        $im = @imagecreatefromstring((string)file_get_contents($dosya['tmp_name']));
        if ($im) {
            $w = imagesx($im); $h = imagesy($im); $o = min(1, 1800 / max($w, $h));
            if ($o < 1) { $y = imagecreatetruecolor((int)round($w * $o), (int)round($h * $o)); imagecopyresampled($y, $im, 0, 0, 0, 0, imagesx($y), imagesy($y), $w, $h); imagedestroy($im); $im = $y; }
            $z = imagecreatetruecolor(imagesx($im), imagesy($im)); imagefill($z, 0, 0, imagecolorallocate($z, 255, 255, 255));
            imagecopy($z, $im, 0, 0, 0, 0, imagesx($im), imagesy($im)); imagedestroy($im);
            $tamam = imagejpeg($z, $hedef, 84); imagedestroy($z);
        }
    }
    if (!$tamam) { $hedef = $YUKLEME . '/' . $ad . '.' . $tur; if (!move_uploaded_file($dosya['tmp_name'], $hedef)) hata(500, 'Fotoğraf kaydedilemedi.'); }
    cevap(200, ['ad' => basename($hedef)]);

default:
    hata(404, 'Bilinmeyen işlem.');
}
