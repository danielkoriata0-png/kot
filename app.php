<?php
session_start();

/* ================= CONFIG ================= */
$config = [
    'db_host' => '127.0.0.1',
    'db_name' => 'sadko_investment',
    'db_user' => 'root',
    'db_pass' => '',
    'daily_roi_percent' => 10,
    'roi_days' => 20,
    'min_withdraw' => 100,
    'admin_pin' => '1234'
];

/* ================= DATABASE ================= */
$pdo = new PDO(
    "mysql:host={$config['db_host']};charset=utf8mb4",
    $config['db_user'],
    $config['db_pass'],
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);
$pdo->exec("CREATE DATABASE IF NOT EXISTS {$config['db_name']}");
$pdo->exec("USE {$config['db_name']}");

/* ================= TABLES ================= */
$pdo->exec("CREATE TABLE IF NOT EXISTS users(
 id INT AUTO_INCREMENT PRIMARY KEY,
 email VARCHAR(120) UNIQUE,
 password VARCHAR(255),
 balance DECIMAL(12,2) DEFAULT 0,
 referral_code VARCHAR(10),
 created_at INT
)");

$pdo->exec("CREATE TABLE IF NOT EXISTS investments(
 id INT AUTO_INCREMENT PRIMARY KEY,
 user_id INT,
 amount DECIMAL(12,2),
 daily_return DECIMAL(12,2),
 days_paid INT DEFAULT 0,
 active TINYINT DEFAULT 1,
 tier VARCHAR(20),
 created_at INT
)");

$pdo->exec("CREATE TABLE IF NOT EXISTS withdrawals(
 id INT AUTO_INCREMENT PRIMARY KEY,
 user_id INT,
 amount DECIMAL(12,2),
 phone VARCHAR(20),
 status VARCHAR(20) DEFAULT 'PENDING',
 created_at INT
)");

/* ================= HELPERS ================= */
function auth(){ return isset($_SESSION['uid']); }
function admin(){ return isset($_SESSION['admin']); }

/* ================= ROI ENGINE ================= */
$today = date('Y-m-d');
if(($_SESSION['roi'] ?? '') !== $today){
    $inv = $pdo->query("SELECT * FROM investments WHERE active=1")->fetchAll();
    foreach($inv as $i){
        if($i['days_paid'] >= 20){
            $pdo->prepare("UPDATE investments SET active=0 WHERE id=?")->execute([$i['id']]);
            continue;
        }
        $pdo->prepare("UPDATE users SET balance=balance+? WHERE id=?")
            ->execute([$i['daily_return'],$i['user_id']]);
        $pdo->prepare("UPDATE investments SET days_paid=days_paid+1 WHERE id=?")
            ->execute([$i['id']]);
    }
    $_SESSION['roi'] = $today;
}

/* ================= ROUTING ================= */
$page = $_GET['page'] ?? 'home';
$action = $_POST['action'] ?? null;

/* ================= ACTIONS ================= */
if($action==='register'){
    $code = substr(md5(rand()),0,6);
    $pdo->prepare("INSERT INTO users(email,password,referral_code,created_at)
    VALUES(?,?,?,?)")->execute([
        $_POST['email'],
        password_hash($_POST['password'],PASSWORD_DEFAULT),
        $code,
        time()
    ]);
    $_SESSION['uid'] = $pdo->lastInsertId();
    header("Location: app.php?page=dashboard"); exit;
}

if($action==='login'){
    $q=$pdo->prepare("SELECT * FROM users WHERE email=?");
    $q->execute([$_POST['email']]);
    $u=$q->fetch();
    if($u && password_verify($_POST['password'],$u['password'])){
        $_SESSION['uid']=$u['id'];
        header("Location: app.php?page=dashboard"); exit;
    }
}

