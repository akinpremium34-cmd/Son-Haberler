HABER (Sabah tarzı) - PHP / MySQL

ÖZELLİKLER
- Admin şifreli (PHP session)
- Haber ekleme (başlık + içerik + kategori + görsel dosyası)
- Görsel URL'siz: upload klasörüne yüklenir
- Kategoriye göre filtreleme (index.php?cat=GUNDEM vb.)
- Haber silme (admin panelinden)
- Karanlık mod (tarayıcı localStorage ile)

KURULUM
1) XAMPP/WAMP/Laragon kur (Apache + MySQL)
2) Bu klasörü web root altına koy:
   - XAMPP: .../xampp/htdocs/haber-php-mysql/
3) MySQL'de schema.sql'i çalıştır:
   - phpMyAdmin > Import > schema.sql
4) config.php içindeki DB ayarlarını kendi bilgisayarına göre düzenle.
5) Tarayıcıdan aç:
   - Site: http://localhost/haber-php-mysql/index.php
   - Admin: http://localhost/haber-php-mysql/admin.php

ADMIN GİRİŞ
- Kullanıcı: admin
- Şifre: admin123

NOTLAR
- uploads/ klasörü yazılabilir olmalı (genelde sorun olmaz). Linux'ta izin gerekebilir.
- Görsel boyutu varsayılan 5MB (config.php ile değiştirilebilir).
