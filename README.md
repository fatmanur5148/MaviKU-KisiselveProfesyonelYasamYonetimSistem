    <!--
  Dosya: README.md
  Açıklama: MAVİKU İlk Sürüm (v1.0.0) kurulum, veritabanı yapılandırma ve
  AppServ üzerinde çalıştırma kılavuzu.
-->

# MAVİKU – Kişisel ve Profesyonel Yaşam Yönetim Sistemi (v1.0.0)

MAVİKU; kullanıcıların **görevlerini**, **projelerini**, **yaşam alanlarını**, **kişi kayıtlarını** ve **gelir-gider hareketlerini** tek bir platform üzerinden yönetmelerini sağlayan PHP + MySQL tabanlı web uygulamasıdır.

## Kurulum Adımları (AppServ)

1. **Projeyi Kopyalayın:**
   Proje klasörünü `C:\AppServ\www\maviku` dizinine yerleştirin.

2. **Veritabanını Oluşturun:**
   - Tarayıcıdan `http://localhost/phpmyadmin` adresine gidin.
   - `database/schema.sql` dosyasını içe aktarın (Import). Bu işlem `maviku_db` veritabanını ve tüm tabloları (`users`, `workspaces`, `areas`, `projects`, `tasks`, `contacts`, `financial_transactions`) oluşturur.

3. **Veritabanı Ayarlarını Kontrol Edin:**
   - Veritabanı bağlantı bilgilerini `MAVIKU_DB_HOST`, `MAVIKU_DB_PORT`, `MAVIKU_DB_NAME`, `MAVIKU_DB_USER` ve `MAVIKU_DB_PASS` ortam değişkenleriyle ayarlayın. Parola kaynak kodda saklanmaz; ortam değişkenlerini tanımladıktan sonra Apache'yi yeniden başlatın.

4. **Uygulamayı Çalıştırın:**
   - Tarayıcıdan `http://localhost/maviku/` adresini açın.
   - **Kayıt Ol** ekranından yeni bir hesap oluşturduğunuzda size özel çalışma alanınız ve 4 hazır yaşam alanınız (*Eğitim*, *İş Hayatı*, *Projeler*, *Özel Yaşam*) otomatik olarak oluşturulur.

