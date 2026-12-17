<?php
// Ortak Kasa - bildirimler (Web Push). api.php tarafindan yuklenir; tek basina calismaz.
// Harici kutuphane ya da ucretli servis gerekmez: PHP'nin openssl ve curl eklentileri yeterlidir.
// Telefon/bilgisayar/tablet tarayicisinin kendi push servisi (Google, Mozilla, Apple, Microsoft) kullanilir; ucretsizdir.
if (!defined('KASA')) { http_response_code(403); exit; }

$SAAT_DILIMI = 'Europe/Istanbul';
$SITE_ADRESI = 'https://elizi.siz.icu';               // Bildirim servislerine (ozellikle Apple) bildirilen site adresi
$B_VAPID = $KLASOR . '/vapid.php';            // Sunucunun push anahtarlari (ilk kullanimda otomatik uretilir)
$B_ABONE = $KLASOR . '/abonelikler.php';      // Hangi kullanicinin hangi cihazlari bildirim aliyor
$B_AYAR  = $KLASOR . '/bildirim-ayar.php';    // Hatirlatma ayarlari (yonetici panelinden degisir)
$B_DURUM = $KLASOR . '/bildirim-durum.php';   // Kime en son ne zaman hatirlatma gitti, gonderim gunlugu
$B_AYLAR = ['Ocak','Şubat','Mart','Nisan','Mayıs','Haziran','Temmuz','Ağustos','Eylül','Ekim','Kasım','Aralık'];
// Sunucu yalnizca bu adreslerdeki push servislerine istek atar (baska adreslere istek attirilamaz).
$B_IZINLI = ['fcm.googleapis.com', 'push.services.mozilla.com', 'push.apple.com', 'notify.windows.com'];

// Windows sunucularda (Plesk/IIS) PHP, openssl ayar dosyasini bulamazsa anahtar uretemez.
// Bu yuzden kucuk bir ayar dosyasi data/ icine bir kez yazilir ve her anahtar islemine verilir. Linux'ta da zararsizdir.
function ecAyar(): array {
    global $KLASOR; $y = $KLASOR . '/openssl.cnf';
    if (!is_file($y) || strpos((string)@file_get_contents($y), 'default_bits') === false) @file_put_contents($y, "[ req ]\ndefault_bits = 2048\ndistinguished_name = req_distinguished_name\n[ req_distinguished_name ]\n");
    $a = ['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1', 'private_key_bits' => 2048];
    if (is_file($y)) $a['config'] = $y;
    return $a;
}
function ecUret() {
    $k = openssl_pkey_new(ecAyar());
    if (!$k) $k = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
    return $k;
}
function b64u(string $s): string { return rtrim(strtr(base64_encode($s), '+/', '-_'), '='); }
function b64uCoz(string $s): string { return (string)base64_decode(strtr($s, '-_', '+/') . str_repeat('=', (4 - strlen($s) % 4) % 4)); }
function simdi(): DateTimeImmutable { global $SAAT_DILIMI; return new DateTimeImmutable('now', new DateTimeZone($SAAT_DILIMI)); }

function bAyar(): array {
    global $B_AYAR;
    $v = [
        'acik' => true,       // Otomatik hatirlatma acik mi
        'gun' => 5,           // Bu ayin aidati ayin bu gunune kadar odenmediyse ertesi gun "odenmedi" sayilir
        'aralik' => 3,        // Ayni kisiye kac gunde bir hatirlatma gitsin
        'geri' => 6,          // Gecmise donuk en fazla kac ay kontrol edilsin (bu ay dahil)
        'saatBas' => 10,      // Otomatik gonderim bu saatten once yapilmaz
        'saatSon' => 21,      // ve bu saatten sonra yapilmaz
        'baslik' => 'Aidat hatırlatması',
        'metin' => 'Merhaba {ad}, {aylar} aidatınız henüz ödenmemiş görünüyor. Ödediyseniz bu mesajı dikkate almayın.',
    ];
    return array_merge($v, oku($B_AYAR) ?: []);
}

