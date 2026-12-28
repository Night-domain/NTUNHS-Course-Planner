<?php
declare(strict_types=1);

date_default_timezone_set('Asia/Taipei');
foreach (@file(dirname(__DIR__) . '/.env', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
    $line = trim($line);
    if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) continue;
    [$name, $value] = explode('=', $line, 2);
    $name = trim($name);
    if (!preg_match('/^[A-Z][A-Z0-9_]*$/', $name)) continue;
    if (getenv($name) !== false) continue;
    $value = trim($value);
    if (strlen($value) >= 2 && $value[0] === '"' && substr($value, -1) === '"') $value = substr($value, 1, -1);
    putenv($name . '=' . $value);
}

$isHttps = (getenv('APP_HTTPS') === '1') || ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'));
ini_set('display_errors', getenv('APP_ENV') === 'local' ? '0' : '0');
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
session_name('ntunhs_session');
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_set_cookie_params(['lifetime'=>0,'path'=>'/','secure'=>$isHttps,'httponly'=>true,'samesite'=>'Lax']);
    session_start();
}
if (!headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; font-src 'self'; object-src 'none'; base-uri 'self'; frame-ancestors 'none'; form-action 'self'");
    if ($isHttps) header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
}

function env_val(string $name, string $default=''): string { $v=getenv($name); return $v===false ? $default : $v; }
function db(): PDO {
    static $db = null;
    if ($db === null) {
        $dsn = 'mysql:host=' . env_val('DB_HOST','127.0.0.1') . ';port=' . env_val('DB_PORT','3306') . ';dbname=' . env_val('DB_DATABASE','ntunhs_planner') . ';charset=utf8mb4';
        $db = new PDO($dsn, env_val('DB_USERNAME','root'), env_val('DB_PASSWORD',''), [
            PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES=>false,
        ]);
    }
    return $db;
}
function query(string $sql,array $params=[]): PDOStatement { $stmt=db()->prepare($sql); $stmt->execute($params); return $stmt; }
function one(string $sql,array $params=[]): ?array { $r=query($sql,$params)->fetch(); return $r===false?null:$r; }
function all(string $sql,array $params=[]): array { return query($sql,$params)->fetchAll(); }
function esc(mixed $s): string { return htmlspecialchars((string)($s??''),ENT_QUOTES | ENT_SUBSTITUTE,'UTF-8'); }
function app_url(string $page='home',array $args=[]): string { return '?'.http_build_query(['page'=>$page]+$args,'','&',PHP_QUERY_RFC3986); }
function full_url(string $page, array $args=[]): string {
    $base=rtrim(env_val('APP_URL'),'/');
    if ($base === '') {
        $host=$_SERVER['HTTP_HOST']??'localhost';
        $script=$_SERVER['SCRIPT_NAME']??'/index.php';
        $base=(getenv('APP_HTTPS')==='1'?'https':'http').'://'.$host.rtrim(dirname($script),'/\\');
    }
    return $base.'/index.php'.app_url($page,$args);
}
function redirect_to(string $page='home',array $args=[]): never { header('Location: '.app_url($page,$args),true,303); exit; }
function csrf_token(): string { if (empty($_SESSION['csrf'])) $_SESSION['csrf']=bin2hex(random_bytes(32)); return $_SESSION['csrf']; }
function csrf_field(): string { return '<input type="hidden" name="csrf" value="'.esc(csrf_token()).'">'; }
function verify_csrf(): void {
    if (!isset($_POST['csrf']) || !is_string($_POST['csrf']) || !hash_equals(csrf_token(),$_POST['csrf'])) { http_response_code(419); exit('安全驗證失敗，請返回並重新整理頁面。'); }
}
function current_user(): ?array {
    static $cache='unset';
    if ($cache!=='unset') return $cache;
    $id=(int)($_SESSION['user_id']??0);
    if (!$id) return $cache=null;
    $row=one('SELECT id, username,display_name,email,role,status FROM users WHERE id=?',[$id]);
    if (!$row || $row['status']!=='active') { unset($_SESSION['user_id']); return $cache=null; }
    return $cache=$row;
}
function require_login(): array { $u=current_user(); if (!$u) { flash('error','請先登入才能使用此功能。'); redirect_to('login'); } return $u; }
function require_admin(): array { $u=require_login(); if ($u['role']!=='admin') { http_response_code(403); render_denied(); exit; } return $u; }
function flash(string $kind,string $message): void { $_SESSION['flash'][]=['kind'=>$kind,'message'=>$message]; }
function pull_flashes(): array { $f=$_SESSION['flash']??[]; unset($_SESSION['flash']); return $f; }
function poststr(string $key,int $max=255): string { return trim(mb_substr_compat((string)($_POST[$key]??''),$max)); }
function mb_substr_compat(string $value,int $length): string { if (function_exists('mb_substr')) return mb_substr($value,0,$length); $chars=preg_split('//u',$value,-1,PREG_SPLIT_NO_EMPTY); return is_array($chars) ? implode('',array_slice($chars,0,$length)) : substr($value,0,$length); }
function num(mixed $v): int { return filter_var($v,FILTER_VALIDATE_INT)!==false ? (int)$v : 0; }
function audit(string $action,string $type,string|int|null $target=null,string $description=''): void {
    query('INSERT INTO audit_logs(user_id,action,target_type,target_id,description) VALUES (?,?,?,?,?)',[(int)(current_user()['id']??0)?:null,$action,$type,$target===null?null:(string)$target,mb_substr_compat($description,450)]);
}
function active_plan_for(int $id): ?array {
    $u=current_user(); if (!$u) return null;
    return one('SELECT * FROM course_plans WHERE id=? AND user_id=?',[$id,$u['id']]);
}
function safe_password(string $pwd): bool { return strlen($pwd)>=10 && strlen($pwd)<=200; }
function day_name(int $day): string { return ['','一','二','三','四','五','六','日'][$day]??'?'; }
function pattern_name(string $pattern): string { return ['all'=>'每週','odd'=>'單週','even'=>'雙週','special'=>'特殊週次'][$pattern]??$pattern; }
function clean_semester(string $s): bool { return (bool)preg_match('/^\d{2,3}-[12]$/',$s); }
function format_slot(array $s): string { return '週'.day_name((int)$s['weekday']).' '.$s['start_period'].'–'.$s['end_period'].' 節（'.pattern_name((string)$s['week_pattern']).'）'; }
function validate_email(string $s): bool { return $s==='' || (strlen($s)<=190 && filter_var($s,FILTER_VALIDATE_EMAIL)!==false); }
function render_denied(): void { echo '<!doctype html><html lang="zh-Hant"><meta charset="utf-8"><title>無權限</title><body><h1>403 無權限</h1><p>你的帳號不能操作此功能。</p><a href="?page=home">返回首頁</a></body></html>'; }
