# دقيقة — Daqeeqa

نظام وكيل المبيعات الذكي مع لوحة تحكم الأدمن.

## الملفات
- `index.html` — واجهة الوكيل (الصفحة الرئيسية للعميل / الموظف)
- `admin.html` — لوحة تحكم الأدمن (إدارة، تقارير، إعدادات)

## النشر السريع

### الخيار 1: Netlify (الأسهل)
1. ادخل على [app.netlify.com/drop](https://app.netlify.com/drop)
2. اسحب مجلد `daqeeqa_deploy` كامل
3. خلاص — رابط جاهز خلال 10 ثواني

### الخيار 2: Vercel
```bash
npm i -g vercel
cd daqeeqa_deploy
vercel --prod
```

### الخيار 3: GitHub Pages
1. أنشئ ريبو جديد على GitHub
2. ارفع الملفات: `git push`
3. Settings → Pages → Source: `main` branch
4. الرابط: `https://username.github.io/repo-name/`

### الخيار 4: Cloudflare Pages
1. ادخل [pages.cloudflare.com](https://pages.cloudflare.com)
2. اربط GitHub أو ارفع المجلد مباشرة
3. Build command: (فاضي) — Output directory: `/`

## الروابط بعد النشر
- الوكيل: `https://your-domain.com/`
- الأدمن: `https://your-domain.com/admin.html`

## ملاحظات أمنية
- ملف `admin.html` يفضّل حمايته بكلمة سر أو IP allowlist
- لو فيه API keys داخل الكود، انقلها لـ environment variables قبل النشر العام
- استخدم HTTPS (كل الخيارات أعلاه توفّره مجاناً)