// VAPID: sunucunun push servislerine kendini tanittigi anahtar cifti. Bir kez uretilir, degistirilirse tum cihazlar yeniden abone olmalidir.
function vapid(): array {
    global $B_VAPID;
    $v = oku($B_VAPID);
    if ($v && !empty($v['pem']) && !empty($v['pub'])) return $v;
    kilitle();
    $v = oku($B_VAPID);
    if ($v && !empty($v['pem'])) return $v;
    $k = ecUret();
    if (!$k) hata(500, 'Bildirim anahtarı üretilemedi (PHP openssl). Ayrıntı: ' . (string)openssl_error_string());
    if (!openssl_pkey_export($k, $pem, null, ecAyar()) && !openssl_pkey_export($k, $pem)) hata(500, 'Bildirim anahtarı kaydedilemedi. Ayrıntı: ' . (string)openssl_error_string());
    $v = ['pem' => $pem, 'pub' => b64u(ecNokta($k)), 'anahtar' => bin2hex(random_bytes(16)), 't' => time()];
    yaz($B_VAPID, $v);
    return $v;
}
function ecNokta($k): string {
    $d = openssl_pkey_get_details($k)['ec'];
    return "\x04" . str_pad($d['x'], 32, "\0", STR_PAD_LEFT) . str_pad($d['y'], 32, "\0", STR_PAD_LEFT);
}
// Tarayicinin verdigi ham P-256 acik anahtarini (65 bayt) openssl'in okuyabilecegi PEM bicimine cevirir.
function ecPem(string $nokta) {
    $der = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . $nokta;
    return openssl_pkey_get_public("-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END PUBLIC KEY-----\n");
}
// openssl imzasi DER bicimindedir; JWT (ES256) icin 64 baytlik r||s gerekir.
function derHam(string $der): string {
    $i = 2; if (ord($der[1]) & 0x80) $i += ord($der[1]) & 0x7f;
    $parca = function () use ($der, &$i) { $n = ord($der[$i + 1]); $v = substr($der, $i + 2, $n); $i += 2 + $n; return str_pad(ltrim($v, "\0"), 32, "\0", STR_PAD_LEFT); };
    return $parca() . $parca();
}

function abonelikler(): array { global $B_ABONE; return oku($B_ABONE) ?: []; }
function aboneYaz(array $a): void { global $B_ABONE; yaz($B_ABONE, $a); }
function izinliAdres(string $url): bool {
    global $B_IZINLI;
    $p = parse_url($url);
    if (($p['scheme'] ?? '') !== 'https' || empty($p['host']) || isset($p['user']) || isset($p['port'])) return false;
    $h = strtolower($p['host']);
    foreach ($B_IZINLI as $z) { if ($h === $z || substr($h, -strlen($z) - 1) === '.' . $z) return true; }
    return false;
}
function aboneEkle(string $ad, array $s, string $cihaz): void {
    $e = (string)($s['endpoint'] ?? ''); $p = (string)($s['keys']['p256dh'] ?? ''); $au = (string)($s['keys']['auth'] ?? '');
    if (strlen($e) > 1000 || !izinliAdres($e)) hata(400, 'Bu tarayıcının bildirim adresi desteklenmiyor.');
    if (strlen(b64uCoz($p)) !== 65 || strlen(b64uCoz($au)) < 16) hata(400, 'Geçersiz bildirim anahtarı.');
    kilitle(); $a = abonelikler(); $id = substr(hash('sha256', $e), 0, 24);
    // Apple, VAPID 'sub' alaninda gercek bir adres ister: sitenin adresi saklanir.
    $site = preg_match('/^[a-z0-9.-]+(:\d+)?$/i', (string)($_SERVER['HTTP_HOST'] ?? '')) ? 'https://' . $_SERVER['HTTP_HOST'] : '';
    $a[$id] = ['ad' => $ad, 'site' => $site, 'endpoint' => $e, 'p256dh' => $p, 'auth' => $au, 'cihaz' => mb_substr(trim($cihaz), 0, 40) ?: 'Cihaz', 't' => $a[$id]['t'] ?? time(), 'son' => time()];
    // Bir kullanicinin en fazla 10 cihazi tutulur; fazlasi en eskiden silinir.
    $kendi = array_filter($a, function ($x) use ($ad) { return $x['ad'] === $ad; });
    uasort($kendi, function ($x, $y) { return $x['son'] <=> $y['son']; });
    while (count($kendi) > 10) { $sil = array_key_first($kendi); unset($kendi[$sil], $a[$sil]); }
    aboneYaz($a);
}
function aboneSil(string $endpoint, ?string $ad = null): void {
    kilitle(); $a = abonelikler(); $id = substr(hash('sha256', $endpoint), 0, 24);
    if (isset($a[$id]) && ($ad === null || $a[$id]['ad'] === $ad)) { unset($a[$id]); aboneYaz($a); }
}
function kullaniciAboneleriniSil(string $ad): void {
    kilitle(); $a = abonelikler(); $n = count($a);
    $a = array_filter($a, function ($x) use ($ad) { return $x['ad'] !== $ad; });
    if (count($a) !== $n) aboneYaz($a);
}

