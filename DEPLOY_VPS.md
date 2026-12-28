# دليل رفع موقع «بريدة فيو» وربطه بقاعدة بيانات Neon (VPS / PHP)

## 1. تفعيل إضافة PostgreSQL في PHP (`pdo_pgsql`)
- **في cPanel / WHM:** افتح **Select PHP Version** (أو **MultiPHP Manager / EasyApache**) وفعّل إضافة **`pdo_pgsql`**.
- **في Ubuntu / Debian (أمر SSH):**
  ```bash
  sudo apt update && sudo apt install -y php-pgsql
  sudo systemctl restart apache2   # أو php8.x-fpm عند استخدام Nginx
  ```
- للتأكد من التفعيل:
  ```bash
  php -m | grep -i pdo_pgsql
  ```

## 2. إعداد رابط قاعدة بيانات Neon (`config.php`)
1. انسخ ملف `config.example.php` إلى `config.php`.
2. الصق رابط الاتصال (`Connection string`) من لوحة تحكم **Neon** داخل حقل `'database_url'` (مع بقاء `?sslmode=require`).
3. يُفضّل ضبط صلاحيات الملف على السيرفر:
   ```bash
   chmod 600 config.php
   ```
   *(ملاحظة: يمكن أيضاً تمرير الرابط عبر متغير البيئة `DATABASE_URL` بدلاً من `config.php`.)*

## 3. رفع الملفات إلى السيرفر
ارفع جميع ملفات المشروع (بما فيها مجلد `api/` والصور وملف `.htaccess`) إلى مجلد الموقع (`public_html` أو `/var/www/...`).  
- **ملاحظة:** يُفضّل إعادة تسمية `واحة النخيل - مجتمع سكني متكامل.html` على السيرفر إلى `index.html` ليعمل كصفحة رئيسية مباشرة.
- **ملاحظة لمستخدمي Nginx:** أضف قاعدة منع الوصول إلى الملفات الحساسة لأن Nginx لا يقرأ `.htaccess`:
  ```nginx
  location ~* /(config\.php|config\.example\.php|schema\.sql|DEPLOY_VPS\.md|\.env|\.gitignore)$ {
      deny all;
      return 404;
  }
  location ~ /\. {
      deny all;
  }
  ```

## 4. إنشاء الجدول والتحقق
- سيُنشأ جدول `interest_leads` **تلقائياً** عند أول إرسال ناجح للنموذج.
- أو يمكنك تنفيذه يدوياً مسبقاً من ملف `schema.sql` عبر **SQL Editor** داخل لوحة تحكم Neon.
- بعد الرفع، افتح الموقع وجرّب إرسال طلب تجريبي وتأكد من ظهوره في جدول `interest_leads` داخل Neon.
