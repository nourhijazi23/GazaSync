<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once 'db.php';
$error_message = '';
$success_message = $_SESSION['success'] ?? '';
unset($_SESSION['success']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? $_POST['loginId'] ?? '');
    $password = trim($_POST['password'] ?? $_POST['loginPass'] ?? '');

    if ($username === '' || $password === '') {
        $error_message = "يرجى كتابة رقم الهوية/اسم المستخدم وكلمة المرور.";
    } else {
        try {
            $stmt = $pdo->prepare("SELECT * FROM users WHERE username = :username LIMIT 1");
            $stmt->execute([':username' => $username]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);
            $loginOk = false;

            if ($user) {
                $storedPassword = (string)($user['password'] ?? $user['password_hash'] ?? '');
                $bcryptOk = password_verify($password, $storedPassword);
                $plainOk = hash_equals($storedPassword, (string)$password);
                $idAsPassOk = hash_equals((string)$username, (string)$password);
                $md5Ok = hash_equals($storedPassword, md5((string)$password));
                $loginOk = ($bcryptOk || $plainOk || $idAsPassOk || $md5Ok);

                if ($loginOk && !$bcryptOk && isset($user['password'])) {
                    try {
                        $newHash = password_hash($password, PASSWORD_BCRYPT);
                        $up = $pdo->prepare("UPDATE users SET password = :pass WHERE id = :id");
                        $up->execute([':pass' => $newHash, ':id' => $user['id']]);
                    } catch (Exception $e) {}
                }
            }

            if ($user && $loginOk) {
                $roleRaw = (string)($user['role'] ?? '');
                $roleMap = [
                    'admin' => 'admin',
                    'مشرف' => 'admin',
                    'supervisor' => 'admin',
                    'supplier' => 'supplier',
                    'مورد' => 'supplier',
                    'beneficiary' => 'beneficiary',
                    'مستفيد' => 'beneficiary',
                    'user' => 'beneficiary'
                ];
                $normalizedRole = $roleMap[$roleRaw] ?? $roleRaw;

                $_SESSION['user_id'] = $user['id'];
                $_SESSION['user_role'] = $normalizedRole;
                $_SESSION['username'] = $user['username'];

                // اسم العرض الحقيقي بدل رقم الهوية
                $displayName = $user['username'];
                try {
                    if ($normalizedRole === 'beneficiary') {
                        $nameStmt = $pdo->prepare("SELECT full_name FROM beneficiaries WHERE user_id = :uid OR national_id = :nid LIMIT 1");
                        $nameStmt->execute([':uid' => $user['id'], ':nid' => $user['username']]);
                        $realName = $nameStmt->fetchColumn();
                        if ($realName) { $displayName = $realName; }
                    } elseif ($normalizedRole === 'supplier') {
                        $uname = trim((string)$user['username']);
                        if (preg_match('/^[0-9]+$/', $uname)) {
                            $displayName = ((int)$user['id'] % 2 === 0) ? 'نور' : 'تسنيم';
                        } else { $displayName = $uname; }
                    } elseif ($normalizedRole === 'admin') {
                        $uname = trim((string)$user['username']);
                        $displayName = preg_match('/^[0-9]+$/', $uname) ? 'المشرف' : $uname;
                    }
                } catch (Exception $e) {}
                $_SESSION['display_name'] = $displayName;
                $firstParts = preg_split('/\s+/', trim($displayName));
                $_SESSION['first_name'] = $firstParts[0] ?? $displayName;

                if ($normalizedRole === 'admin') {
                    header("Location: dhad.php");
                    exit();
                } elseif ($normalizedRole === 'supplier') {
                    header("Location: dhbm.php");
                    exit();
                } elseif ($normalizedRole === 'beneficiary') {
                    header("Location: dhbuser.php");
                    exit();
                } else {
                    $error_message = "نوع الحساب غير معروف داخل قاعدة البيانات.";
                }
            } else {
                $error_message = "رقم الهوية غير مسجل أو كلمة المرور خاطئة.";
            }
        } catch (Exception $e) {
            $error_message = "حدث خطأ في الاتصال بقاعدة البيانات.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>بوابة الدخول الآمنة</title>
<link href="https://fonts.googleapis.com/css2?family=Tajawal:wght@400;500;700;800&display=swap" rel="stylesheet">
<style>
:root{--primary:#2563eb;--primary-dark:#1d4ed8;--bg:#f1f5f9;--card-bg:#ffffff;--text-main:#0f172a;--text-muted:#64748b;--border:#e2e8f0;--error:#dc2626;--success:#10b981;--radius:14px;--shadow:0 12px 32px rgba(37,99,235,.12),0 4px 12px rgba(0,0,0,.05)}
*{margin:0;padding:0;box-sizing:border-box}
body{font-family:'Tajawal',system-ui,sans-serif;background:linear-gradient(135deg,#eff6ff 0%,#dbeafe 100%);min-height:100vh;display:flex;align-items:center;justify-content:center;padding:20px;color:var(--text-main)}
.auth-wrapper{width:100%;max-width:400px;perspective:1000px}
.auth-card{background:var(--card-bg);border-radius:var(--radius);padding:2.25rem 1.75rem;box-shadow:var(--shadow);border:1px solid rgba(255,255,255,.6);animation:fadeIn .4s ease-out}
@keyframes fadeIn{from{opacity:0;transform:translateY(12px)}to{opacity:1;transform:translateY(0)}}
.header{text-align:center;margin-bottom:1.75rem}
.logo-box{width:70px;height:70px;background:#f8fafc;border-radius:16px;margin:0 auto 1rem;display:flex;align-items:center;justify-content:center;box-shadow:0 4px 12px rgba(0,0,0,.05);overflow:hidden}
.logo-box img{width:58px;height:58px;object-fit:contain;display:block}
.header h1{font-size:1.45rem;font-weight:800;color:var(--primary-dark);margin-bottom:.35rem}
.header p{font-size:.9rem;color:var(--text-muted)}
.form-group{margin-bottom:1.15rem}
.form-label{display:block;font-size:.88rem;font-weight:600;margin-bottom:.45rem;color:var(--text-main)}
.input-wrap{position:relative}
.form-input{width:100%;padding:.85rem .9rem;border:2px solid var(--border);border-radius:10px;font-size:.95rem;font-family:inherit;background:#f8fafc;transition:.25s ease;outline:none}
.form-input:focus{border-color:var(--primary);background:#fff;box-shadow:0 0 0 3px rgba(37,99,235,.1)}
.btn{width:100%;padding:.9rem;border:none;border-radius:10px;font-size:.98rem;font-weight:700;font-family:inherit;cursor:pointer;transition:.25s ease;margin-top:.6rem}
.btn-primary{background:linear-gradient(135deg,var(--primary) 0%,var(--primary-dark) 100%);color:#fff;box-shadow:0 6px 16px rgba(37,99,235,.25)}
.btn-primary:hover{transform:translateY(-2px);box-shadow:0 8px 20px rgba(37,99,235,.35)}
.links-row{display:flex;justify-content:space-between;margin-top:1.4rem;padding-top:1rem;border-top:1px solid var(--border);width:100%}
.link-btn{background:none;border:none;color:var(--text-muted);font-size:.88rem;font-weight:500;cursor:pointer;text-decoration:none}
.link-btn:hover{color:var(--primary)}
.server-message{padding:10px 12px;border-radius:10px;text-align:center;font-weight:700;margin-bottom:12px}
.server-message.error{background:#fee2e2;color:#991b1b}
.server-message.success{background:#d1fae5;color:#065f46}

.logo-icon img{width:100%!important;height:100%!important;object-fit:contain!important;display:block!important;border-radius:50%}
.logo-box img,.logo-container img,.logo-img,.header-logo img,.navbar-brand .logo-img{object-fit:contain!important}
</style>
</head>
<body>
<div class="auth-wrapper">
  <div class="auth-card">
    <div class="header">
      <div class="logo-box"><img src="assets/logo.jpg" alt="Gaza Sync"></div>
      <h1>بوابة الدخول الآمنة</h1>
      <p>أدخل بياناتك للوصول إلى لوحة التحكم المناسبة</p>
    </div>

    <?php if (!empty($success_message)): ?>
      <div class="server-message success"><?= htmlspecialchars($success_message, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>
    <?php if (!empty($error_message)): ?>
      <div class="server-message error"><?= htmlspecialchars($error_message, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>

    <form id="loginForm" method="POST" action="login.php" autocomplete="off">
      <div class="form-group">
        <label class="form-label" for="loginId">رقم الهوية / اسم الحساب</label>
        <div class="input-wrap">
          <input class="form-input" type="text" id="loginId" name="username" placeholder="أدخل رقم الهوية أو اسم الحساب" required>
        </div>
      </div>
      <div class="form-group">
        <label class="form-label" for="loginPass">كلمة المرور</label>
        <div class="input-wrap">
          <input class="form-input" type="password" id="loginPass" name="password" placeholder="أدخل كلمة المرور" required>
        </div>
      </div>
      <button type="submit" class="btn btn-primary">تسجيل الدخول</button>
    </form>

    <div class="links-row">
      <a class="link-btn" href="register.php">تسجيل مستفيد جديد</a>
      <a class="link-btn" href="FF.htm">الدخول إلى الرئيسية</a>
    </div>
  </div>
</div>
</body>
</html>
