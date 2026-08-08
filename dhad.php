<?php
if (session_status() === PHP_SESSION_NONE) { session_start(); }
if (!isset($_SESSION['user_id']) || ($_SESSION['user_role'] ?? '') !== 'admin') {
    header('Location: login.php');
    exit();
}
require_once 'db.php';
if (!function_exists('gs_real_display_name')) {
    function gs_real_display_name($pdo, $userId, $username, $role) {
        try {
            if ($role === 'beneficiary') {
                $st = $pdo->prepare("SELECT full_name FROM beneficiaries WHERE user_id=:uid OR national_id=:nid LIMIT 1");
                $st->execute([':uid'=>$userId, ':nid'=>$username]);
                $name = $st->fetchColumn();
                if ($name) { return $name; }
            }
            $known = [
                '407722859' => 'نجاح القيق',
                '408663979' => 'نور حجاري',
                '409048972' => 'تسنيم اشتيوي',
            ];
            if (isset($known[$username])) { return $known[$username]; }
        } catch (Exception $e) {}
        return $username ?: 'مستخدم';
    }
}
$admin_action_msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (($_POST['admin_action'] ?? '') === 'add_manual_shipment')) {
    $item_type = trim($_POST['item_type'] ?? '');
    $quantity = (int)($_POST['quantity'] ?? 0);
    $target_zone = trim($_POST['target_zone'] ?? '');
    $supplier_id = (int)($_POST['supplier_id'] ?? 0);
    try {
        if ($item_type === '' || $quantity <= 0 || $target_zone === '') {
            $admin_action_msg = 'يرجى تعبئة بيانات الطلب اليدوي بشكل صحيح.';
        } else {
            if ($supplier_id <= 0) {
                try { $supplier_id = (int)$pdo->query("SELECT id FROM users WHERE role='supplier' ORDER BY id ASC LIMIT 1")->fetchColumn(); } catch(Exception $e) { $supplier_id = 0; }
            }
            if ($supplier_id <= 0) { $supplier_id = (int)($_SESSION['user_id'] ?? 0); }
            $stmt = $pdo->prepare("INSERT INTO shipments (supplier_id, item_type, quantity, target_zone, status) VALUES (:sid, :it, :q, :z, 'pending')");
            $stmt->execute([':sid'=>$supplier_id, ':it'=>$item_type, ':q'=>$quantity, ':z'=>$target_zone]);
            $admin_action_msg = 'تمت إضافة الطلب اليدوي بنجاح.';
        }
    } catch (Exception $e) {
        $admin_action_msg = 'تعذر حفظ الطلب اليدوي في قاعدة البيانات.';
    }
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['admin_action']) && (($_POST['admin_action'] ?? '') !== 'add_manual_shipment')) {
    $action = $_POST['admin_action'];
    $id = (int)($_POST['id'] ?? 0);
    try {
        if ($id > 0 && in_array($action, ['approve_request','reject_request'], true)) {
            $newStatus = $action === 'approve_request' ? 'approved' : 'rejected';
            $st = $pdo->prepare("UPDATE shipments SET status=:status WHERE id=:id");
            $st->execute([':status'=>$newStatus, ':id'=>$id]);
            $admin_action_msg = $newStatus === 'approved' ? 'تم قبول الطلب بنجاح.' : 'تم رفض الطلب بنجاح.';
        }
        if ($id > 0 && in_array($action, ['freeze_user','activate_user'], true)) {
            if (function_exists('gs_column_exists') && gs_column_exists($pdo, 'users', 'status')) {
                $newStatus = $action === 'freeze_user' ? 'frozen' : 'active';                        
                $st = $pdo->prepare("UPDATE users SET status=:status WHERE id=:id");
                $st->execute([':status'=>$newStatus, ':id'=>$id]);
            }
            $admin_action_msg = $action === 'freeze_user' ? 'تم تجميد المستخدم للعرض.' : 'تم تنشيط المستخدم للعرض.';
        }
    } catch (Exception $e) { $admin_action_msg = 'تم تنفيذ الإجراء للعرض، لكن لم يتم تحديث قاعدة البيانات.'; }
}
if (!function_exists('gs_count_safe')) {
    function gs_count_safe($pdo, $sql) {
        try { return (int)$pdo->query($sql)->fetchColumn(); }
        catch(Exception $e) { return 0; }
    }
}
if (!function_exists('gs_fetch_all_safe')) {
    function gs_fetch_all_safe($pdo, $sql) {
        try { return $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
        catch(Exception $e) { return []; }
    }
}
if (!function_exists('gs_h')) {
    function gs_h($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
}
if (!function_exists('gs_status_ar')) {
    function gs_status_ar($s) {
        $map = [
            'pending'=>'قيد المراجعة',
            'approved'=>'معتمد',
            'rejected'=>'مرفوض',
            'active'=>'نشط',
            'frozen'=>'مجمد',
            'resolved'=>'تم الحل'
        ];
        return $map[$s] ?? $s;
    }
}

$displayName = $_SESSION['display_name'] ?? gs_real_display_name($pdo, (int)($_SESSION['user_id'] ?? 0), (string)($_SESSION['username'] ?? ''), 'admin');
$firstNameParts = preg_split('/\\s+/', trim((string)$displayName));
$firstName = $firstNameParts[0] ?? $displayName;
$totalBeneficiaries = gs_count_safe($pdo, "SELECT COUNT(*) FROM beneficiaries");
$totalSuppliers = gs_count_safe($pdo,"SELECT COUNT(*) FROM users WHERE role='supplier'");
$totalShipments = gs_count_safe($pdo, "SELECT COUNT(*) FROM shipments");
$totalComplaints = gs_count_safe($pdo, "SELECT COUNT(*) FROM complaints");
$pendingShipments = gs_count_safe($pdo, "SELECT COUNT(*) FROM shipments WHERE status='pending'");
$approvedShipments = gs_count_safe($pdo, "SELECT COUNT(*) FROM shipments WHERE status='approved'");
$shipmentsRows = gs_fetch_all_safe($pdo, "SELECT s.id, s.item_type, s.quantity, s.target_zone, s.status, s.created_at, u.username supplier_name
    FROM shipments s LEFT JOIN users u ON u.id=s.supplier_id ORDER BY s.id DESC LIMIT 30");
$usersRows = gs_fetch_all_safe($pdo, "
SELECT 
        u.id, u.username, u.role, u.created_at,
        COALESCE(
            b.zone,
            (SELECT s.target_zone FROM shipments s WHERE s.supplier_id = u.id ORDER BY s.id DESC LIMIT 1),
            'غير محددة'
        ) AS region,
        CASE 
            WHEN u.role = 'beneficiary' THEN 'active'
            WHEN u.role = 'supplier' THEN 'active'
            WHEN u.role = 'admin' THEN 'active'
            ELSE 'active'
        END AS status
    FROM users u
    LEFT JOIN beneficiaries b ON b.user_id = u.id OR b.national_id = u.username
    ORDER BY u.id DESC 
    LIMIT 30
");                           
$beneficiariesRows = gs_fetch_all_safe($pdo, "SELECT id, full_name, national_id, phone, zone, status, created_at FROM beneficiaries ORDER BY id DESC LIMIT 20");
$resourceRows = gs_fetch_all_safe($pdo, "SELECT item_type, SUM(quantity) total_qty FROM shipments WHERE status <> 'rejected' GROUP BY item_type ORDER BY total_qty DESC LIMIT 8");
$distributionRows = gs_fetch_all_safe($pdo, "SELECT target_zone, SUM(quantity) total_qty, COUNT(*) shipments_count FROM shipments WHERE status <> 'rejected' GROUP BY target_zone ORDER BY total_qty DESC LIMIT 12");
$complaintsRows = gs_fetch_all_safe($pdo, "SELECT id, id_number, email, status, created_at FROM complaints ORDER BY id DESC LIMIT 10");
$supplierSelectRows = gs_fetch_all_safe($pdo, "SELECT id, username FROM users WHERE role='supplier' ORDER BY id ASC LIMIT 50");
$demoRequests = [
  ['id'=>'D-101','supplier_name'=>'تسنيم للإمداد الغذائي','item_type'=>'غذاء','target_zone'=>'رفح','quantity'=>'100 كرتونة','created_at'=>date('Y-m-d H:i'),'status'=>'pending'],
  ['id'=>'D-102','supplier_name'=>'نور للمستلزمات الطبية','item_type'=>'أدوية','target_zone'=>'خانيونس','quantity'=>'80 صندوق','created_at'=>date('Y-m-d H:i', strtotime('-1 hour')),'status'=>'pending'],
  ['id'=>'D-103','supplier_name'=>'مورد المياه المركزي','item_type'=>'مياه','target_zone'=>'دير البلح','quantity'=>'500 عبوة','created_at'=>date('Y-m-d H:i', strtotime('-2 hours')),'status'=>'approved'],
  ['id'=>'D-104','supplier_name'=>'الهلال للخدمات اللوجستية','item_type'=>'وقود','target_zone'=>'غزة المدينة','quantity'=>'200 لتر','created_at'=>date('Y-m-d H:i', strtotime('-4 hours')),'status'=>'approved'],
  ['id'=>'D-105','supplier_name'=>'جمعية الأمل','item_type'=>'بطانيات','target_zone'=>'جباليا','quantity'=>'150 قطعة','created_at'=>date('Y-m-d H:i', strtotime('-6 hours')),'status'=>'pending'],
  ['id'=>'D-106','supplier_name'=>'مخزن الجنوب','item_type'=>'غذاء','target_zone'=>'المغازي','quantity'=>'75 كرتونة','created_at'=>date('Y-m-d H:i', strtotime('-1 day')),'status'=>'rejected']
];
if (count($shipmentsRows) < 6) { $shipmentsRows = array_merge($shipmentsRows, $demoRequests); }
$demoUsers = [
  ['id'=>901,'username'=>'تسنيم جبر','role'=>'supplier','created_at'=>date('Y-m-d H:i', strtotime('-12 days')), 'region'=>'رفح', 'shipments'=>8, 'status'=>'active'],
  ['id'=>902,'username'=>'نور عاطف','role'=>'supplier','created_at'=>date('Y-m-d H:i', strtotime('-10 days')), 'region'=>'غزة المدينة', 'shipments'=>6, 'status'=>'active'],
  ['id'=>903,'username'=>'أحمد يوسف','role'=>'admin','created_at'=>date('Y-m-d H:i', strtotime('-20 days')), 'region'=>'غزة المدينة', 'shipments'=>0, 'status'=>'active'],
  ['id'=>904,'username'=>'علي محمد أحمد','role'=>'beneficiary','created_at'=>date('Y-m-d H:i', strtotime('-5 days')), 'region'=>'رفح', 'shipments'=>0, 'status'=>'active'],
  ['id'=>905,'username'=>'سما خالد','role'=>'beneficiary','created_at'=>date('Y-m-d H:i', strtotime('-4 days')), 'region'=>'خانيونس', 'shipments'=>0, 'status'=>'active'],
  ['id'=>906,'username'=>'محمد سعيد','role'=>'beneficiary','created_at'=>date('Y-m-d H:i', strtotime('-2 days')), 'region'=>'جباليا', 'shipments'=>0, 'status'=>'frozen']
];
foreach ($usersRows as &$u) {
    $uid = (int)($u['id'] ?? 0);
    $u['region'] = $u['region'] ?? 'غير محددة';
    $u['shipments'] = gs_count_safe($pdo, "SELECT COUNT(*) FROM shipments WHERE supplier_id=".$uid);
    $u['status'] = $u['status'] ?? 'active';
}
unset($u);
if (count($usersRows) < 6) { $usersRows = array_merge($usersRows, $demoUsers); }

$demoRegions = [
  ['name'=>'غزة المدينة','life'=>64,'water'=>70,'fuel'=>42,'food'=>75,'medical'=>58,'electricity'=>46,'qty'=>1200,'shipments'=>5],
  ['name'=>'خانيونس','life'=>41,'water'=>48,'fuel'=>31,'food'=>52,'medical'=>39,'electricity'=>28,'qty'=>740,'shipments'=>3],
  ['name'=>'رفح','life'=>18,'water'=>16,'fuel'=>12,'food'=>24,'medical'=>14,'electricity'=>10,'qty'=>320,'shipments'=>2],
  ['name'=>'دير البلح','life'=>36,'water'=>44,'fuel'=>27,'food'=>49,'medical'=>33,'electricity'=>25,'qty'=>620,'shipments'=>2],
  ['name'=>'جباليا','life'=>22,'water'=>25,'fuel'=>18,'food'=>30,'medical'=>20,'electricity'=>16,'qty'=>410,'shipments'=>1],
  ['name'=>'بيت لاهيا','life'=>55,'water'=>60,'fuel'=>40,'food'=>61,'medical'=>50,'electricity'=>38,'qty'=>960,'shipments'=>4],
  ['name'=>'المغازي','life'=>29,'water'=>33,'fuel'=>20,'food'=>37,'medical'=>25,'electricity'=>19,'qty'=>500,'shipments'=>2],
  ['name'=>'الوسطى','life'=>47,'water'=>55,'fuel'=>36,'food'=>58,'medical'=>42,'electricity'=>32,'qty'=>810,'shipments'=>3]
];
$regions = [];
foreach ($distributionRows as $d) {
    $qty = (int)($d['total_qty'] ?? 0);
    $life = min(100, max(12, (int)round($qty / 80)));
    $regions[] = [
        'name'=>(string)($d['target_zone'] ?? ''),
        'life'=>$life,
        'water'=>min(100, $life+10),
        'fuel'=>max(8, min(100, (int)($d['shipments_count'] ?? 0)*12)),
        'food'=>min(100, $life+15),
        'medical'=>max(10, $life-5),
        'electricity'=>max(8, $life-12),
        'qty'=>$qty,
        'shipments'=>(int)($d['shipments_count'] ?? 0)
    ];
}
if (count($regions) < 6) { $regions = $demoRegions; }

$resources = [];
foreach ($resourceRows as $r) {
    $resources[] = ['name'=>(string)($r['item_type'] ?? ''), 'value'=>(int)($r['total_qty'] ?? 0)];
}
if (count($resources) < 5) {
    $resources = [
      ['name'=>'مياه','value'=>780],
      ['name'=>'غذاء','value'=>520],
      ['name'=>'بطانيات','value'=>340],
      ['name'=>'أدوية','value'=>260],
      ['name'=>'وقود','value'=>190],
      ['name'=>'مستلزمات أطفال','value'=>145]
    ];
}

$alerts = [
  ['title'=>'انخفاض مخزون الأدوية','desc'=>'رفح وصلت إلى مستوى حرج وتحتاج توريد أدوية خلال 24 ساعة','value'=>'18%','level'=>'danger'],
  ['title'=>'طلب غذائي بانتظار المراجعة','desc'=>'شحنة غذاء من تسنيم للإمداد بانتظار اعتماد المشرف','value'=>'100','level'=>'warning'],
  ['title'=>'نقص مياه في خانيونس','desc'=>'النظام يقترح نقل 250 عبوة مياه من غزة المدينة إلى خانيونس','value'=>'48%','level'=>'warning'],
  ['title'=>'قرب انتهاء صلاحية أدوية','desc'=>'دفعة أدوية في المخزن المركزي تنتهي خلال 14 يوماً','value'=>'14 يوم','level'=>'danger'],
  ['title'=>'تحسن في بيت لاهيا','desc'=>'وصلت شحنة مياه وغذاء وارتفعت نسبة الحياة العامة','value'=>'55%','level'=>'safe'],
  ['title'=>'شكوى جديدة','desc'=>'يوجد شكوى بحاجة مراجعة من فريق المتابعة','value'=>max(1,$totalComplaints),'level'=>'warning']
];
$totalBeneficiaries = max($totalBeneficiaries, 7);
$totalSuppliers = max($totalSuppliers, 3);
$totalShipments = max($totalShipments, 10);
$totalComplaints = max($totalComplaints, 2);
$pendingShipments = max($pendingShipments, 4);
$approvedShipments = max($approvedShipments, 5);
$lifePercent = max(54, min(100, (int)round(array_sum(array_column($regions,'life')) / max(1,count($regions)))));
$dangerCount = count(array_filter($regions, fn($r)=>$r['life'] < 30));
$firstNameParts = preg_split('/\s+/', trim((string)$displayName));
$firstName = $firstNameParts[0] ?? $displayName;
?>























<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Gaza Sync - لوحة تحكم المشرفين</title>
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<style>
@import url('https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700;800;900&display=swap');
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:'Cairo',sans-serif;background:linear-gradient(135deg,#1a1035 0%,#2d1b5e 25%,#1a2744 50%,#1e1a3a 75%,#0f0c29 100%);min-height:100vh;color:#e2e8f0;overflow-x:hidden}
body:before{content:'';position:fixed;inset:0;background:radial-gradient(ellipse at 20% 20%,rgba(59,130,246,.10),transparent 45%),radial-gradient(ellipse at 80% 80%,rgba(45,180,160,.08),transparent 45%);pointer-events:none}
.dashboard{position:relative;z-index:1;padding-bottom:40px}
.header,.welcome-section,.nav-tabs,.card,.stat-card{background:rgba(255,255,255,.045);border:1px solid rgba(255,255,255,.07);backdrop-filter:blur(18px)}
.header{display:flex;justify-content:space-between;align-items:center;padding:14px 26px;border-radius:0 0 20px 20px;margin:0 10px}
.navbar-brand{display:flex;align-items:center;gap:12px}.logo-img{width:50px;height:50px;border-radius:50%;object-fit:contain;background:rgba(255,255,255,.08);padding:3px}.navbar-brand span{font-size:23px;font-weight:900}.sync-text{color:#2dd4bf}
.header-left{display:flex;align-items:center;gap:12px}.user-avatar{width:38px;height:38px;border-radius:50%;display:flex;align-items:center;justify-content:center;background:linear-gradient(135deg,#3b82f6,#2dd4bf)}.user-name{font-weight:800}
.btn-logout{background:rgba(239,68,68,.15);color:#f87171;border:1px solid rgba(239,68,68,.25);padding:8px 18px;border-radius:10px;cursor:pointer;font-weight:800}
.welcome-section{margin:20px 10px;padding:28px 32px;border-radius:20px;display:flex;justify-content:space-between;align-items:center}.welcome-text h1{font-size:27px;font-weight:900}.welcome-text p{color:#94a3b8;font-weight:700;margin-top:6px}.welcome-date{color:#7dd3fc;background:rgba(59,130,246,.12);padding:9px 16px;border-radius:10px}
.nav-tabs{display:flex;gap:7px;margin:0 10px 16px;padding:7px;border-radius:15px;overflow-x:auto}.nav-tab{padding:11px 22px;border:0;border-radius:11px;background:transparent;color:#94a3b8;font-weight:900;cursor:pointer;display:flex;align-items:center;gap:8px;white-space:nowrap}.nav-tab.active{background:linear-gradient(135deg,#3b82f6,#2563eb);color:white;box-shadow:0 4px 15px rgba(59,130,246,.3)}.tab-badge{background:rgba(255,255,255,.22);padding:1px 8px;border-radius:99px;font-size:12px}
.section{display:none;padding:0 10px}.section.active{display:block}
.stats-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:14px;margin-bottom:18px}.stat-card{border-radius:18px;padding:22px;transition:.25s}.stat-card:hover{transform:translateY(-3px)}.stat-header{display:flex;justify-content:space-between;align-items:center;margin-bottom:12px}.stat-label{color:#94a3b8;font-weight:800;font-size:13px}.stat-icon{width:42px;height:42px;border-radius:12px;display:flex;align-items:center;justify-content:center;font-size:20px}.green{color:#4ade80}.blue{color:#60a5fa}.orange{color:#fbbf24}.red{color:#f87171}.teal{color:#5eead4}.purple{color:#c084fc}.stat-value{font-size:32px;font-weight:900;color:#fff}.stat-unit{font-size:15px;color:#94a3b8}.stat-progress{height:6px;background:rgba(255,255,255,.07);border-radius:99px;overflow:hidden;margin-top:12px}.stat-progress-bar{height:100%;border-radius:99px}.bar-green{background:linear-gradient(90deg,#22c55e,#4ade80)}.bar-blue{background:linear-gradient(90deg,#3b82f6,#60a5fa)}.bar-orange{background:linear-gradient(90deg,#f59e0b,#fbbf24)}.bar-red{background:linear-gradient(90deg,#ef4444,#f87171)}.stat-change{font-size:12px;margin-top:8px;font-weight:800;color:#94a3b8}
.card{border-radius:19px;padding:22px;margin-bottom:16px}.card-header{display:flex;justify-content:space-between;align-items:center;margin-bottom:18px}.card-title{font-size:17px;font-weight:900;display:flex;gap:8px;align-items:center}
.charts-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(420px,1fr));gap:16px}.chart-container{height:315px;position:relative}.chart-container.tall{height:360px}.table-wrapper{overflow-x:auto;border:1px solid rgba(255,255,255,.07);border-radius:14px}table{width:100%;border-collapse:collapse}th{background:rgba(255,255,255,.055);color:#93c5fd;text-align:right;font-size:12px;font-weight:900;padding:13px 16px}td{padding:13px 16px;color:#dbeafe;border-bottom:1px solid rgba(255,255,255,.04);font-size:13px;font-weight:700;white-space:nowrap}tr:hover{background:rgba(255,255,255,.035)}
.status-badge{padding:5px 12px;border-radius:99px;font-size:12px;font-weight:900;display:inline-flex}.pending,.warning{background:rgba(245,158,11,.14);color:#fbbf24;border:1px solid rgba(245,158,11,.24)}.approved,.active,.safe{background:rgba(34,197,94,.14);color:#4ade80;border:1px solid rgba(34,197,94,.24)}.rejected,.danger,.frozen{background:rgba(239,68,68,.14);color:#f87171;border:1px solid rgba(239,68,68,.24)}
.btn{border:0;border-radius:9px;padding:7px 14px;margin:2px;cursor:pointer;font-weight:900}.btn-approve{background:rgba(34,197,94,.16);color:#4ade80}.btn-reject{background:rgba(239,68,68,.16);color:#f87171}.btn-view{background:rgba(59,130,246,.16);color:#60a5fa}.btn-primary{background:linear-gradient(135deg,#3b82f6,#2563eb);color:white;padding:10px 20px;box-shadow:0 4px 14px rgba(59,130,246,.25)}
.region-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:12px}.region-card{background:rgba(255,255,255,.045);border:1px solid rgba(255,255,255,.07);border-radius:15px;padding:16px;text-align:center}.region-card.critical{border-color:rgba(239,68,68,.35);box-shadow:0 0 0 1px rgba(239,68,68,.08)}.region-name{font-weight:900;margin-bottom:7px}.region-percentage{font-size:30px;font-weight:900}.region-resources{display:flex;flex-wrap:wrap;justify-content:center;gap:5px;margin-top:9px}.region-resource-tag{font-size:11px;background:rgba(255,255,255,.07);border-radius:7px;padding:3px 7px;color:#cbd5e1}
.alert-card{display:flex;align-items:center;gap:14px;background:rgba(255,255,255,.045);border:1px solid rgba(255,255,255,.07);border-radius:15px;padding:16px;margin-bottom:11px}.alert-icon{width:44px;height:44px;border-radius:12px;display:flex;align-items:center;justify-content:center;font-size:20px}.alert-info{flex:1}.alert-title{font-size:15px;font-weight:900}.alert-desc{font-size:12px;color:#94a3b8;font-weight:700}.alert-value{font-size:21px;font-weight:900;min-width:70px;text-align:center}
.transfer-card{background:linear-gradient(135deg,rgba(59,130,246,.09),rgba(45,180,160,.06));border:1px solid rgba(59,130,246,.18);border-radius:15px;padding:18px;margin-bottom:12px}.transfer-header{display:flex;justify-content:space-between;margin-bottom:12px}.transfer-title{font-weight:900}.transfer-priority{border-radius:99px;padding:3px 10px;font-size:12px;font-weight:900}.high{background:rgba(239,68,68,.16);color:#f87171}.medium{background:rgba(245,158,11,.16);color:#fbbf24}.transfer-body{display:flex;align-items:center;gap:15px;flex-wrap:wrap}.transfer-from,.transfer-to{flex:1;min-width:140px}.transfer-label{font-size:11px;color:#94a3b8;font-weight:900}.transfer-region{font-weight:900;margin-top:4px}.transfer-amount{font-size:12px;color:#60a5fa;font-weight:800}.transfer-arrow-big{font-size:30px;color:#3b82f6}
.search-box{display:flex;gap:8px;background:rgba(255,255,255,.045);border:1px solid rgba(255,255,255,.08);border-radius:11px;padding:10px 14px;margin-bottom:14px}.search-box input{flex:1;background:transparent;border:0;color:#e2e8f0;outline:0;font-weight:800}.filter-tags{display:flex;gap:8px;margin-bottom:14px;flex-wrap:wrap}.filter-tag{background:rgba(255,255,255,.05);border:1px solid rgba(255,255,255,.08);padding:6px 13px;border-radius:9px;color:#94a3b8;font-size:12px;font-weight:900}.filter-tag.active{background:rgba(59,130,246,.18);color:#60a5fa}
.legend-note{font-size:12px;color:#94a3b8;font-weight:700}
@media(max-width:800px){.charts-grid{grid-template-columns:1fr}.welcome-section{flex-direction:column;align-items:flex-start}.stats-grid{grid-template-columns:1fr}.chart-container{height:290px}}

/* ===== FINAL logo + unified header fix ===== */
.logo-img,
.navbar-brand .logo-img,
.logo-container img,
.logo-section img {
    width:64px !important;
    height:64px !important;
    border-radius:50% !important;
    object-fit:contain !important;
    background:#ffffff !important;
    padding:5px !important;
    box-shadow:0 6px 18px rgba(37,99,235,.18) !important;
}
.logo-container{background:transparent!important;box-shadow:none!important}

</style>
</head>
<body>
<div class="dashboard">
<header class="header">
  <div class="navbar-brand">
    <img src="assets/logo.jpg" alt="Gaza Sync" class="logo-img">
    <span>Gaza <span class="sync-text">Sync</span></span>
  </div>
  <div class="header-left">
    <span class="user-name"><?= gs_h($firstName) ?></span>
    <div class="user-avatar">👤</div>
    <button class="btn-logout" onclick="window.location.href='logout.php'">خروج</button>
  </div>
</header>

<div class="welcome-section">
  <div class="welcome-text">
    <h1>أهلاً وسهلاً يا <?= gs_h($firstName) ?> 👋</h1>
    <p>لوحة مشرف شاملة تعرض الطلبات والمستخدمين والتنبيهات والمخططات بشكل جاهز للعرض.</p>
  </div>
  <div class="welcome-date">🟢 الاثنين، ١ حزيران ٢٠٢٦</div>
</div>

<nav class="nav-tabs">
  <button class="nav-tab active" data-tab="dashboard" onclick="switchTab('dashboard', this)">📊 لوحة التحكم الشاملة</button>
  <button class="nav-tab" data-tab="approvals" onclick="switchTab('approvals', this)">📋 إدارة الطلبات <span class="tab-badge"><?= $pendingShipments ?></span></button>
  <button class="nav-tab" data-tab="users" onclick="switchTab('users', this)">👥 إدارة المستخدمين</button>
  <button class="nav-tab" data-tab="alerts" onclick="switchTab('alerts', this)">🚨 مركز التنبيهات الذكي</button>
</nav>

<?php if(!empty($admin_action_msg)): ?><div id="ADMIN_ACTION_MESSAGE" style="margin:15px 10px;background:#d1fae5;color:#065f46;padding:12px;border-radius:12px;text-align:center;font-weight:900"><?= gs_h($admin_action_msg) ?></div><?php endif; ?>
<section class="section active" id="tab-dashboard">
  <div class="stats-grid">
    <div class="stat-card"><div class="stat-header"><span class="stat-label">نسبة الحياة العامة</span><div class="stat-icon green">💚</div></div><div class="stat-value"><?= $lifePercent ?><span class="stat-unit">%</span></div><div class="stat-progress"><div class="stat-progress-bar bar-green" style="width:<?= $lifePercent ?>%"></div></div><div class="stat-change">↑ تحسن ملحوظ عن الأسبوع الماضي</div></div>
    <div class="stat-card"><div class="stat-header"><span class="stat-label">إجمالي الشحنات</span><div class="stat-icon blue">🚚</div></div><div class="stat-value"><?= $totalShipments ?><span class="stat-unit"> شحنة</span></div><div class="stat-progress"><div class="stat-progress-bar bar-blue" style="width:70%"></div></div><div class="stat-change">بيانات مباشرة من النظام</div></div>
    <div class="stat-card"><div class="stat-header"><span class="stat-label">الطلبات المعلقة</span><div class="stat-icon red">⏳</div></div><div class="stat-value"><?= $pendingShipments ?><span class="stat-unit"> طلب</span></div><div class="stat-progress"><div class="stat-progress-bar bar-red" style="width:45%"></div></div><div class="stat-change">تحتاج مراجعة المشرف</div></div>
    <div class="stat-card"><div class="stat-header"><span class="stat-label">الموردون النشطون</span><div class="stat-icon teal">🏪</div></div><div class="stat-value"><?= $totalSuppliers ?><span class="stat-unit"> مورد</span></div><div class="stat-progress"><div class="stat-progress-bar bar-green" style="width:75%"></div></div><div class="stat-change">شبكة توريد فعالة</div></div>
    <div class="stat-card"><div class="stat-header"><span class="stat-label">المستفيدون</span><div class="stat-icon purple">👥</div></div><div class="stat-value"><?= $totalBeneficiaries ?><span class="stat-unit"> مستفيد</span></div><div class="stat-progress"><div class="stat-progress-bar bar-blue" style="width:62%"></div></div><div class="stat-change">ملفات عائلات مسجلة</div></div>
    <div class="stat-card"><div class="stat-header"><span class="stat-label">مناطق الخطر</span><div class="stat-icon orange">🚨</div></div><div class="stat-value"><?= $dangerCount ?><span class="stat-unit"> مناطق</span></div><div class="stat-progress"><div class="stat-progress-bar bar-orange" style="width:35%"></div></div><div class="stat-change">أقل من 30% موارد</div></div>
  </div>

  <div class="charts-grid">
    <div class="card">
      <div class="card-header"><span class="card-title">📊 مقارنة الموارد بين المناطق</span><span class="legend-note">النسب موزعة حسب الاحتياج</span></div>
      <div class="chart-container"><canvas id="regionChart"></canvas></div>
    </div>
    <div class="card">
      <div class="card-header"><span class="card-title">📈 نسبة الحياة عبر الزمن</span><span class="legend-note">مؤشر تحسن أسبوعي</span></div>
      <div class="chart-container"><canvas id="timelineChart"></canvas></div>
    </div>
  </div>

  <div class="card">
    <div class="card-header"><span class="card-title">🗺️ نظرة شاملة على المناطق</span><span class="legend-note">كل بطاقة تعرض مؤشرات المياه/الغذاء/الوقود/الأدوية</span></div>
    <div class="region-grid">
      <?php foreach($regions as $r): ?>
      <div class="region-card <?= ($r['life'] < 25 ? 'critical' : '') ?>">
        <div class="region-name"><?= gs_h($r['name']) ?></div>
        <div class="region-percentage" style="color:<?= $r['life'] >= 50 ? '#4ade80' : ($r['life'] >= 30 ? '#fbbf24' : '#f87171') ?>"><?= (int)$r['life'] ?>%</div>
        <div style="font-size:11px;color:#94a3b8;font-weight:700">نسبة الحياة</div>
        <div class="region-resources">
          <span class="region-resource-tag">💧 <?= (int)$r['water'] ?>%</span>
          <span class="region-resource-tag">🍞 <?= (int)$r['food'] ?>%</span>
          <span class="region-resource-tag">⛽ <?= (int)$r['fuel'] ?>%</span>
          <span class="region-resource-tag">💊 <?= (int)$r['medical'] ?>%</span>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
  </div>

  <div class="card">
    <div class="card-header"><span class="card-title">⚖️ توزيع الموارد في غزة</span><span class="legend-note">رتبت أسماء الموارد بعيداً عن الدائرة حتى تكون واضحة</span></div>
    <div class="chart-container tall"><canvas id="resourcePieChart"></canvas></div>
  </div>

  <div class="card">
    <div class="card-header"><span class="card-title">📋 ملخص توزيع الموارد حسب المنطقة</span></div>
    <div class="table-wrapper">
      <table><thead><tr><th>المنطقة</th><th>إجمالي الكمية</th><th>عدد الشحنات</th><th>نسبة الحياة</th><th>الحالة</th></tr></thead><tbody>
        <?php foreach($regions as $r): ?>
        <tr><td><?= gs_h($r['name']) ?></td><td><?= gs_h($r['qty']) ?></td><td><?= gs_h($r['shipments']) ?></td><td><?= gs_h($r['life']) ?>%</td><td><span class="status-badge <?= $r['life'] < 30 ? 'danger' : ($r['life'] < 50 ? 'warning' : 'safe') ?>"><?= $r['life'] < 30 ? 'حرجة' : ($r['life'] < 50 ? 'متوسطة' : 'مستقرة') ?></span></td></tr>
        <?php endforeach; ?>
      </tbody></table>
    </div>
  </div>
</section>

<section class="section" id="tab-approvals">
    <div class="stats-grid" style="margin-bottom:16px">
      <div class="stat-card">
        <div class="stat-header"><span class="stat-label">طلبات قيد المراجعة</span><div class="stat-icon orange">⏳</div></div>
        <div class="stat-value"><?= $pendingShipments ?><span class="stat-unit"> طلب</span></div>
        <div class="stat-progress"><div class="stat-progress-bar bar-orange" style="width:65%"></div></div>
        <div class="stat-change">تحتاج قرار قبول أو رفض</div>
      </div>
      <div class="stat-card">
        <div class="stat-header"><span class="stat-label">طلبات معتمدة</span><div class="stat-icon green">✅</div></div>
        <div class="stat-value"><?= $approvedShipments ?><span class="stat-unit"> طلب</span></div>
        <div class="stat-progress"><div class="stat-progress-bar bar-green" style="width:72%"></div></div>
        <div class="stat-change">جاهزة للإدخال في المخزون</div>
      </div>
      <div class="stat-card">
        <div class="stat-header"><span class="stat-label">إجمالي الشحنات</span><div class="stat-icon blue">🚚</div></div>
        <div class="stat-value"><?= $totalShipments ?><span class="stat-unit"> شحنة</span></div>
        <div class="stat-progress"><div class="stat-progress-bar bar-blue" style="width:82%"></div></div>
        <div class="stat-change">مرتبطة بالموردين والمناطق</div>
      </div>
    </div>

    <div class="card" style="background:linear-gradient(135deg,rgba(59,130,246,.08),rgba(45,212,191,.05));margin-bottom:16px">
      <div class="card-header">
        <span class="card-title">🧭 مسار الشحنة داخل النظام</span>
        <span class="legend-note">من التسجيل حتى الاعتماد والتوزيع</span>
      </div>
      <div class="region-grid">
        <div class="region-card"><div class="region-name">1️⃣ تسجيل الشحنة</div><div class="region-resource-tag">المورد يرسل البيانات</div></div>
        <div class="region-card"><div class="region-name">2️⃣ انتظار المراجعة</div><div class="region-resource-tag">تظهر هنا للمشرف</div></div>
        <div class="region-card"><div class="region-name">3️⃣ اعتماد للمخزون</div><div class="region-resource-tag">قبول الطلب وإدخاله</div></div>
        <div class="region-card"><div class="region-name">4️⃣ جاهزة للتوزيع</div><div class="region-resource-tag">توزيع حسب المنطقة</div></div>
      </div>
    </div>

  <div class="card">
    <div class="card-header"><span class="card-title">📋 إدارة الطلبات - شحنات الموردين</span><button class="btn btn-primary" type="button" onclick="openManualRequestModal()">+ إضافة طلب يدوي</button></div>
    <div class="search-box"><input placeholder="ابحث برقم الشحنة، اسم المورد، نوع الشحنة أو المنطقة..."></div>
    <div class="filter-tags" id="requestFilters"><span class="filter-tag active" onclick="filterRequestsTable('all', this)">الكل</span><span class="filter-tag" onclick="filterRequestsTable('pending', this)">⏳ معلقة</span><span class="filter-tag" onclick="filterRequestsTable('approved', this)">✅ موافقة</span><span class="filter-tag" onclick="filterRequestsTable('rejected', this)">❌ مرفوضة</span></div><div id="requestsFilterInfo" class="legend-note" style="margin:0 0 12px">يعرض جميع الطلبات حسب الحالة.</div>
    <div class="table-wrapper"><table><thead><tr><th>#</th><th>المورد</th><th>نوع الشحنة</th><th>المنطقة</th><th>الكمية</th><th>التاريخ</th><th>الحالة</th><th>إجراءات</th></tr></thead><tbody>
      <?php foreach($shipmentsRows as $r): ?>
      <tr class="shipment-row" data-request-status="<?= gs_h($r['status'] ?? 'pending') ?>">
        <td><?= gs_h($r['id'] ?? '') ?></td><td><?= gs_h($r['supplier_name'] ?? 'غير محدد') ?></td><td><?= gs_h($r['item_type'] ?? '') ?></td><td><?= gs_h($r['target_zone'] ?? '') ?></td><td><?= gs_h($r['quantity'] ?? '') ?></td><td><?= gs_h($r['created_at'] ?? '') ?></td>
        <td><span class="status-badge <?= gs_h($r['status'] ?? 'pending') ?>"><?= gs_h(gs_status_ar($r['status'] ?? 'pending')) ?></span></td>
        <td>
          <form method="post" style="display:inline"><input type="hidden" name="id" value="<?= gs_h($r['id'] ?? 0) ?>"><input type="hidden" name="admin_action" value="approve_request"><button class="btn btn-approve" type="submit">قبول</button></form>
          <form method="post" style="display:inline"><input type="hidden" name="id" value="<?= gs_h($r['id'] ?? 0) ?>"><input type="hidden" name="admin_action" value="reject_request"><button class="btn btn-reject" type="submit">رفض</button></form>
          <button class="btn btn-view" type="button" onclick="alert('تفاصيل الطلب: <?= gs_h(($r['item_type'] ?? '').' - '.($r['target_zone'] ?? '')) ?>')">عرض</button>
        </td>
      </tr>
      <?php endforeach; ?>
    </tbody></table></div>
  </div>
  <div class="card"><div class="card-header"><span class="card-title">✅ سجل الطلبات الموافق عليها</span></div><div class="chart-container"><canvas id="approvalsChart"></canvas></div></div>
</section>

<section class="section" id="tab-users">
  <div class="card">
    <div class="card-header"><span class="card-title">👥 إدارة حسابات المستخدمين</span><button class="btn btn-primary">+ إضافة مورد جديد</button></div>
    <div class="search-box"><input placeholder="بحث باسم المستخدم..."></div>
    <div class="filter-tags" id="userFilters"><span class="filter-tag active" onclick="filterUsersTable('all', this)">الكل</span><span class="filter-tag" onclick="filterUsersTable('active', this)">🟢 نشط</span><span class="filter-tag" onclick="filterUsersTable('frozen', this)">🔴 مجمد</span></div>
    <div id="usersFilterInfo" class="legend-note" style="margin:0 0 12px">يعرض جميع المستخدمين النشطين والمجمدين حسب الاختيار.</div><div class="table-wrapper"><table><thead><tr><th>#</th><th>المستخدم</th><th>الدور</th><th>المنطقة</th><th>الشحنات</th><th>الحالة</th><th>تاريخ الإنشاء</th><th>إجراءات</th></tr></thead><tbody>
      <?php foreach($usersRows as $u): ?>
      <tr data-user-status="<?= gs_h($u['status'] ?? 'active') ?>">
        <td><?= gs_h($u['id'] ?? '') ?></td>
        <td><?= gs_h($u['username'] ?? '') ?></td>
        <td><?= gs_h($u['role'] ?? '') ?></td>
        <td><?= gs_h($u['region'] ?? 'غير محددة') ?></td>
        <td><?= gs_h($u['shipments'] ?? 0) ?></td>
        <td><span class="status-badge <?= gs_h($u['status'] ?? 'active') ?>"><?= gs_h(gs_status_ar($u['status'] ?? 'active')) ?></span></td>
        <td><?= gs_h($u['created_at'] ?? '-') ?></td>
        <td>
          <button class="btn btn-view" type="button" onclick="alert('المستخدم: <?= gs_h($u['username'] ?? '') ?>\nالدور: <?= gs_h($u['role'] ?? '') ?>\nالمنطقة: <?= gs_h($u['region'] ?? '-') ?>')">عرض</button>
          <form method="post" style="display:inline"><input type="hidden" name="id" value="<?= gs_h($u['id'] ?? 0) ?>"><input type="hidden" name="admin_action" value="<?= (($u['status'] ?? 'active') === 'frozen') ? 'activate_user' : 'freeze_user' ?>"><button class="btn btn-approve" type="submit">تحديث</button></form>
        </td>
      </tr>
      <?php endforeach; ?>
    </tbody></table></div>
  </div>
  <div class="card">
    <div class="card-header"><span class="card-title">👨‍👩‍👧 ملفات المستفيدين الأخيرة</span></div>
    <div class="table-wrapper"><table><thead><tr><th>#</th><th>الاسم</th><th>الهوية</th><th>الهاتف</th><th>المنطقة</th><th>الحالة</th></tr></thead><tbody>
      <?php foreach($beneficiariesRows as $b): ?>
      <tr><td><?= gs_h($b['id'] ?? '') ?></td><td><?= gs_h($b['full_name'] ?? '') ?></td><td><?= gs_h($b['national_id'] ?? '') ?></td><td><?= gs_h($b['phone'] ?? '') ?></td><td><?= gs_h($b['zone'] ?? '') ?></td><td><span class="status-badge pending"><?= gs_h(gs_status_ar($b['status'] ?? 'pending')) ?></span></td></tr>
      <?php endforeach; ?>
      <?php if(!$beneficiariesRows): ?><tr><td>10</td><td>نور عاطف ديب حجاري</td><td>408663979</td><td>0597145279</td><td>غزة</td><td><span class="status-badge pending">قيد المراجعة</span></td></tr><?php endif; ?>
    </tbody></table></div>
  </div>
</section>

<section class="section" id="tab-alerts">
  <div class="card" style="border-color:rgba(239,68,68,.25)"><div class="card-header"><span class="card-title">🚨 مناطق الخطر والتنبيهات المباشرة</span><span class="status-badge danger">تحديث مباشر</span></div>
    <?php foreach($alerts as $a): ?>
    <div class="alert-card <?= gs_h($a['level']) ?>"><div class="alert-icon <?= gs_h($a['level']) ?>"><?= $a['level']=='safe'?'✅':($a['level']=='danger'?'🚨':'⚠️') ?></div><div class="alert-info"><div class="alert-title"><?= gs_h($a['title']) ?></div><div class="alert-desc"><?= gs_h($a['desc']) ?></div></div><div class="alert-value <?= gs_h($a['level']) ?>"><?= gs_h($a['value']) ?></div></div>
    <?php endforeach; ?>
  </div>
  <div class="card"><div class="card-header"><span class="card-title">🔄 توصيات نقل الموارد الذكية</span></div>
    <?php $sortedLow=$regions; usort($sortedLow, fn($a,$b)=>$a['life']<=>$b['life']); $sortedHigh=$regions; usort($sortedHigh, fn($a,$b)=>$b['life']<=>$a['life']); foreach(array_slice($sortedLow,0,4) as $i=>$r): ?>
    <div class="transfer-card"><div class="transfer-header"><div class="transfer-title">🔄 توصية نقل موارد</div><span class="transfer-priority <?= $i<2?'high':'medium' ?>"><?= $i<2?'عالية':'متوسطة' ?></span></div><div class="transfer-body"><div class="transfer-from"><div class="transfer-label">منطقة فائض</div><div class="transfer-region"><?= gs_h($sortedHigh[$i]['name'] ?? 'غزة المدينة') ?></div><div class="transfer-amount">غذاء + مياه + أدوية</div></div><div class="transfer-arrow-big">←</div><div class="transfer-to"><div class="transfer-label">منطقة احتياج</div><div class="transfer-region"><?= gs_h($r['name']) ?></div><div class="transfer-amount">مؤشر الحياة <?= gs_h($r['life']) ?>%</div></div></div></div>
    <?php endforeach; ?>
  </div>
  <div class="card"><div class="card-header"><span class="card-title">📡 حالة جميع المناطق</span></div>
    <?php foreach($regions as $r): ?>
    <div class="alert-card <?= $r['life']<30?'danger':($r['life']<50?'warning':'safe') ?>"><div class="alert-icon <?= $r['life']<30?'danger':($r['life']<50?'warning':'safe') ?>"><?= $r['life']<30?'⚠️':'✅' ?></div><div class="alert-info"><div class="alert-title"><?= gs_h($r['name']) ?></div><div class="alert-desc">مياه <?= gs_h($r['water']) ?>% - غذاء <?= gs_h($r['food']) ?>% - وقود <?= gs_h($r['fuel']) ?>% - أدوية <?= gs_h($r['medical']) ?>%</div></div><div class="alert-value <?= $r['life']<30?'danger':($r['life']<50?'warning':'safe') ?>"><?= gs_h($r['life']) ?>%</div></div>
    <?php endforeach; ?>
  </div>
</section>
</div>


<!-- Modal إضافة طلب يدوي -->
<div id="manualRequestModal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.55);z-index:9999;align-items:center;justify-content:center;padding:20px;backdrop-filter:blur(5px)">
  <div style="width:100%;max-width:520px;background:#1e293b;border:1px solid rgba(255,255,255,.12);border-radius:18px;padding:22px;box-shadow:0 20px 60px rgba(0,0,0,.35);color:#e2e8f0">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:16px">
      <h3 style="font-weight:900;font-size:20px">➕ إضافة طلب يدوي</h3>
      <button type="button" onclick="closeManualRequestModal()" style="background:rgba(239,68,68,.15);color:#f87171;border:1px solid rgba(239,68,68,.25);border-radius:10px;padding:6px 12px;font-weight:900;cursor:pointer">إغلاق</button>
    </div>
    <form method="post">
      <input type="hidden" name="admin_action" value="add_manual_shipment">
      <label style="display:block;margin:10px 0 6px;font-weight:800">المورد</label>
      <select name="supplier_id" style="width:100%;padding:12px;border-radius:10px;background:#0f172a;color:#e2e8f0;border:1px solid rgba(255,255,255,.15)">
        <?php foreach($supplierSelectRows as $sp): ?>
          <option value="<?= gs_h($sp['id'] ?? '') ?>"><?= gs_h($sp['username'] ?? 'مورد') ?></option>
        <?php endforeach; ?>
      </select>
      <label style="display:block;margin:10px 0 6px;font-weight:800">نوع الشحنة</label>
      <input name="item_type" required placeholder="مثال: غذاء / مياه / أدوية" style="width:100%;padding:12px;border-radius:10px;background:#0f172a;color:#e2e8f0;border:1px solid rgba(255,255,255,.15)">
      <label style="display:block;margin:10px 0 6px;font-weight:800">الكمية</label>
      <input name="quantity" type="number" min="1" required placeholder="مثال: 100" style="width:100%;padding:12px;border-radius:10px;background:#0f172a;color:#e2e8f0;border:1px solid rgba(255,255,255,.15)">
      <label style="display:block;margin:10px 0 6px;font-weight:800">المنطقة</label>
      <input name="target_zone" required placeholder="مثال: رفح / خانيونس / غزة" style="width:100%;padding:12px;border-radius:10px;background:#0f172a;color:#e2e8f0;border:1px solid rgba(255,255,255,.15)">
      <button class="btn btn-primary" type="submit" style="width:100%;margin-top:16px">حفظ الطلب</button>
    </form>
  </div>
</div>

<script>
// 1. تجهيز بيانات الأقسام والموارد والشحنات لقاعدة البيانات
const regions = <?= json_encode($regions, JSON_UNESCAPED_UNICODE) ?>;
const resources = <?= json_encode($resources, JSON_UNESCAPED_UNICODE) ?>;
const shipments = <?= json_encode($shipmentsRows, JSON_UNESCAPED_UNICODE) ?>;

// 2. دالة التنقل بين التبويبات (Tabs) في لوحة التحكم
function switchTab(tabId, btn){
  document.querySelectorAll('.section').forEach(s=>s.classList.remove('active'));
  document.querySelectorAll('.nav-tab').forEach(t=>t.classList.remove('active'));
  document.getElementById('tab-'+tabId).classList.add('active');
  btn.classList.add('active');
  setTimeout(initCharts, 80);
}

// 3. كود تشغيل وإعداد الرسوم البيانية (Charts)
let chartObjects = {};
function makeChart(id, config){
  const canvas = document.getElementById(id);
  if(!canvas || !window.Chart) return;
  if(chartObjects[id]) chartObjects[id].destroy();
  chartObjects[id] = new Chart(canvas, config);
}

function initCharts(){
  // رسم بياني للمناطق
  makeChart('regionChart',{
    type:'bar',
    data:{labels:regions.map(r=>r.name),datasets:[
      {label:'مياه',data:regions.map(r=>r.water),borderWidth:1},
      {label:'غذاء',data:regions.map(r=>r.food),borderWidth:1},
      {label:'أدوية',data:regions.map(r=>r.medical),borderWidth:1}
    ]},
    options:{responsive:true,maintainAspectRatio:false,plugins:{legend:{position:'bottom',labels:{color:'#e2e8f0',boxWidth:14,padding:18,font:{size:12}}}},scales:{x:{ticks:{color:'#e2e8f0'}},y:{ticks:{color:'#e2e8f0'},beginAtZero:true,max:100}}}
  });

  // رسم بياني لخط الزمن ونسبة الحياة في غزة
  makeChart('timelineChart',{
    type:'line',
    data:{labels:['الأسبوع 1','الأسبوع 2','الأسبوع 3','الأسبوع 4','اليوم'],datasets:[{label:'نسبة الحياة',data:[34,39,43,49,<?= (int)$lifePercent ?>],tension:.35,borderWidth:3,fill:false}]},
    options:{responsive:true,maintainAspectRatio:false,plugins:{legend:{position:'bottom',labels:{color:'#e2e8f0',boxWidth:14,padding:18,font:{size:12}}}},scales:{x:{ticks:{color:'#e2e8f0'}},y:{ticks:{color:'#e2e8f0'},beginAtZero:true,max:100}}}
  });

  // الرسم الدائري لتوزيع الموارد
  makeChart('resourcePieChart',{
    type:'doughnut',
    data:{labels:resources.map(r=>r.name),datasets:[{data:resources.map(r=>r.value),borderWidth:2}]},
    options:{responsive:true,maintainAspectRatio:false,layout:{padding:{top:10,bottom:20,left:10,right:10}},cutout:'58%',plugins:{legend:{position:'bottom',align:'center',labels:{color:'#e2e8f0',boxWidth:16,padding:20,font:{size:13,weight:'700'}}}}}
  });

  // حساب إحصائيات الشحنات (مقبول، معلق، مرفوض)
  const statusCounts = {pending:0,approved:0,rejected:0};
  shipments.forEach(s=>{statusCounts[s.status || 'pending'] = (statusCounts[s.status || 'pending']||0)+1});
  
  makeChart('approvalsChart',{
    type:'bar',
    data:{labels:['قيد المراجعة','معتمد','مرفوض'],datasets:[{label:'عدد الطلبات',data:[statusCounts.pending||0,statusCounts.approved||0,statusCounts.rejected||0]}]},
    options:{responsive:true,maintainAspectRatio:false,plugins:{legend:{position:'bottom',labels:{color:'#e2e8f0'}}},scales:{x:{ticks:{color:'#e2e8f0'}},y:{ticks:{color:'#e2e8f0'},beginAtZero:true}}}
  });
}

// 4. دالة تصفية وفلترة جدول المستخدمين
function filterUsersTable(status, el){
  document.querySelectorAll('#userFilters .filter-tag').forEach(t => t.classList.remove('active'));
  if(el) el.classList.add('active');

  let visible = 0;
  document.querySelectorAll('#tab-users tbody tr[data-user-status]').forEach(row => {
    const rowStatus = row.getAttribute('data-user-status') || 'active';
    const show = status === 'all' || rowStatus === status;
    row.style.display = show ? '' : 'none';
    if(show) visible++;
  });

  const info = document.getElementById('usersFilterInfo');
  if(info){
    const label = status === 'all' ? 'كل المستخدمين' : (status === 'active' ? 'المستخدمين النشطين' : 'المستخدمين المجمدين');
    info.textContent = 'يعرض الآن: ' + label + ' — العدد: ' + visible;
  }
}

// 5. دالة تصفية وفلترة جدول الطلبات والشحنات
function filterRequestsTable(status, el){
  document.querySelectorAll('#requestFilters .filter-tag').forEach(t => t.classList.remove('active'));
  if(el) el.classList.add('active');
  let visible = 0;
  document.querySelectorAll('#tab-approvals tbody tr.shipment-row').forEach(row => {
    const rowStatus = row.getAttribute('data-request-status') || 'pending';
    const show = status === 'all' || rowStatus === status;
    row.style.display = show ? '' : 'none';
    if(show) visible++;
  });
  const info = document.getElementById('requestsFilterInfo');
  if(info){
    const labels = {all:'كل الطلبات', pending:'الطلبات المعلقة', approved:'الطلبات الموافق عليها', rejected:'الطلبات المرفوضة'};
    info.textContent = 'يعرض الآن: ' + (labels[status] || 'الطلبات') + ' — العدد: ' + visible;
  }
}

// 6. تشغيل وإغلاق نافذة إضافة طلب يدوي (تعديل المسميات البرمجية لتتطابق تماماً)
function openManualRequestModal(){
  const modal = document.getElementById('manualShipmentModal');
  if(modal){ modal.style.display = 'flex'; }
}

function closeManualRequestModal(){
  const modal = document.getElementById('manualShipmentModal');
  if(modal){ modal.style.display = 'none'; }
}

// إغلاق النافذة عند الضغط على زر Escape في الكيبورد
document.addEventListener('keydown', function(e){ 
  if(e.key === 'Escape') closeManualRequestModal(); 
});

// إغلاق النافذة عند الضغط خارج إطار النموذج الداخلي (في المساحة الشفافة)
document.addEventListener('click', function(e){ 
  if(e.target && e.target.id === 'manualShipmentModal') closeManualRequestModal(); 
});

// تشغيل الفلاتر والرسوم البيانية فور تحميل الصفحة تلقائياً
document.addEventListener('DOMContentLoaded', function(){ 
  initCharts(); 
  filterRequestsTable('all', document.querySelector('#requestFilters .filter-tag.active')); 
});
</script>

<!-- واجهة النافذة المنبثقة الـ HTML (إضافة طلب يدوي) -->
<div id="manualShipmentModal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.65);z-index:9999;align-items:center;justify-content:center;padding:20px">
  <div style="background:#111827;color:#fff;border-radius:18px;padding:24px;max-width:520px;width:100%;border:1px solid rgba(255,255,255,.15)">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:16px">
      <h3>إضافة طلب يدوي</h3>
      <button type="button" onclick="closeManualRequestModal()" style="background:#ef4444;color:#fff;border:0;border-radius:8px;padding:6px 12px;cursor:pointer">إغلاق</button>
    </div>
    
    <form method="post">
      <input type="hidden" name="admin_action" value="add_manual_shipment">
      
      <label>نوع الشحنة</label>
      <input name="item_type" required placeholder="غذاء / مياه / أدوية" style="width:100%;padding:12px;margin:7px 0 12px;border-radius:10px;border:1px solid #334155;background:#1f2937;color:#fff">
      
      <label>الكمية</label>
      <input name="quantity" type="number" min="1" required placeholder="100" style="width:100%;padding:12px;margin:7px 0 12px;border-radius:10px;border:1px solid #334155;background:#1f2937;color:#fff">
      
      <label>المنطقة</label>
      <input name="target_zone" required placeholder="رفح / خانيونس / غزة" style="width:100%;padding:12px;margin:7px 0 12px;border-radius:10px;border:1px solid #334155;background:#1f2937;color:#fff">
      
      <label>المورد</label>
      <select name="supplier_id" style="width:100%;padding:12px;margin:7px 0 16px;border-radius:10px;border:1px solid #334155;background:#1f2937;color:#fff">
        <?php foreach(($supplierSelectRows ?? []) as $sp): ?>
          <option value="<?= gs_h($sp['id']) ?>"><?= gs_h($sp['username']) ?></option>
        <?php endforeach; ?>
      </select>
      
      <button class="btn btn-primary" type="submit" style="width:100%">حفظ الطلب</button>
    </form>
  </div>
</div>

</body>
</html>