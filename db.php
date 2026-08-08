<?php
// 1. تعريف متغيرات الاتصال بسيرفر قاعدة البيانات
$host    = 'localhost';
$db_name = 'gaza_sync_db';
$username = 'root';
$password = ''; // الافتراضي في سيرفر XAMPP المحلي يكون فارغاً
$charset  = 'utf8mb4'; // الترميز الشامل لدعم اللغة العربية والرموز بدقة

// 2. إعداد رابط مصدر البيانات (Data Source Name - DSN)

$dsn = "mysql:host=$host;
              dbname=$db_name;
              charset=$charset";

// 3. مصفوفة خيارات الـ PDO لضبط حماية وتكامل البيانات
$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION, // تحويل أخطاء قاعدة البيانات إلى استثناءات برمجية لسهولة اصطيادها
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,       // جلب الصفوف على شكل مصفوفة ترابطية (اسم الحقل => القيمة)
    PDO::ATTR_EMULATE_PREPARES   => false,                  //  إجبار النظام على استخدام الاستعلامات المجهزة الحقيقية لتعزيز الأمان وحماية الموقع من ثغرات sql
];

try {
    // 4. محاولة إنشاء كائن PDO والاتصال الفعلي
    $pdo = new PDO($dsn, $username, $password, $options);
} catch (PDOException $e) {
    // 5. في حال فشل الاتصال (مثلاً السيرفر مطفأ) يتم إيقاف تشغيل الصفحة وعرض رسالة الخطأ
    die("خطأ في الاتصال بقاعدة البيانات: " . $e->getMessage());
}
function gs_table_exists(PDO $pdo, string $table): bool {
    try {
        $stmt = $pdo->prepare("SHOW TABLES LIKE :t");
        $stmt->execute([':t' => $table]);
        return (bool)$stmt->fetchColumn();
    } catch (Exception $e) {
        return false;
    }
}

function gs_column_exists(PDO $pdo, string $table, string $column): bool {
    try {
        $stmt = $pdo->prepare("SHOW COLUMNS FROM `$table` LIKE :c");
        $stmt->execute([':c' => $column]);
        return (bool)$stmt->fetchColumn();
    } catch (Exception $e) {
        return false;
    }
}

function gs_h($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}


?>