// Bildirimi cihaza ozel olarak sifreler ve imzalar (RFC 8291 + RFC 8292). [basliklar, govde] dondurur.
function pushHazirla(array $ab, array $icerik, int $ttl = 172800): ?array {
    global $SITE_ADRESI;
    $v = vapid();
    $uaPub = b64uCoz($ab['p256dh']); $auth = b64uCoz($ab['auth']);
    // 1) Gecici anahtar + ortak sir (ECDH)
    $gk = ecUret();
    if (!$gk) return null;
    $asPub = ecNokta($gk);
    $ortak = openssl_pkey_derive(ecPem($uaPub), $gk, 32);
    if ($ortak === false) return null;
    // 2) Anahtar turetme ve AES-128-GCM sifreleme
    $ikm = hash_hkdf('sha256', $ortak, 32, "WebPush: info\0" . $uaPub . $asPub, $auth);
    $tuz = random_bytes(16);
    $cek = hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\0", $tuz);
    $nonce = hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\0", $tuz);
    $sifreli = openssl_encrypt(json_encode($icerik, JSON_UNESCAPED_UNICODE) . "\x02", 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $etiket);
    $govde = $tuz . pack('N', 4096) . chr(65) . $asPub . $sifreli . $etiket;
    // 3) VAPID imzasi (JWT, ES256)
    $p = parse_url($ab['endpoint']);
    $jwt = b64u('{"typ":"JWT","alg":"ES256"}') . '.' . b64u(json_encode(['aud' => 'https://' . $p['host'], 'exp' => time() + 43200, 'sub' => !empty($ab['site']) ? $ab['site'] : $SITE_ADRESI]));
    openssl_sign($jwt, $imza, $v['pem'], OPENSSL_ALGO_SHA256);
    $jwt .= '.' . b64u(derHam($imza));
    $basliklar = ['Authorization: vapid t=' . $jwt . ', k=' . $v['pub'], 'TTL: ' . $ttl, 'Urgency: normal',
        'Content-Type: application/octet-stream', 'Content-Encoding: aes128gcm', 'Content-Length: ' . strlen($govde)];
    return [$basliklar, $govde];
}
// Tek bir cihaza bildirim gonderir. HTTP durum kodunu dondurur (201 = basarili, 404/410 = cihaz kaydi artik gecersiz).
function pushGonder(array $ab, array $icerik): int {
    $h = pushHazirla($ab, $icerik);
    if ($h === null) return 0;
    [$basliklar, $govde] = $h;
    if (function_exists('curl_init')) {
        $c = curl_init($ab['endpoint']);
        curl_setopt_array($c, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $govde, CURLOPT_HTTPHEADER => $basliklar, CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 15, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_FOLLOWLOCATION => false, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS]);
        curl_exec($c); $kod = (int)curl_getinfo($c, CURLINFO_HTTP_CODE); curl_close($c);
        return $kod;
    }
    $ctx = stream_context_create(['http' => ['method' => 'POST', 'header' => implode("\r\n", $basliklar), 'content' => $govde, 'timeout' => 15, 'ignore_errors' => true, 'follow_location' => 0]]);
    @file_get_contents($ab['endpoint'], false, $ctx);
    return isset($http_response_header[0]) && preg_match('/\s(\d{3})\s?/', $http_response_header[0], $m) ? (int)$m[1] : 0;
}

