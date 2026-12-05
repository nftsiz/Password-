# Ortak Kasa – Kendi Hostinginize Kurulum

Kayıtlar tamamen sizin hostinginizde, `data/` klasöründe tutulur. Dış bir hizmete bağlı değildir.

## Gereksinimler
- PHP 7.4 veya üzeri (cPanel, Plesk, Hostinger, Natro, Turhost vb. hostinglerin hepsinde vardır)
- HTTPS (SSL) açık bir alan adı veya alt alan adı

## Kurulum (5 adım)
1. Bu klasörün içindekileri (`index.html`, `api.php`, `.htaccess`, `data/`) hostingde bir klasöre yükleyin (örn. `public_html/kasa`). Gizli dosyaların (`.htaccess`) yüklendiğinden emin olun.
2. `data` klasörünün izni 755 olsun. Kayıt hatası alırsanız 775 yapın.
3. Siteyi hemen açın (örn. `https://siteniz.com/kasa/`). İlk açılışta **süper kullanıcı** oluşturma ekranı gelir. Kullanıcı adı ve en az 8 karakterlik şifre belirleyin. Bunu yüklemeden hemen sonra yapın, çünkü ilk oluşturan kişi süper kullanıcı olur.
4. Kontrol: `https://siteniz.com/kasa/data/kullanicilar.php` adresini açın. Boş sayfa ya da "403 Forbidden" görmelisiniz. Kayıtların içeriğini görüyorsanız bana bildirin.
5. Üyeleri **Aidat** sekmesinden ekleyin. Sonra **Kullanıcılar** sekmesinden her üye için bir hesap oluşturun: kullanıcı adı, şifre ve **eşleşen üye**. Böylece kullanıcı adı ile üyenin adı birbirine bağlanır (bir üye yalnızca bir hesapla eşleşir).

## Kim ne görür?
- **Süper kullanıcı:** Her şeyi görür ve değiştirir: tüm üyelerin aidatları, harcamalar, harici gelirler, kullanıcılar. Aidat tablosunda üyeleri sırayla görür, ödeme alınan aya dokunup o ay ödenen tutarı girer. Üyenin yanında eşleşen kullanıcı adı etiket olarak görünür.
- **Normal kullanıcı:** Hiçbir şeyi değiştiremez, yalnızca görür:
  - Kendi hesabıyla eşleşen üyenin aidat durumu (hangi ay ödendi, ne kadar ödendi, hangi ay ödenmedi).
  - Seçili yıla ait **harcamalar**, **harici gelirler** ve **kasada kalan para** (önceki yıllardan devir dahil).
  - Başka üyelerin tek tek ödemeleri ona hiç gönderilmez; bu sunucu tarafında engellenir. Kasada kalan tutar, tüm aidatları da içeren toplam olarak hesaplanır, ama kimin ne ödediği görünmez.
- Şifreler çözülemeyecek şekilde saklanır, bu yüzden mevcut şifreyi göremezsiniz. Unutulan şifre için Kullanıcılar sekmesinde kullanıcıyı **Düzenle**, yeni şifreyi yazıp kaydedin.

## Aidat tutarları
Sabit aylık aidat yoktur. Aidat tablosunda bir aya dokunun, açılan pencereye o ay ödenen tutarı yazın. Bir üyenin tüm ödenmiş aylarını aynı tutara çekmek isterseniz pencerede **Bu üyenin tüm ödenmiş aylarını bu tutara ayarla** kutusunu işaretleyin.

## Önceki sürümden güncelleme
- Kayıtlar yine tek ortak dosyadadır (`data/veri.php`). Önceki ara sürümde her kullanıcıya ayrı dosya tutuluyordu; ilk süper kullanıcının dosyası ortak kayıt olarak geri alınır (dosyanın adı `eski-veri-...` olur, silinmez). Süper kullanıcı dışındaki kullanıcıların ayrı dosyalarındaki veriler kullanılmaz, dosyalar `data/` içinde durur.
- Eski ödeme işaretleri, üyede kayıtlı eski aylık tutarla tutar olarak dönüştürülür.
- Eski hesapların bir üyeyle eşleşmesi gerekir. Eşleşmeyen normal kullanıcı giriş yapınca "hesabınız henüz bir üyeyle eşleştirilmemiş" mesajını görür. Kullanıcılar sekmesinde **Düzenle** ile üyeyi seçin.

## Eski verileri taşıma
Claude'daki önceki sürümde **Yedek indir** düğmesine basıp dosyayı indirin. Yeni sitede süper kullanıcı olarak girin, **Yedekten geri yükle** ile o dosyayı seçin.

## Yedekleme
- Sunucu her gün ilk kayıtta bir önceki halin kopyasını `data/yedek/` içine alır ve son 60 günü saklar.
- Sayfadaki **Yedek indir** düğmesi güncel kayıtları bilgisayarınıza veya telefonunuza JSON dosyası olarak indirir. Ayda bir bunu Dropbox'a ya da başka bir yere atmanızı öneririm.
- Hosting panelinizin kendi yedeklemesi açıksa `data/` klasörü de yedeğe dahil olur.

## Güvenlik notları
- Şifreler çözülemeyecek şekilde (bcrypt) saklanır. 5 hatalı denemeden sonra 15 dakika beklenir.
- Kayıt dosyalarının ilk satırı bir engelleyicidir. `.htaccess` çalışmasa bile içerik tarayıcıdan okunamaz.
- Nginx kullanan hostinglerde `.htaccess` çalışmaz. Hosting desteğinden `data/` klasörüne web erişiminin kapatılmasını isteyin ya da `api.php` içindeki `$KLASOR` yolunu `public_html` dışındaki bir klasöre çevirin.
- Kullanıcıyı sildiğinizde yalnızca giriş hesabı silinir, üyenin aidat kayıtları kalır.
- Şifreyi unutursanız `data/kullanicilar.php` dosyasını silin ve siteyi açın. Yeni bir süper kullanıcı oluşturma ekranı gelir, kayıtlara dokunulmaz.  Dosyayı silme yetkisi yalnızca hosting hesabınızdadır.

## Güncelleme
Yeni sürümde `index.html` ve `api.php` dosyalarının üzerine yazın. `data/` klasörüne dokunmayın.
