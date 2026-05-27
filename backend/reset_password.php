<?php
/**
 * Reset Password Tool
 * استخدم هذا الملف لتعيين كلمة سر جديدة لحساب الأدمن.
 *
 * ⚠️ تحذير أمني: احذف هذا الملف من السيرفر فور الانتهاء!
 *
 * طريقة الاستخدام:
 * 1. ارفع هذا الملف لـ /public_html/daqeeqa-car/
 * 2. افتح: https://daqeeqa-car.online/daqeeqa-car/reset_password.php
 * 3. أدخل اسم المستخدم وكلمة السر الجديدة
 * 4. احذف الملف من File Manager
 */

require_once __DIR__ . '/config.php';

$message = '';
$success = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm = $_POST['confirm'] ?? '';

    if (empty($username) || empty($password)) {
        $message = 'اسم المستخدم وكلمة السر مطلوبة';
    } elseif (strlen($password) < 8) {
        $message = 'كلمة السر يجب أن تكون 8 أحرف على الأقل';
    } elseif ($password !== $confirm) {
        $message = 'كلمتا السر غير متطابقتين';
    } else {
        try {
            $hash = password_hash($password, PASSWORD_BCRYPT);

            // Check if user exists
            $check = db()->prepare('SELECT id FROM admin_users WHERE username = ?');
            $check->execute([$username]);

            if ($check->fetch()) {
                // Update existing user
                $stmt = db()->prepare('UPDATE admin_users SET password_hash = ? WHERE username = ?');
                $stmt->execute([$hash, $username]);
                $message = "تم تحديث كلمة سر المستخدم: $username";
            } else {
                // Create new admin
                $stmt = db()->prepare('INSERT INTO admin_users (username, password_hash, full_name, role) VALUES (?, ?, ?, ?)');
                $stmt->execute([$username, $hash, 'المدير العام', 'super_admin']);
                $message = "تم إنشاء حساب أدمن جديد: $username";
            }
            $success = true;
        } catch (Exception $e) {
            $message = 'خطأ: ' . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="UTF-8">
<title>إعادة تعيين كلمة السر — دقيقة كار</title>
<style>
* { margin: 0; padding: 0; box-sizing: border-box; font-family: Arial, Tahoma, sans-serif; }
body {
    min-height: 100vh;
    display: flex;
    align-items: center;
    justify-content: center;
    background: linear-gradient(135deg, #0a1929 0%, #1a3a5c 100%);
    padding: 20px;
}
.box {
    background: rgba(255,255,255,0.05);
    backdrop-filter: blur(20px);
    border: 1px solid rgba(255,255,255,0.1);
    border-radius: 20px;
    padding: 40px;
    width: 100%;
    max-width: 480px;
    box-shadow: 0 20px 60px rgba(0,0,0,0.4);
}
h1 { color: #4fc3f7; font-size: 26px; margin-bottom: 8px; text-align: center; }
.subtitle { color: #94a3b8; text-align: center; margin-bottom: 30px; font-size: 14px; }
.warning {
    background: rgba(239,68,68,0.15);
    border: 1px solid rgba(239,68,68,0.4);
    color: #fca5a5;
    padding: 14px;
    border-radius: 10px;
    margin-bottom: 20px;
    font-size: 13px;
    line-height: 1.6;
}
.warning strong { color: #fef2f2; }
.form-group { margin-bottom: 18px; }
label { display: block; color: #cbd5e1; font-size: 14px; margin-bottom: 8px; font-weight: 600; }
input {
    width: 100%;
    padding: 13px 16px;
    background: rgba(255,255,255,0.08);
    border: 1px solid rgba(255,255,255,0.15);
    border-radius: 10px;
    color: #fff;
    font-size: 15px;
    direction: ltr;
    text-align: right;
}
input:focus {
    outline: none;
    border-color: #4fc3f7;
    background: rgba(79,195,247,0.08);
}
button {
    width: 100%;
    padding: 14px;
    background: linear-gradient(135deg, #4fc3f7 0%, #2196f3 100%);
    color: #fff;
    border: none;
    border-radius: 10px;
    font-size: 16px;
    font-weight: 700;
    cursor: pointer;
    margin-top: 10px;
}
button:hover { transform: translateY(-2px); }
.msg {
    padding: 14px;
    border-radius: 10px;
    margin-bottom: 20px;
    font-size: 14px;
    text-align: center;
}
.msg.success { background: rgba(34,197,94,0.15); border: 1px solid rgba(34,197,94,0.3); color: #86efac; }
.msg.error { background: rgba(239,68,68,0.15); border: 1px solid rgba(239,68,68,0.3); color: #fca5a5; }
.next {
    margin-top: 20px;
    padding: 16px;
    background: rgba(79,195,247,0.1);
    border: 1px solid rgba(79,195,247,0.3);
    border-radius: 10px;
    color: #93c5fd;
    font-size: 13px;
    line-height: 1.8;
}
.next code { background: rgba(0,0,0,0.3); padding: 2px 8px; border-radius: 4px; color: #fde68a; }
</style>
</head>
<body>
<div class="box">
    <h1>🔑 إعادة تعيين كلمة السر</h1>
    <p class="subtitle">دقيقة كار — أداة الأدمن</p>

    <div class="warning">
        <strong>⚠️ تحذير أمني:</strong><br>
        احذف هذا الملف من File Manager فور الانتهاء.<br>
        تركه على السيرفر = ثغرة أمنية خطيرة.
    </div>

    <?php if ($message): ?>
        <div class="msg <?= $success ? 'success' : 'error' ?>"><?= htmlspecialchars($message) ?></div>
    <?php endif; ?>

    <?php if ($success): ?>
        <div class="next">
            ✅ تم بنجاح. الخطوات التالية:<br><br>
            1. ادخل لـ <code>login.html</code> وجرب الباسوورد الجديد<br>
            2. ارجع لـ File Manager في Hostinger<br>
            3. <strong>احذف ملف reset_password.php نهائياً</strong>
        </div>
    <?php else: ?>
        <form method="POST">
            <div class="form-group">
                <label>اسم المستخدم</label>
                <input type="text" name="username" value="admin" required>
            </div>
            <div class="form-group">
                <label>كلمة السر الجديدة (8 أحرف على الأقل)</label>
                <input type="password" name="password" required minlength="8">
            </div>
            <div class="form-group">
                <label>تأكيد كلمة السر</label>
                <input type="password" name="confirm" required minlength="8">
            </div>
            <button type="submit">تعيين كلمة السر</button>
        </form>
    <?php endif; ?>
</div>
</body>
</html>
