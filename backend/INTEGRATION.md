# دليل دمج الـ Backend مع ملفات HTML الحالية

## النظرة العامة

تم بناء طبقة `daqeeqa-sync.js` بحيث **لا تحتاج تعديل أي سطر في `admin.html` أو `index.html`**.

كل اللي تحتاجه: إضافة سطرين فقط في نهاية كل ملف.

---

## الخطوة 1: تعديل `index.html` (واجهة الوكيل)

افتح `index.html` وقبل وسم `</body>` مباشرة، أضف:

```html
<script>window.DAQEEQA_API_BASE = '/daqeeqa-car/api';</script>
<script src="daqeeqa-sync.js"></script>
```

**هذا كل شيء.** الوكيل:
- ✅ يقرأ السيارات من السيرفر تلقائياً
- ✅ يحدّث البيانات كل 30 ثانية بدون refresh
- ✅ يقرأ جهات التمويل وإعدادات الوكيل live

---

## الخطوة 2: تعديل `admin.html` (لوحة التحكم)

نفس الشيء، قبل `</body>`:

```html
<script>window.DAQEEQA_API_BASE = '/daqeeqa-car/api';</script>
<script src="daqeeqa-sync.js"></script>
```

**هذا كل شيء.** لوحة التحكم:
- ✅ تحوّل تلقائياً لـ login إذا لم تكن مسجل دخول
- ✅ كل تعديل في localStorage يُحفظ تلقائياً في السيرفر
- ✅ كل البيانات مزامنة مع قاعدة البيانات

---

## الخطوة 3: ضع زر "تسجيل الخروج" في admin.html (اختياري)

أضف في أي مكان مناسب:

```html
<button onclick="daqeeqaLogout()">تسجيل خروج</button>
```

---

## الخطوة 4: التركيب على Hostinger

ارفع كل هذه الملفات إلى `/public_html/daqeeqa-car/`:

```
/public_html/daqeeqa-car/
├── index.html              ← (موجود) + سطرين الـ script
├── admin.html              ← (موجود) + سطرين الـ script
├── login.html              ← (جديد) من الحزمة
├── daqeeqa-sync.js         ← (جديد) من الحزمة
├── config.php              ← (جديد) مع بيانات DB
├── .htaccess               ← (جديد)
├── api/
│   ├── helpers.php
│   ├── auth.php
│   ├── cars.php
│   ├── images.php
│   ├── finance.php
│   ├── settings.php
│   └── leads.php
└── uploads/cars/
```

---

## التحقق من نجاح الدمج

### اختبار الوكيل:
1. افتح `https://daqeeqa-car.online/daqeeqa-car/index.html`
2. اضغط F12 → Console
3. لازم تشوف: `[Daqeeqa] ✓ تم تحديث البيانات من السيرفر`

### اختبار الأدمن:
1. افتح `https://daqeeqa-car.online/daqeeqa-car/admin.html`
2. لازم يحوّلك تلقائياً لـ `login.html`
3. سجّل دخول: `admin` / `Daqeeqa@2025`
4. يحوّلك للأدمن، أضف سيارة جديدة
5. افتح صفحة الوكيل في نافذة ثانية → السيارة تظهر خلال 30 ثانية

---

## مزايا هذا الحل

| الميزة | الشرح |
|--------|-------|
| **صفر تعديلات** | الكود الحالي يشتغل كما هو |
| **زمن تطوير** | 5 دقائق دمج بدل ساعات |
| **سهل التراجع** | احذف السطرين وترجع للحالة القديمة |
| **مزامنة تلقائية** | كل تغيير محلي يُرسل للسيرفر بـ debounce ذكي |
| **Real-time للوكيل** | تحديث كل 30 ثانية |
| **حماية تلقائية** | الأدمن محمي، الوكيل عام |

---

## استكشاف الأخطاء

### "البيانات ما تتحدث في الأدمن"
- افتح Console (F12) وشوف لو فيه error
- تأكد إن `config.php` فيه بيانات DB صحيحة
- جرّب: `https://daqeeqa-car.online/daqeeqa-car/api/cars.php` لازم ترجع JSON

### "ما يحوّلني للـ login"
- تأكد إن مسار `daqeeqa-sync.js` صحيح
- تأكد إن `DAQEEQA_API_BASE` نفس مسار مجلد api/

### "السيارات تنحفظ في localStorage بس ما تروح للسيرفر"
- تأكد من تسجيل الدخول كأدمن
- شوف الـ Network tab في DevTools → لازم تشوف requests على api/cars.php

---

## ملاحظات للمستقبل

هذا الحل **يكفي للبداية والإطلاق السريع**. لاحقاً، لما يكبر المشروع، يفضّل:

1. **استبدال طبقة المزامنة بـ API calls مباشرة** في الكود (أنظف وأسرع)
2. **WebSocket أو Pusher** بدل polling كل 30 ثانية (تحديث فوري)
3. **Image upload UI** يستخدم `api/images.php` مباشرة بدل base64 في localStorage
4. **CSRF tokens** للنماذج الحساسة

لكن للإطلاق الحالي — هذا الحل كافي وآمن.