// Bir kullanicinin tum cihazlarina gonderir. Artik gecersiz olan (404/410) cihaz kayitlari silinir. Basarili cihaz sayisini dondurur.
function kullaniciyaGonder(string $ad, array $icerik): int {
    $basarili = 0; $olu = [];
    foreach (abonelikler() as $id => $ab) {
        if ($ab['ad'] !== $ad) continue;
        $kod = pushGonder($ab, $icerik);
        if ($kod >= 200 && $kod < 300) $basarili++;
        elseif ($kod === 404 || $kod === 410) $olu[] = $id;
    }
    if ($olu) { kilitle(); $a = abonelikler(); foreach ($olu as $id) unset($a[$id]); aboneYaz($a); }
    return $basarili;
}

// Uyenin odenmemis aylari: ayarlardaki kadar geriye bakar, bu ayi ancak ayin 'gun'u gecince sayar, uyenin katilis/ayrilis tarihlerine uyar.
function odenmemisAylar(array $veri, array $uye, array $ayar, DateTimeImmutable $su): array {
    $son = $su->format('Y-m'); if ((int)$su->format('j') <= (int)$ayar['gun']) $son = $su->modify('first day of last month')->format('Y-m');
    $bas = $su->modify('first day of this month')->modify('-' . max(0, (int)$ayar['geri'] - 1) . ' months')->format('Y-m');
    $r = []; $od = $veri['odeme'] ?? [];
    for ($d = new DateTimeImmutable($bas . '-01'); $d->format('Y-m') <= $son; $d = $d->modify('+1 month')) {
        $a = $d->format('Y-m');
        if (!empty($uye['bas']) && $a < $uye['bas']) continue;
        if (!empty($uye['ayr']) && $a > substr((string)$uye['ayr'], 0, 7)) continue;
        $v = $od[$uye['id'] . '|' . $a] ?? null;
        if ($v === true || (is_numeric($v) && (float)$v > 0)) continue;
        $r[] = $a;
    }
    return $r;
}
function ayAdlari(array $aylar, DateTimeImmutable $su): string {
    global $B_AYLAR; $y = $su->format('Y');
    $l = array_map(function ($a) use ($B_AYLAR, $y) { $ad = $B_AYLAR[(int)substr($a, 5) - 1]; return substr($a, 0, 4) === $y ? $ad : $ad . ' ' . substr($a, 0, 4); }, $aylar);
    return count($l) > 1 ? implode(', ', array_slice($l, 0, -1)) . ' ve ' . end($l) : (string)($l[0] ?? '');
}
// Her normal kullanici icin: eslesen uye, odenmemis aylar, cihaz sayisi, son hatirlatma
function hatirlatmaListesi(): array {
    global $VERI, $B_DURUM;
    $ayar = bAyar(); $su = simdi(); $veri = oku($VERI)['veri'] ?? []; $durum = oku($B_DURUM) ?: [];
    $uyeler = []; foreach (($veri['uyeler'] ?? []) as $m) $uyeler[(int)($m['id'] ?? 0)] = $m;
    $cihaz = []; foreach (abonelikler() as $ab) { $cihaz[$ab['ad']][] = $ab['cihaz']; }
    $l = [];
    foreach (kullanicilar() as $ad => $k) {
        $ad = (string)$ad; $m = isset($k['uyeId']) ? ($uyeler[(int)$k['uyeId']] ?? null) : null;
        $l[$ad] = ['ad' => $ad, 'rol' => $k['rol'], 'uye' => $m ? (string)$m['ad'] : null, 'uyeKayit' => $m,
            'aylar' => $m ? odenmemisAylar($veri, $m, $ayar, $su) : [], 'cihazlar' => $cihaz[$ad] ?? [], 'son' => $durum['son'][$ad] ?? null];
    }
    return $l;
}

