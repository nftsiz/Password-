<?php
// Ortak Kasa - sunucu tarafi (PHP 7.4 ve uzeri). Kayitlar data/ klasorunde saklanir.
declare(strict_types=1);

$KLASOR    = __DIR__ . '/data';  // Mumkunse public_html DISINA tasiyip yolu burada degistirin
$YEDEK_GUN = 60;                 // Gunluk yedeklerden en son kac tanesi saklansin
$OTURUM_GUN = 30;                // Giris kac gun acik kalsin

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function cevap(int $kod, array $d): void { http_response_code($kod); echo json_encode($d, JSON_UNESCAPED_UNICODE); exit; }
function hata(int $kod, string $m): void { cevap($kod, ['hata' => $m]); }

foreach ([$KLASOR, $KLASOR.'/yedek', $KLASOR.'/oturum'] as $k) { if (!is_dir($k)) @mkdir($k, 0750, true); }
if (!is_writable($KLASOR)) hata(500, 'data klasörüne yazma izni yok. Klasör iznini 755 (olmazsa 775) yapın.');

// Dosyalarin ilk satiri bir PHP engelleyicidir: .htaccess calismasa bile icerik disaridan okunamaz.
function oku(string $yol) {
    if (!is_file($yol)) return null;
    $t = (string)file_get_contents($yol); $i = strpos($t, "\n");
    return $i === false ? null : json_decode(substr($t, $i + 1), true);
}
function yaz(string $yol, array $d): void {
    $t = "<?php http_response_code(403); exit; ?>\n" . json_encode($d, JSON_UNESCAPED_UNICODE);
    $g = $yol . '.tmp';
    if (file_put_contents($g, $t, LOCK_EX) === false) hata(500, 'Dosya yazılamadı.');
    rename($g, $yol);
}
function kilitle(): void { global $KLASOR; static $f = null; if ($f !== null) return; $f = fopen($KLASOR.'/kilit.lock', 'c'); flock($f, LOCK_EX); }

