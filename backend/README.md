# Daqeeqa Car — Backend Setup

Backend كامل بـ PHP + MySQL جاهز للرفع على Hostinger.

## خطوات التركيب (15 دقيقة)

### 1. إنشاء قاعدة البيانات

من **hPanel → Databases → MySQL Databases**:
- اسم القاعدة: `daqeeqa`
- المستخدم: `daqeeqa_user`
- باسوورد قوي

احفظ:
- الاسم الكامل (مع prefix): `u123456_daqeeqa`
- اسم المستخدم الكامل: `u123456_daqeeqa_user`
- الباسوورد

### 2. استيراد الجداول

- ادخل **phpMyAdmin** من hPanel
- اختر قاعدة البيانات
- اضغط **Import** → ارفع ملف `database.sql` → Go

### 3. تعديل ملف الإعدادات

افتح `config.php` وعدّل:
```php
define('DB_NAME', 'u123456_daqeeqa');         // الاسم الكامل
define('DB_USER', 'u123456_daqeeqa_user');    // المستخدم الكامل
define('DB_PASS', 'YOUR_PASSWORD_HERE');      // الباسوورد
define('APP_URL', 'https://daqeeqa-car.online');
```

### 4. رفع الملفات

ارفع كل محتويات هذا المجلد إلى `/public_html/daqeeqa-car/` عبر File Manager أو FTP.

التركيب النهائي:
```
/public_html/daqeeqa-car/
├── index.html
├── admin.html
├── login.html
├── config.php
├── .htaccess
├── api/
│   ├── helpers.php
│   ├── auth.php
│   ├── cars.php
│   ├── images.php
│   ├── finance.php
│   ├── settings.php
│   └── leads.php
└── uploads/
    └── cars/
```

### 5. ضبط الصلاحيات

من File Manager → كليك يمين على مجلد `uploads`:
- Permissions: **755**
- Apply to all subdirectories: ✓

### 6. تسجيل الدخول الأول

اذهب إلى: `https://daqeeqa-car.online/daqeeqa-car/login.html`

- **Username:** `admin`
- **Password:** `Daqeeqa@2025`

**⚠️ غيّر الباسوورد فوراً بعد أول دخول!**

---

## اختبار API

### اختبار سريع من المتصفح:

```
https://daqeeqa-car.online/daqeeqa-car/api/cars.php
```

المفروض ترجع JSON فيه قائمة فارغة (أو سيارات لو ضفت):
```json
{
    "success": true,
    "data": { "cars": [], "total": 0 }
}
```

### اختبار من Postman / curl:

**تسجيل دخول:**
```bash
curl -X POST https://daqeeqa-car.online/daqeeqa-car/api/auth.php?action=login \
  -H "Content-Type: application/json" \
  -d '{"username":"admin","password":"Daqeeqa@2025"}' \
  -c cookies.txt
```

**إضافة سيارة:**
```bash
curl -X POST https://daqeeqa-car.online/daqeeqa-car/api/cars.php \
  -H "Content-Type: application/json" \
  -b cookies.txt \
  -d '{"brand":"تويوتا","model":"كامري","year":2024,"price":120000}'
```

---

## API Endpoints

### Public (بدون تسجيل دخول):
| Method | Endpoint | الوصف |
|--------|----------|-------|
| GET | `/api/cars.php` | قائمة السيارات |
| GET | `/api/cars.php?id=1` | تفاصيل سيارة |
| GET | `/api/cars.php?featured=1` | السيارات المميزة |
| GET | `/api/finance.php` | جهات التمويل |
| GET | `/api/settings.php` | إعدادات الوكيل |
| POST | `/api/leads.php` | تسجيل استفسار |

### Admin (يتطلب تسجيل دخول):
| Method | Endpoint | الوصف |
|--------|----------|-------|
| POST | `/api/auth.php?action=login` | تسجيل دخول |
| POST | `/api/auth.php?action=logout` | تسجيل خروج |
| GET | `/api/auth.php?action=check` | فحص الجلسة |
| POST | `/api/cars.php` | إضافة سيارة |
| PUT | `/api/cars.php?id=1` | تعديل كامل |
| PATCH | `/api/cars.php?id=1` | تعديل جزئي |
| DELETE | `/api/cars.php?id=1` | حذف |
| POST | `/api/images.php` | رفع صورة (multipart) |
| DELETE | `/api/images.php?id=1` | حذف صورة |
| PATCH | `/api/images.php?id=1` | تعيين كرئيسية |
| POST | `/api/finance.php` | إضافة جهة تمويل |
| PUT | `/api/finance.php?id=1` | تعديل |
| DELETE | `/api/finance.php?id=1` | حذف |
| PUT | `/api/settings.php` | حفظ إعدادات |
| GET | `/api/leads.php` | قائمة الاستفسارات |
| PATCH | `/api/leads.php?id=1` | تحديث حالة |

---

## استكشاف الأخطاء

### "DB_CONNECTION_ERROR"
- تأكد من بيانات الاتصال في `config.php`
- تأكد من تخصيص المستخدم للقاعدة في hPanel

### "UNAUTHORIZED" مع كل request
- تأكد من تفعيل HTTPS (مطلوب للجلسات)
- في الواجهة، استخدم `credentials: 'include'` في fetch

### رفع الصور لا يعمل
- صلاحيات مجلد `uploads/cars/` = 755
- تأكد من `upload_max_filesize` في hPanel (افتراضي 2MB، زده إلى 8MB)

### CORS errors
- أضف دومينك في `ALLOWED_ORIGINS` داخل `config.php`

---

## الأمان

✅ كل كلمات السر مشفّرة بـ bcrypt
✅ كل queries بـ PDO Prepared Statements
✅ Rate limiting على login (5 محاولات/15 دقيقة)
✅ Rate limiting على leads (10 استفسارات/ساعة)
✅ Session cookies آمنة (HttpOnly, Secure, SameSite=Strict)
✅ Upload validation (نوع، حجم، MIME الفعلي)
✅ Activity log لكل عملية أدمن

---

## التطوير المستقبلي

- [ ] واجهة `login.html` (يبنيها المبرمج)
- [ ] تعديل `admin.html` لاستخدام APIs
- [ ] تعديل `index.html` لقراءة من APIs
- [ ] إضافة backup تلقائي
- [ ] Image thumbnails (auto-generate)
- [ ] WhatsApp/SMS notifications للـ leads الجديدة