// Odemesi eksik olanlara hatirlatma gonderir.
// $zorla = false: otomatik calisma. Ayar kapaliysa, saat araligi disindaysa ya da kisiye son 'aralik' gun icinde gonderildiyse atlar.
// $zorla = true: yonetici "simdi gonder" dedi. Aralik ve saat beklenmez.
function hatirlatmaCalistir(bool $zorla = false, string $kaynak = 'otomatik'): array {
    global $B_DURUM;
    $ayar = bAyar(); $su = simdi(); $saat = (int)$su->format('G');
    $rapor = ['gonderilen' => 0, 'atlanan' => 0, 'cihazsiz' => 0, 'borclu' => 0, 'eslesmemis' => 0, 'basarisiz' => 0, 'not' => ''];
    if (!$zorla && !$ayar['acik']) { $rapor['not'] = 'Otomatik hatırlatma kapalı.'; return $rapor; }
    if (!$zorla && ($saat < (int)$ayar['saatBas'] || $saat >= (int)$ayar['saatSon'])) { $rapor['not'] = 'Gönderim saatleri dışında.'; return $rapor; }
    kilitle();
    $durum = oku($B_DURUM) ?: []; $durum['son'] = $durum['son'] ?? []; $durum['gunluk'] = $durum['gunluk'] ?? [];
    $durum['calisti'] = time(); $durum['kaynak'] = $kaynak;
    foreach (hatirlatmaListesi() as $ad => $x) {
        // Bir uyeyle eslesmis her hesap (super kullanici da olsa) hatirlatma alir.
        if (!$x['uyeKayit']) { $rapor['eslesmemis']++; continue; }
        if (!$x['aylar']) continue;
        $rapor['borclu']++;
        if (!$x['cihazlar']) { $rapor['cihazsiz']++; continue; }
        if (!$zorla && $x['son'] !== null && time() - (int)$x['son'] < (int)$ayar['aralik'] * 86400 - 7200) { $rapor['atlanan']++; continue; }
        $metin = strtr((string)$ayar['metin'], ['{ad}' => (string)$x['uyeKayit']['ad'], '{aylar}' => ayAdlari($x['aylar'], $su), '{sayi}' => (string)count($x['aylar'])]);
        $n = kullaniciyaGonder($ad, ['baslik' => (string)$ayar['baslik'], 'metin' => $metin, 'etiket' => 'aidat']);
        if ($n > 0) {
            $rapor['gonderilen']++; $durum['son'][$ad] = time();
            $durum['gunluk'][] = ['t' => time(), 'ad' => $ad, 'tur' => $zorla ? 'elle' : 'otomatik', 'cihaz' => $n, 'metin' => $metin];
        } else $rapor['basarisiz']++;
    }
    $durum['gunluk'] = array_slice($durum['gunluk'], -50);
    yaz($B_DURUM, $durum);
    return $rapor;
}

// Cron kurulmamis hostinglerde yedek: siteye biri girdiginde, son calismadan 6 saat gecmisse hatirlatmalar arka planda calistirilir.
function hatirlatmaZamaniGeldi(): bool {
    global $B_DURUM, $B_VAPID;
    global $B_ABONE;
    if (!is_file($B_VAPID) || !is_file($B_ABONE)) return false;
    $d = oku($B_DURUM) ?: [];
    return time() - (int)($d['calisti'] ?? 0) > 6 * 3600;
}