$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
if (PHP_SAPI !== 'cli') {
    session_save_path($KLASOR.'/oturum');
    ini_set('session.gc_maxlifetime', (string)($OTURUM_GUN * 86400));
    session_name('kasa');
    session_set_cookie_params(['lifetime' => $OTURUM_GUN * 86400, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
    session_start();
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
}

$KUL  = $KLASOR . '/kullanicilar.php';
$VERI = $KLASOR . '/veri.php';   // Tek ortak kayit dosyasi. Yalnizca super kullanici okuyup yazar; normal kullanici sadece 'benim' ucundan kendi satirini gorur.
// (Ara surumden gocte kullanilir.)
function kimlik(string $ad): string { return substr(hash('sha256', $ad), 0, 20); }
function veriYol(string $ad): string { global $KLASOR; return $KLASOR . '/veri-' . kimlik($ad) . '.php'; }
// Kayitlar tek ortak dosyadadir ($VERI). Ara surumde her kullanicinin ayri dosyasi vardi: ilk super kullanicinin dosyasi
// (yoksa eski-ortak-veri.php) ortak dosya olarak geri alinir. Eski dosyalar silinmez, adlari degisir.
function eskiVeriyiTasi(): void {
    global $KLASOR, $VERI;
    if (is_file($VERI)) return;
    kilitle();
    if (is_file($VERI)) return;
    $kaynak = null;
    foreach (kullanicilar() as $ad => $x) {
        if (($x['rol'] ?? '') === 'admin') { if (is_file(veriYol((string)$ad))) $kaynak = veriYol((string)$ad); break; }
    }
    if ($kaynak === null && is_file($KLASOR . '/eski-ortak-veri.php')) $kaynak = $KLASOR . '/eski-ortak-veri.php';
    if ($kaynak === null) return;
    copy($kaynak, $VERI);
    if ($kaynak !== $KLASOR . '/eski-ortak-veri.php') rename($kaynak, $KLASOR . '/eski-' . basename($kaynak));
}
function kullanicilar(): array { global $KUL; return oku($KUL) ?: []; }
function girisli(): bool {
    if (empty($_SESSION['ad'])) return false;
    $k = kullanicilar(); $ad = $_SESSION['ad'];
    if (!isset($k[$ad])) { $_SESSION['ad'] = null; return false; }
    $_SESSION['rol'] = $k[$ad]['rol'];
    return true;
}
function gerekli(): void { if (!girisli()) hata(401, 'Oturum gerekli.'); }
function yonetici(): void { gerekli(); if (($_SESSION['rol'] ?? '') !== 'admin') hata(403, 'Bu islem icin süper kullanıcı yetkisi gerekir.'); }
function adTemizle($a): string {
    $a = mb_strtolower(trim((string)$a));
    if (!preg_match('/^[\p{L}0-9_.-]{3,32}$/u', $a)) hata(400, 'Kullanıcı adı 3-32 karakter olmalı (harf, rakam, nokta, tire, alt çizgi).');
    return $a;
}
function adminSayisi(array $k): int { return count(array_filter($k, function ($x) { return $x['rol'] === 'admin'; })); }

define('KASA', true);
require __DIR__ . '/bildirim.php';

// Zamanlanmis gorev (cron) ile otomatik hatirlatma. Iki yoldan biri:
//   Hosting panelindeki Cron Jobs:  php /tam/yol/api.php hatirlat
//   Ya da adres cagiran bir cron:  https://siteniz.com/kasa/api.php?a=hatirlat&anahtar=...   (anahtar yonetici panelinde yazar)
if (PHP_SAPI === 'cli') {
    if (($argv[1] ?? '') !== 'hatirlat') { fwrite(STDERR, "Kullanim: php api.php hatirlat\n"); exit(1); }
    echo json_encode(hatirlatmaCalistir(false, 'cron'), JSON_UNESCAPED_UNICODE), "\n"; exit(0);
}
if (($_GET['a'] ?? '') === 'hatirlat') {
    if (!hash_equals(vapid()['anahtar'], (string)($_GET['anahtar'] ?? ''))) hata(403, 'Geçersiz anahtar.');
    session_write_close(); ignore_user_abort(true); set_time_limit(300);
    cevap(200, hatirlatmaCalistir(false, 'adres'));
}

$a = $_GET['a'] ?? '';
$g = json_decode((string)file_get_contents('php://input'), true);
if (!is_array($g)) $g = [];

if ($a === 'durum') {
    $yanit = ['kurulu' => is_file($KUL), 'giris' => girisli(), 'kullanici' => $_SESSION['ad'] ?? null, 'rol' => $_SESSION['rol'] ?? null, 'csrf' => $_SESSION['csrf']];
    if (!hatirlatmaZamaniGeldi()) cevap(200, $yanit);
    // Cron kurulmamissa yedek: yaniti hemen gonder, hatirlatmalari ardindan calistir (kullanici beklemez).
    session_write_close(); ignore_user_abort(true); set_time_limit(300);
    $j = json_encode($yanit, JSON_UNESCAPED_UNICODE);
    header('Content-Length: ' . strlen($j)); header('Connection: close'); echo $j;
    if (function_exists('fastcgi_finish_request')) fastcgi_finish_request(); else { while (ob_get_level()) ob_end_flush(); flush(); }
    hatirlatmaCalistir(false, 'ziyaret'); exit;
}
if (!hash_equals($_SESSION['csrf'], (string)($_SERVER['HTTP_X_CSRF'] ?? ''))) hata(403, 'Güvenlik doğrulaması başarısız. Sayfayı yenileyin.');

switch ($a) {
case 'kurulum':
    kilitle();
    if (is_file($KUL)) hata(403, 'Kurulum zaten yapılmış.');
    $ad = adTemizle($g['ad'] ?? ''); $s = (string)($g['sifre'] ?? '');
    if (strlen($s) < 8) hata(400, 'Şifre en az 8 karakter olmalı.');
    yaz($KUL, [$ad => ['hash' => password_hash($s, PASSWORD_DEFAULT), 'rol' => 'admin']]);
    session_regenerate_id(true); $_SESSION['ad'] = $ad; $_SESSION['rol'] = 'admin';
    cevap(200, ['kullanici' => $ad, 'rol' => 'admin', 'csrf' => $_SESSION['csrf']]);

case 'giris':
    $ip = $_SERVER['REMOTE_ADDR'] ?? '?'; $dy = $KLASOR . '/deneme.php'; $t = time();
    $d = oku($dy) ?: [];
    foreach ($d as $k => $v) { if ($t - $v['t'] > 900) unset($d[$k]); }
    if (isset($d[$ip]) && $d[$ip]['n'] >= 5) hata(429, 'Çok fazla hatalı deneme. 15 dakika sonra tekrar deneyin.');
    $ad = mb_strtolower(trim((string)($g['ad'] ?? ''))); $k = kullanicilar();
    if (isset($k[$ad]) && password_verify((string)($g['sifre'] ?? ''), $k[$ad]['hash'])) {
        unset($d[$ip]); yaz($dy, $d);
        session_regenerate_id(true); $_SESSION['ad'] = $ad; $_SESSION['rol'] = $k[$ad]['rol'];
        cevap(200, ['kullanici' => $ad, 'rol' => $k[$ad]['rol'], 'csrf' => $_SESSION['csrf']]);
    }
    $d[$ip] = ['n' => ($d[$ip]['n'] ?? 0) + 1, 't' => $t]; yaz($dy, $d);
    hata(401, 'Kullanıcı adı veya şifre hatalı.');

case 'cikis':
    if (!empty($_SESSION['ad']) && !empty($g['endpoint'])) aboneSil((string)$g['endpoint'], (string)$_SESSION['ad']);
    $_SESSION = []; session_destroy(); cevap(200, ['tamam' => true]);

case 'yukle':
    yonetici(); eskiVeriyiTasi();
    $v = oku($VERI); $rev = (int)($v['rev'] ?? 0);
    if (isset($g['rev']) && (int)$g['rev'] === $rev) cevap(200, ['ayni' => true, 'rev' => $rev]);
    cevap(200, ['rev' => $rev, 'veri' => $v['veri'] ?? null]);

case 'kaydet':
    yonetici(); kilitle(); eskiVeriyiTasi();
    $v = oku($VERI); $rev = (int)($v['rev'] ?? 0);
    if ((int)($g['rev'] ?? -1) !== $rev) hata(409, 'Kayıtlar başka bir cihazda değişmiş.');
    $veri = $g['veri'] ?? null;
    if (!is_array($veri) || !isset($veri['uyeler']) || !is_array($veri['uyeler'])) hata(400, 'Geçersiz veri.');
    if (strlen(json_encode($veri)) > 5000000) hata(413, 'Veri çok büyük.');
    // Bos "odeme" PHP'de [] olur; sayfa onu dizi saniyip isaretleri kaydetmez. Her zaman nesne olarak sakla.
    if (!isset($veri['odeme']) || !is_array($veri['odeme']) || !$veri['odeme']) $veri['odeme'] = new stdClass();
    if (is_file($VERI)) {
        $y = $KLASOR . '/yedek/veri-' . date('Y-m-d') . '.php';
        if (!is_file($y)) copy($VERI, $y);
        $liste = glob($KLASOR . '/yedek/veri-*.php') ?: []; sort($liste);
        while (count($liste) > $YEDEK_GUN) unlink(array_shift($liste));
    }
    yaz($VERI, ['rev' => $rev + 1, 'veri' => $veri, 't' => time(), 'kim' => $_SESSION['ad']]);
    cevap(200, ['rev' => $rev + 1]);

case 'benim':
    // Normal kullanicinin gorebildigi: (1) kendi uyesinin aidat odemeleri, (2) kasa ozeti: yillik toplamlar, harcamalar ve harici gelirler.
    // Baska uyelerin tek tek odemeleri ASLA gonderilmez; yalnizca yil bazinda toplam aidat tutari hesaba katilir.
    gerekli(); eskiVeriyiTasi();
    $kul = kullanicilar()[$_SESSION['ad']]; $id = $kul['uyeId'] ?? null;
    $v = oku($VERI); $veri = $v['veri'] ?? [];
    $m = null; $tutarlar = [];
    foreach (($veri['uyeler'] ?? []) as $x) {
        $tutarlar[(int)($x['id'] ?? 0)] = (float)($x['tutar'] ?? 0);
        if ($id !== null && (int)($x['id'] ?? 0) === (int)$id) $m = $x;
    }
    $od = []; $oz = [];
    $yilOz = function (string $y) use (&$oz) { if (!isset($oz[$y])) $oz[$y] = ['aid' => 0.0, 'gel' => 0.0, 'har' => 0.0]; };
    foreach (($veri['odeme'] ?? []) as $key => $val) {
        $p = explode('|', (string)$key);
        if (count($p) !== 2 || !isset($tutarlar[(int)$p[0]])) continue;
        $t = $val === true ? $tutarlar[(int)$p[0]] : (float)$val;
        if ($t <= 0) continue;
        $y = substr($p[1], 0, 4); $yilOz($y); $oz[$y]['aid'] += $t;
        if ($m !== null && (int)$p[0] === (int)$id) $od[$p[1]] = $t;
    }
    $liste = function (string $tip) use ($veri, $yilOz, &$oz): array {
        $r = [];
        foreach (($veri[$tip] ?? []) as $x) {
            $t = (float)($x['tutar'] ?? 0); $y = substr((string)($x['tarih'] ?? ''), 0, 4); if ($y === '') continue;
            $yilOz($y); $oz[$y][$tip === 'gelir' ? 'gel' : 'har'] += $t;
            $r[] = ['tarih' => (string)$x['tarih'], 'baslik' => (string)($x['baslik'] ?? ''), 'kat' => (string)($x['kat'] ?? ''), 'tutar' => $t];
        }
        return $r;
    };
    $har = $liste('harcama'); $gel = $liste('gelir');
    foreach ($oz as $y => $t) foreach ($t as $n => $d) $oz[$y][$n] = round($d, 2);
    cevap(200, [
        'uye' => $m === null ? null : ['ad' => (string)$m['ad'], 'bas' => $m['bas'] ?? null, 'ayr' => $m['ayr'] ?? null],
        // Bildirimlerle ayni kurallara gore odenmemis aylar: giriste ust kisimda uyari olarak gosterilir.
        'eksik' => (function () use ($m, $veri) { $su = simdi(); $l = $m === null ? [] : odenmemisAylar($veri, $m, bAyar(), $su); return ['sayi' => count($l), 'aylar' => ayAdlari($l, $su)]; })(),
        'odeme' => $od ?: new stdClass(), 'ozet' => $oz ?: new stdClass(), 'harcama' => $har, 'gelir' => $gel,
    ]);

case 'kullanicilar':
    yonetici(); $l = [];
    foreach (kullanicilar() as $ad => $x) $l[] = ['ad' => $ad, 'uyeId' => isset($x['uyeId']) ? (int)$x['uyeId'] : null, 'rol' => $x['rol'] === 'admin' ? 'admin' : 'kullanici'];
    cevap(200, ['kullanicilar' => $l]);

case 'kullanici_kaydet':
    yonetici(); kilitle();
    $ad = adTemizle($g['ad'] ?? ''); $rol = ($g['rol'] ?? '') === 'admin' ? 'admin' : 'kullanici'; $s = (string)($g['sifre'] ?? '');
    $k = kullanicilar(); $var = isset($k[$ad]);
    $uyeId = array_key_exists('uyeId', $g) ? (($g['uyeId'] === null || $g['uyeId'] === '') ? null : (int)$g['uyeId']) : ($k[$ad]['uyeId'] ?? null);
    if ($uyeId !== null) {
        $veri = (oku($VERI)['veri'] ?? []); $bulundu = false;
        foreach (($veri['uyeler'] ?? []) as $x) { if ((int)($x['id'] ?? 0) === $uyeId) { $bulundu = true; break; } }
        if (!$bulundu) hata(400, 'Seçilen üye bulunamadı. Sayfayı yenileyip tekrar deneyin.');
        foreach ($k as $dn => $dx) { if ($dn !== $ad && isset($dx['uyeId']) && (int)$dx['uyeId'] === $uyeId) hata(400, 'Bu üye zaten "' . $dn . '" kullanıcısıyla eşleşmiş.'); }
    }
    if ($rol !== 'admin' && $uyeId === null) hata(400, 'Normal kullanıcı için bir üye seçin; kullanıcı yalnızca o üyenin aidatını görür.');
    if (!$var && strlen($s) < 8) hata(400, 'Yeni kullanıcı için şifre en az 8 karakter olmalı.');
    if ($s !== '' && strlen($s) < 8) hata(400, 'Şifre en az 8 karakter olmalı.');
    if ($var && $k[$ad]['rol'] === 'admin' && $rol !== 'admin' && adminSayisi($k) < 2) hata(400, 'Son süper kullanıcı normal kullanıcıya çevrilemez.');
    $k[$ad] = ['hash' => $s !== '' ? password_hash($s, PASSWORD_DEFAULT) : $k[$ad]['hash'], 'rol' => $rol, 'uyeId' => $uyeId];
    yaz($KUL, $k); cevap(200, ['tamam' => true]);

case 'kullanici_sil':
    yonetici(); kilitle();
    $ad = mb_strtolower(trim((string)($g['ad'] ?? ''))); $k = kullanicilar();
    if (!isset($k[$ad])) hata(404, 'Kullanıcı bulunamadı.');
    if ($ad === $_SESSION['ad']) hata(400, 'Kendi hesabınızı silemezsiniz.');
    if ($k[$ad]['rol'] === 'admin' && adminSayisi($k) < 2) hata(400, 'Son süper kullanıcı silinemez.');
    unset($k[$ad]); yaz($KUL, $k); kullaniciAboneleriniSil($ad); cevap(200, ['tamam' => true]);

// ---- Bildirimler ----
case 'abone_bilgi':
    gerekli(); cevap(200, ['anahtar' => vapid()['pub']]);

case 'abone_ol':
    gerekli(); aboneEkle((string)$_SESSION['ad'], is_array($g['abonelik'] ?? null) ? $g['abonelik'] : [], (string)($g['cihaz'] ?? ''));
    cevap(200, ['tamam' => true]);

case 'abone_sil':
    gerekli(); aboneSil((string)($g['endpoint'] ?? ''), (string)$_SESSION['ad']); cevap(200, ['tamam' => true]);

case 'bildirim_durum':
    yonetici(); $v = vapid(); $d = oku($B_DURUM) ?: []; $su = simdi(); $l = [];
    foreach (hatirlatmaListesi() as $x) $l[] = ['ad' => $x['ad'], 'rol' => $x['rol'], 'uye' => $x['uye'], 'aylar' => ayAdlari($x['aylar'], $su), 'ay' => count($x['aylar']), 'cihazlar' => $x['cihazlar'], 'son' => $x['son']];
    $yol = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    cevap(200, ['ayar' => bAyar(), 'liste' => $l, 'calisti' => $d['calisti'] ?? null, 'kaynak' => $d['kaynak'] ?? null,
        'gunluk' => array_reverse(array_slice($d['gunluk'] ?? [], -20)), 'saat' => $su->format('d.m.Y H:i'),
        'cronKomut' => 'php ' . __FILE__ . ' hatirlat',
        'cronAdres' => ($https ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'siteniz.com') . $yol . '/api.php?a=hatirlat&anahtar=' . $v['anahtar']]);

case 'bildirim_ayar':
    yonetici(); kilitle();
    $sayi = function (string $n, int $min, int $max) use ($g): int { $v = (int)($g[$n] ?? 0); if ($v < $min || $v > $max) hata(400, "Geçersiz değer: $n ($min-$max arası olmalı)."); return $v; };
    $y = ['acik' => !empty($g['acik']), 'gun' => $sayi('gun', 1, 28), 'aralik' => $sayi('aralik', 1, 30), 'geri' => $sayi('geri', 1, 24),
        'saatBas' => $sayi('saatBas', 0, 23), 'saatSon' => $sayi('saatSon', 1, 24),
        'baslik' => trim((string)($g['baslik'] ?? '')), 'metin' => trim((string)($g['metin'] ?? ''))];
    if ($y['saatSon'] <= $y['saatBas']) hata(400, 'Bitiş saati başlangıç saatinden sonra olmalı.');
    if ($y['baslik'] === '' || mb_strlen($y['baslik']) > 60) hata(400, 'Başlık 1-60 karakter olmalı.');
    if ($y['metin'] === '' || mb_strlen($y['metin']) > 300) hata(400, 'Mesaj 1-300 karakter olmalı.');
    yaz($B_AYAR, $y); cevap(200, ['tamam' => true]);

case 'bildirim_test':
    yonetici(); $ad = mb_strtolower(trim((string)($g['ad'] ?? '')));
    if (!isset(kullanicilar()[$ad])) hata(404, 'Kullanıcı bulunamadı.');
    $n = kullaniciyaGonder($ad, ['baslik' => 'Ortak Kasa', 'metin' => 'Test bildirimi: bildirimler bu cihazda çalışıyor.', 'etiket' => 'test']);
    if ($n === 0) hata(400, 'Gönderilemedi. Kullanıcının bildirim açık bir cihazı yok ya da cihaz kaydı artık geçersiz.');
    cevap(200, ['cihaz' => $n]);

case 'bildirim_duyuru':
    yonetici(); $bs = trim((string)($g['baslik'] ?? '')); $mt = trim((string)($g['metin'] ?? ''));
    if ($bs === '' || mb_strlen($bs) > 60 || $mt === '' || mb_strlen($mt) > 300) hata(400, 'Başlık 1-60, mesaj 1-300 karakter olmalı.');
    session_write_close(); ignore_user_abort(true); set_time_limit(300);
    $kisi = 0; $cihaz = 0;
    foreach (array_unique(array_column(abonelikler(), 'ad')) as $ad) { $n = kullaniciyaGonder((string)$ad, ['baslik' => $bs, 'metin' => $mt, 'etiket' => 'duyuru']); $cihaz += $n; if ($n) $kisi++; }
    kilitle(); $d = oku($B_DURUM) ?: []; $d['gunluk'][] = ['t' => time(), 'ad' => $kisi . ' kişi', 'tur' => 'duyuru', 'cihaz' => $cihaz, 'metin' => $bs . ': ' . $mt];
    $d['gunluk'] = array_slice($d['gunluk'], -50); yaz($B_DURUM, $d);
    cevap(200, ['kisi' => $kisi, 'cihaz' => $cihaz]);

case 'bildirim_calistir':
    yonetici(); session_write_close(); ignore_user_abort(true); set_time_limit(300);
    cevap(200, hatirlatmaCalistir(true, 'elle'));

default:
    hata(404, 'Bilinmeyen işlem.');
}