if($action==='invest' && auth()){
    $amt=(float)$_POST['amount'];
    $tier=$amt==100?'Bronze':($amt==500?'Silver':'Gold');
    $daily=$amt*0.1;
    $pdo->prepare("INSERT INTO investments(user_id,amount,daily_return,tier,created_at)
    VALUES(?,?,?,?,?)")->execute([$_SESSION['uid'],$amt,$daily,$tier,time()]);
}

if($action==='withdraw' && auth()){
    if($_POST['amount'] >= $config['min_withdraw']){
        $pdo->prepare("INSERT INTO withdrawals(user_id,amount,phone,created_at)
        VALUES(?,?,?,?)")->execute([
            $_SESSION['uid'],
            $_POST['amount'],
            $_POST['phone'],
            time()
        ]);
    }
}

if($action==='logout'){
    session_destroy();
    header("Location: app.php"); exit;
}

/* ================= UI ================= */
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>SADKO INVESTMENT - Grow Your Money Daily</title>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<style>
*{margin:0;padding:0;box-sizing:border-box}
body{
    font-family:'Inter',system-ui,-apple-system,sans-serif;
    background:#f8fafc;
    color:#1e293b;
    line-height:1.6;
}

/* Navigation */
nav{
    background:#fff;
    box-shadow:0 1px 3px rgba(0,0,0,.1);
    position:sticky;
    top:0;
    z-index:100;
}
.nav-container{
    max-width:1200px;
    margin:0 auto;
    padding:16px 24px;
    display:flex;
    justify-content:space-between;
    align-items:center;
    flex-wrap:wrap;
}
.nav-brand{
    font-size:24px;
    font-weight:700;
    background:linear-gradient(135deg,#3b82f6,#8b5cf6);
    -webkit-background-clip:text;
    -webkit-text-fill-color:transparent;
    background-clip:text;
}
.nav-links{
    display:flex;
    gap:8px;
    align-items:center;
}
nav a{
    color:#64748b;
    text-decoration:none;
    padding:8px 16px;
    border-radius:8px;
    font-weight:500;
    transition:all 0.3s ease;
}
nav a:hover{
    background:#f1f5f9;
    color:#3b82f6;
}
nav a.active{
    background:#eff6ff;
    color:#3b82f6;
}

/* Container */
.container{
    max-width:1200px;
    margin:0 auto;
    padding:40px 24px;
}

/* Hero Section */
.hero{
    background:linear-gradient(135deg,#3b82f6 0%,#8b5cf6 100%);
    color:#fff;
    padding:80px 60px;
    border-radius:24px;
    margin-bottom:60px;
    position:relative;
    overflow:hidden;
}
.hero::before{
    content:'';
    position:absolute;
    top:-50%;
    right:-20%;
    width:500px;
    height:500px;
    background:rgba(255,255,255,.1);
    border-radius:50%;
}
.hero h1{
    font-size:48px;
    font-weight:700;
    margin-bottom:16px;
    position:relative;
}
.hero p{
    font-size:20px;
    opacity:0.95;
    margin-bottom:12px;
    position:relative;
}
.hero .features{
    display:flex;
    gap:32px;
    margin-top:32px;
    position:relative;
}
.hero .feature-item{
    display:flex;
    align-items:center;
    gap:12px;
    font-size:16px;
}
.hero .feature-icon{
    background:rgba(255,255,255,.2);
    width:40px;
    height:40px;
    border-radius:50%;
    display:flex;
    align-items:center;
    justify-content:center;
    font-size:20px;
}

/* Grid */
.grid{
    display:grid;
    grid-template-columns:repeat(auto-fit,minmax(300px,1fr));
    gap:24px;
    margin-bottom:40px;
}

/* Cards */
.card{
    background:#fff;
    padding:32px;
    border-radius:20px;
    box-shadow:0 4px 6px rgba(0,0,0,.05);
    border:1px solid #e2e8f0;
    transition:all 0.3s ease;
    position:relative;
}
.card:hover{
    transform:translateY(-4px);
    box-shadow:0 12px 24px rgba(0,0,0,.1);
}
.card h2{
    font-size:28px;
    margin-bottom:24px;
    color:#1e293b;
}
.card h3{
    font-size:24px;
    margin-bottom:16px;
    color:#1e293b;
}
.card h4{
    font-size:20px;
    margin-bottom:12px;
    color:#475569;
}

/* Plan Cards */
.plan-card{
    text-align:center;
    position:relative;
    overflow:hidden;
}
.plan-card::before{
    content:'';
    position:absolute;
    top:0;
    left:0;
    right:0;
    height:6px;
    background:linear-gradient(90deg,var(--plan-color),var(--plan-color-light));
}
.plan-card.bronze{--plan-color:#cd7f32;--plan-color-light:#e8a567}
.plan-card.silver{--plan-color:#c0c0c0;--plan-color-light:#e8e8e8}
.plan-card.gold{--plan-color:#ffd700;--plan-color-light:#ffe55c}

.plan-icon{
    font-size:64px;
    margin-bottom:16px;
}
.plan-title{
    font-size:28px;
    font-weight:700;
    margin-bottom:24px;
}
.plan-details{
    margin:24px 0;
}
.plan-detail{
    display:flex;
    justify-content:space-between;
    padding:12px 0;
    border-bottom:1px solid #f1f5f9;
}
.plan-detail:last-child{border-bottom:none}
.plan-detail .label{
    color:#64748b;
    font-weight:500;
}
.plan-detail .value{
    color:#1e293b;
    font-weight:600;
}

/* Stats Grid */
.stats-grid{
    display:grid;
    grid-template-columns:repeat(auto-fit,minmax(200px,1fr));
    gap:20px;
    margin-bottom:40px;
}
.stat-card{
    background:#fff;
    padding:24px;
    border-radius:16px;
    border:1px solid #e2e8f0;
    display:flex;
    align-items:center;
    gap:16px;
}
.stat-icon{
    width:56px;
    height:56px;
    border-radius:12px;
    display:flex;
    align-items:center;
    justify-content:center;
    font-size:24px;
    background:linear-gradient(135deg,#eff6ff,#dbeafe);
}
.stat-content .stat-value{
    font-size:28px;
    font-weight:700;
    color:#1e293b;
}
.stat-content .stat-label{
    font-size:14px;
    color:#64748b;
    font-weight:500;
}

/* Investment Cards */
.investment-card{
    background:#fff;
    border-radius:16px;
    border:1px solid #e2e8f0;
    padding:24px;
    position:relative;
}
.investment-header{
    display:flex;
    justify-content:space-between;
    align-items:center;
    margin-bottom:20px;
}
.investment-tier{
    font-size:20px;
    font-weight:600;
    color:#1e293b;
}
.progress-bar{
    width:100%;
    height:8px;
    background:#e2e8f0;
    border-radius:10px;
    overflow:hidden;
    margin:16px 0;
}
.progress-fill{
    height:100%;
    background:linear-gradient(90deg,#3b82f6,#8b5cf6);
    border-radius:10px;
    transition:width 0.3s ease;
}
.investment-details{
    display:grid;
    grid-template-columns:repeat(2,1fr);
    gap:12px;
    margin-top:16px;
}
.detail-item{
    font-size:14px;
}
.detail-label{
    color:#64748b;
    display:block;
    margin-bottom:4px;
}
.detail-value{
    color:#1e293b;
    font-weight:600;
    font-size:16px;
}

/* Forms */
.form-group{
    margin-bottom:20px;
}
label{
    display:block;
    margin-bottom:8px;
    color:#475569;
    font-weight:500;
    font-size:14px;
}
input,textarea,select{
    width:100%;
    padding:14px 16px;
    border:2px solid #e2e8f0;
    border-radius:12px;
    font-size:16px;
    font-family:inherit;
    transition:all 0.3s ease;
    background:#fff;
}
input:focus,textarea:focus,select:focus{
    outline:none;
    border-color:#3b82f6;
    box-shadow:0 0 0 3px rgba(59,130,246,.1);
}
input::placeholder{
    color:#94a3b8;
}

/* Buttons */
button,.btn{
    background:linear-gradient(135deg,#3b82f6,#2563eb);
    color:#fff;
    border:none;
    padding:14px 28px;
    border-radius:12px;
    font-size:16px;
    font-weight:600;
    cursor:pointer;
    transition:all 0.3s ease;
    width:100%;
    font-family:inherit;
}
button:hover,.btn:hover{
    transform:translateY(-2px);
    box-shadow:0 8px 16px rgba(59,130,246,.3);
}
button:active,.btn:active{
    transform:translateY(0);
}
button.secondary{
    background:#f1f5f9;
    color:#475569;
}
button.secondary:hover{
    background:#e2e8f0;
    box-shadow:0 4px 8px rgba(0,0,0,.1);
}

/* Badges */
.badge{
    display:inline-block;
    padding:6px 14px;
    border-radius:20px;
    font-size:13px;
    font-weight:600;
}
.badge.success{
    background:#d1fae5;
    color:#065f46;
}
.badge.pending{
    background:#fef3c7;
    color:#92400e;
}
.badge.completed{
    background:#e0e7ff;
    color:#3730a3;
}

/* Empty State */
.empty-state{
    text-align:center;
    padding:60px 20px;
    color:#64748b;
}
.empty-icon{
    font-size:64px;
    margin-bottom:16px;
    opacity:0.5;
}
.empty-state h3{
    font-size:20px;
    margin-bottom:8px;
    color:#475569;
}

/* Alerts */
.alert{
    padding:16px 20px;
    border-radius:12px;
    margin-bottom:24px;
    display:flex;
    align-items:center;
    gap:12px;
}
.alert.info{
    background:#eff6ff;
    color:#1e40af;
    border:1px solid #bfdbfe;
}
.alert.success{
    background:#d1fae5;
    color:#065f46;
    border:1px solid #a7f3d0;
}
.alert.warning{
    background:#fef3c7;
    color:#92400e;
    border:1px solid #fde68a;
}

/* Responsive */
@media(max-width:768px){
    .hero{padding:40px 24px}
    .hero h1{font-size:32px}
    .hero p{font-size:16px}
    .hero .features{flex-direction:column;gap:16px}
    .grid{grid-template-columns:1fr}
    .nav-container{flex-direction:column;gap:16px}
    .nav-links{flex-wrap:wrap;justify-content:center}
    .stats-grid{grid-template-columns:1fr}
}

/* Animations */
@keyframes fadeIn{
    from{opacity:0;transform:translateY(20px)}
    to{opacity:1;transform:translateY(0)}
}
.card,.hero{
    animation:fadeIn 0.6s ease-out;
}

/* Utility Classes */
.text-center{text-align:center}
.mb-4{margin-bottom:40px}
.mt-4{margin-top:40px}
.font-bold{font-weight:700}
.text-muted{color:#64748b}
</style>
</head>
<body>

<nav>
    <div class="nav-container">
        <div class="nav-brand">💎 SADKO</div>
        <div class="nav-links">
            <a href="app.php" class="<?= $page==='home'?'active':'' ?>">Home</a>
            <a href="app.php?page=invest" class="<?= $page==='invest'?'active':'' ?>">Invest</a>
            <?php if(auth()): ?>
            <a href="app.php?page=dashboard" class="<?= $page==='dashboard'?'active':'' ?>">Dashboard</a>
            <a href="app.php?page=withdraw" class="<?= $page==='withdraw'?'active':'' ?>">Withdraw</a>
            <a href="app.php?action=logout" style="color:#ef4444">Logout</a>
            <?php else: ?>
            <a href="app.php?page=login" class="<?= $page==='login'?'active':'' ?>">Login</a>
            <a href="app.php?page=register" class="<?= $page==='register'?'active':'' ?>">Register</a>
            <?php endif; ?>
        </div>
    </div>
</nav>

<div class="container">

<?php
/* ================= HOME ================= */
if($page==='home'){
echo "
<div class='hero'>
    <h1>🚀 Grow Your Money Daily</h1>
    <p>Earn <b>10% daily returns</b> for 20 days with SADKO INVESTMENT</p>
    <div class='features'>
        <div class='feature-item'>
            <div class='feature-icon'>✓</div>
            <span>Trusted Platform</span>
        </div>
        <div class='feature-item'>
            <div class='feature-icon'>⚡</div>
            <span>Fast Payments</span>
        </div>
        <div class='feature-item'>
            <div class='feature-icon'>🔒</div>
            <span>Secure & Transparent</span>
        </div>
    </div>
</div>

<h2 class='text-center mb-4'>Investment Plans</h2>
<div class='grid'>
    <div class='card plan-card bronze'>
        <div class='plan-icon'>🥉</div>
        <h3 class='plan-title'>Bronze</h3>
        <div class='plan-details'>
            <div class='plan-detail'>
                <span class='label'>Capital</span>
                <span class='value'>KES 100</span>
            </div>
            <div class='plan-detail'>
                <span class='label'>Daily Return</span>
                <span class='value'>KES 10</span>
            </div>
            <div class='plan-detail'>
                <span class='label'>Total Return</span>
                <span class='value'>KES 200</span>
            </div>
        </div>
    </div>
    <div class='card plan-card silver'>
        <div class='plan-icon'>🥈</div>
        <h3 class='plan-title'>Silver</h3>
        <div class='plan-details'>
            <div class='plan-detail'>
                <span class='label'>Capital</span>
                <span class='value'>KES 500</span>
            </div>
            <div class='plan-detail'>
                <span class='label'>Daily Return</span>
                <span class='value'>KES 50</span>
            </div>
            <div class='plan-detail'>
                <span class='label'>Total Return</span>
                <span class='value'>KES 1,000</span>
            </div>
        </div>
    </div>
    <div class='card plan-card gold'>
        <div class='plan-icon'>🥇</div>
        <h3 class='plan-title'>Gold</h3>
        <div class='plan-details'>
            <div class='plan-detail'>
                <span class='label'>Capital</span>
                <span class='value'>KES 1,000</span>
            </div>
            <div class='plan-detail'>
                <span class='label'>Daily Return</span>
                <span class='value'>KES 100</span>
            </div>
            <div class='plan-detail'>
                <span class='label'>Total Return</span>
                <span class='value'>KES 2,000</span>
            </div>
        </div>
    </div>
</div>";
}

/* ================= LOGIN ================= */
if($page==='login'){
echo "<div class='card' style='max-width:480px;margin:0 auto'>
    <h2>Welcome Back</h2>
    <p class='text-muted' style='margin-bottom:32px'>Login to access your dashboard</p>
    <form method='post'>
        <div class='form-group'>
            <label>Email Address</label>
            <input type='email' name='email' placeholder='your@email.com' required>
        </div>
        <div class='form-group'>
            <label>Password</label>
            <input type='password' name='password' placeholder='Enter your password' required>
        </div>
        <button name='action' value='login'>Login to Dashboard</button>
    </form>
    <p class='text-center' style='margin-top:24px;color:#64748b'>
        Don't have an account? <a href='app.php?page=register' style='color:#3b82f6;font-weight:600'>Register</a>
    </p>
</div>";
}

/* ================= REGISTER ================= */
if($page==='register'){
echo "<div class='card' style='max-width:480px;margin:0 auto'>
    <h2>Create Account</h2>
    <p class='text-muted' style='margin-bottom:32px'>Start earning daily returns today</p>
    <form method='post'>
        <div class='form-group'>
            <label>Email Address</label>
            <input type='email' name='email' placeholder='your@email.com' required>
        </div>
        <div class='form-group'>
            <label>Password</label>
            <input type='password' name='password' placeholder='Choose a strong password' required>
        </div>
        <button name='action' value='register'>Create Account</button>
    </form>
    <p class='text-center' style='margin-top:24px;color:#64748b'>
        Already have an account? <a href='app.php?page=login' style='color:#3b82f6;font-weight:600'>Login</a>
    </p>
</div>";
}

/* ================= DASHBOARD ================= */
if($page==='dashboard' && auth()){
$u=$pdo->query("SELECT * FROM users WHERE id=".$_SESSION['uid'])->fetch();
$inv=$pdo->query("SELECT * FROM investments WHERE user_id=".$_SESSION['uid']." ORDER BY id DESC")->fetchAll();
$activeInv = array_filter($inv, fn($i) => $i['active']==1);
$totalInvested = array_sum(array_map(fn($i) => $i['amount'], $inv));

echo "
<h2 class='mb-4'>Dashboard Overview</h2>
<div class='stats-grid'>
    <div class='stat-card'>
        <div class='stat-icon' style='background:linear-gradient(135deg,#dcfce7,#bbf7d0)'>💰</div>
        <div class='stat-content'>
            <div class='stat-value'>KES ".number_format($u['balance'],2)."</div>
            <div class='stat-label'>Available Balance</div>
        </div>
    </div>
    <div class='stat-card'>
        <div class='stat-icon' style='background:linear-gradient(135deg,#fef3c7,#fde68a)'>📊</div>
        <div class='stat-content'>
            <div class='stat-value'>".count($activeInv)."</div>
            <div class='stat-label'>Active Investments</div>
        </div>
    </div>
    <div class='stat-card'>
        <div class='stat-icon' style='background:linear-gradient(135deg,#e0e7ff,#c7d2fe)'>💎</div>
        <div class='stat-content'>
            <div class='stat-value'>KES ".number_format($totalInvested,2)."</div>
            <div class='stat-label'>Total Invested</div>
        </div>
    </div>
    <div class='stat-card'>
        <div class='stat-icon' style='background:linear-gradient(135deg,#fce7f3,#fbcfe8)'>🔗</div>
        <div class='stat-content'>
            <div class='stat-value'>{$u['referral_code']}</div>
            <div class='stat-label'>Referral Code</div>
        </div>
    </div>
</div>

<h3 class='mt-4 mb-4'>Your Investments</h3>";

if(empty($inv)){
    echo "<div class='empty-state'>
        <div class='empty-icon'>📈</div>
        <h3>No investments yet</h3>
        <p>Start investing today to earn daily returns</p>
        <a href='app.php?page=invest'><button style='max-width:200px;margin-top:20px'>Start Investing</button></a>
    </div>";
} else {
    echo "<div class='grid'>";
    foreach($inv as $i){
        $remain = 20 - $i['days_paid'];
        $progress = ($i['days_paid'] / 20) * 100;
        $statusBadge = $i['active'] ? "<span class='badge success'>Active</span>" : "<span class='badge completed'>Completed</span>";
        
        echo "<div class='investment-card'>
            <div class='investment-header'>
                <div class='investment-tier'>{$i['tier']} Plan</div>
                {$statusBadge}
            </div>
            <div class='progress-bar'>
                <div class='progress-fill' style='width:{$progress}%'></div>
            </div>
            <div class='investment-details'>
                <div class='detail-item'>
                    <span class='detail-label'>Capital</span>
                    <span class='detail-value'>KES {$i['amount']}</span>
                </div>
                <div class='detail-item'>
                    <span class='detail-label'>Daily Return</span>
                    <span class='detail-value'>KES {$i['daily_return']}</span>
                </div>
                <div class='detail-item'>
                    <span class='detail-label'>Days Paid</span>
                    <span class='detail-value'>{$i['days_paid']}/20</span>
                </div>
                <div class='detail-item'>
                    <span class='detail-label'>Days Remaining</span>
                    <span class='detail-value'>{$remain} days</span>
                </div>
            </div>
        </div>";
    }
    echo "</div>";
}
}

/* ================= INVEST ================= */
if($page==='invest'){
echo "<h2 class='text-center mb-4'>Choose Your Investment Plan</h2>";
if(!auth()){
    echo "<div class='alert info'>
        <span style='font-size:24px'>ℹ️</span>
        <span>Please <a href='app.php?page=login' style='color:#1e40af;font-weight:600'>login</a> or <a href='app.php?page=register' style='color:#1e40af;font-weight:600'>register</a> to start investing</span>
    </div>";
}
echo "<div class='grid'>";
$plans=[
    [100,'🥉','Bronze','#cd7f32'],
    [500,'🥈','Silver','#c0c0c0'],
    [1000,'🥇','Gold','#ffd700']
];
foreach($plans as $p){
    $daily = $p[0] * 0.1;
    $total = $p[0] * 2;
    $class = strtolower($p[2]);
    
    echo "<div class='card plan-card {$class}'>
        <div class='plan-icon'>{$p[1]}</div>
        <h3 class='plan-title'>{$p[2]}</h3>
        <div class='plan-details'>
            <div class='plan-detail'>
                <span class='label'>Capital Required</span>
                <span class='value'>KES ".number_format($p[0])."</span>
            </div>
            <div class='plan-detail'>
                <span class='label'>Daily Return</span>
                <span class='value'>KES ".number_format($daily)."</span>
            </div>
            <div class='plan-detail'>
                <span class='label'>Investment Period</span>
                <span class='value'>20 Days</span>
            </div>
            <div class='plan-detail'>
                <span class='label'>Total Return</span>
                <span class='value' style='color:{$p[3]};font-size:18px'>KES ".number_format($total)."</span>
            </div>
        </div>";
    
    if(auth()){
        echo "<form method='post' style='margin-top:24px'>
            <input type='hidden' name='amount' value='{$p[0]}'>
            <button name='action' value='invest'>Invest Now</button>
        </form>";
    } else {
        echo "<button class='secondary' onclick='window.location.href=\"app.php?page=login\"' style='margin-top:24px'>Login to Invest</button>";
    }
    
    echo "</div>";
}
echo "</div>";

echo "<div class='card' style='margin-top:40px;background:linear-gradient(135deg,#eff6ff,#dbeafe);border:2px solid #bfdbfe'>
    <h3 style='color:#1e40af;margin-bottom:16px'>💡 How It Works</h3>
    <div style='display:grid;gap:16px'>
        <div style='display:flex;gap:12px;align-items:start'>
            <span style='background:#3b82f6;color:#fff;width:28px;height:28px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-weight:700;flex-shrink:0'>1</span>
            <div>
                <strong style='color:#1e293b'>Choose a Plan</strong>
                <p style='color:#475569;margin:4px 0 0 0'>Select Bronze, Silver, or Gold based on your investment capacity</p>
            </div>
        </div>
        <div style='display:flex;gap:12px;align-items:start'>
            <span style='background:#3b82f6;color:#fff;width:28px;height:28px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-weight:700;flex-shrink:0'>2</span>
            <div>
                <strong style='color:#1e293b'>Earn Daily Returns</strong>
                <p style='color:#475569;margin:4px 0 0 0'>Receive 10% of your investment daily for 20 consecutive days</p>
            </div>
        </div>
        <div style='display:flex;gap:12px;align-items:start'>
            <span style='background:#3b82f6;color:#fff;width:28px;height:28px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-weight:700;flex-shrink:0'>3</span>
            <div>
                <strong style='color:#1e293b'>Withdraw Anytime</strong>
                <p style='color:#475569;margin:4px 0 0 0'>Withdraw your earnings to M-Pesa once you reach the minimum threshold</p>
            </div>
        </div>
    </div>
</div>";
}

/* ================= WITHDRAW ================= */
if($page==='withdraw' && auth()){
$u=$pdo->query("SELECT * FROM users WHERE id=".$_SESSION['uid'])->fetch();
$withdrawals=$pdo->query("SELECT * FROM withdrawals WHERE user_id=".$_SESSION['uid']." ORDER BY id DESC")->fetchAll();

echo "<div style='max-width:600px;margin:0 auto'>
    <div class='card'>
        <h2>Withdraw Funds</h2>
        <p class='text-muted' style='margin-bottom:24px'>Request a withdrawal to your M-Pesa account</p>
        
        <div class='alert info' style='margin-bottom:24px'>
            <span style='font-size:20px'>💰</span>
            <div>
                <strong>Available Balance: KES ".number_format($u['balance'],2)."</strong>
                <p style='margin:4px 0 0 0;font-size:14px'>Minimum withdrawal: KES {$config['min_withdraw']}</p>
            </div>
        </div>
        
        <form method='post'>
            <div class='form-group'>
                <label>M-Pesa Phone Number</label>
                <input type='tel' name='phone' placeholder='254712345678' pattern='[0-9]+' required>
                <small style='color:#64748b;font-size:13px;display:block;margin-top:4px'>Enter your phone number in format: 254XXXXXXXXX</small>
            </div>
            <div class='form-group'>
                <label>Withdrawal Amount (KES)</label>
                <input type='number' name='amount' placeholder='Enter amount' min='{$config['min_withdraw']}' max='{$u['balance']}' step='0.01' required>
                <small style='color:#64748b;font-size:13px;display:block;margin-top:4px'>Minimum: KES {$config['min_withdraw']} | Available: KES ".number_format($u['balance'],2)."</small>
            </div>
            <button name='action' value='withdraw'>Request Withdrawal</button>
        </form>
    </div>
    
    <h3 style='margin-top:40px;margin-bottom:20px'>Withdrawal History</h3>";

if(empty($withdrawals)){
    echo "<div class='empty-state'>
        <div class='empty-icon'>💸</div>
        <h3>No withdrawals yet</h3>
        <p>Your withdrawal history will appear here</p>
    </div>";
} else {
    echo "<div style='display:grid;gap:16px'>";
    foreach($withdrawals as $w){
        $statusClass = $w['status']==='PENDING' ? 'pending' : ($w['status']==='COMPLETED' ? 'success' : 'warning');
        $statusIcon = $w['status']==='PENDING' ? '⏳' : ($w['status']==='COMPLETED' ? '✅' : '❌');
        
        echo "<div class='card' style='padding:20px'>
            <div style='display:flex;justify-content:space-between;align-items:center;margin-bottom:12px'>
                <div>
                    <div style='font-size:20px;font-weight:700;color:#1e293b'>KES ".number_format($w['amount'],2)."</div>
                    <div style='font-size:14px;color:#64748b;margin-top:4px'>{$w['phone']}</div>
                </div>
                <span class='badge {$statusClass}'>{$statusIcon} {$w['status']}</span>
            </div>
            <div style='font-size:13px;color:#94a3b8;padding-top:12px;border-top:1px solid #f1f5f9'>
                Requested: ".date('M d, Y H:i', $w['created_at'])."
            </div>
        </div>";
    }
    echo "</div>";
}
echo "</div>";
}
?>

</div>

<footer style="background:#fff;margin-top:80px;padding:40px 24px;border-top:1px solid #e2e8f0">
    <div style="max-width:1200px;margin:0 auto;text-align:center">
        <div style="font-size:24px;font-weight:700;background:linear-gradient(135deg,#3b82f6,#8b5cf6);-webkit-background-clip:text;-webkit-text-fill-color:transparent;margin-bottom:16px">
            💎 SADKO INVESTMENT
        </div>
        <p style="color:#64748b;margin-bottom:8px">Grow your wealth with consistent daily returns</p>
        <p style="color:#94a3b8;font-size:14px">© <?= date('Y') ?> SADKO Investment. All rights reserved.</p>
        <div style="margin-top:24px;display:flex;gap:24px;justify-content:center;flex-wrap:wrap">
            <a href="#" style="color:#64748b;text-decoration:none;font-size:14px">Terms of Service</a>
            <a href="#" style="color:#64748b;text-decoration:none;font-size:14px">Privacy Policy</a>
            <a href="#" style="color:#64748b;text-decoration:none;font-size:14px">Contact Support</a>
        </div>
    </div>
</footer>

</body>
</html>