<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';
require dirname(__DIR__).'/app/domain.php';
require dirname(__DIR__).'/app/actions.php';
require dirname(__DIR__).'/app/views.php';

$page=(string)($_GET['page']??'home');
try {
    if($_SERVER['REQUEST_METHOD']==='POST')handle_post();
    if($page==='export')export_plan(num($_GET['plan']??0));
    switch($page) {
        case 'home': landing_page(); break;
        case 'login': login_page(); break;
        case 'forgot': forgot_page(); break;
        case 'reset': reset_page(); break;
        case 'courses': courses_page(); break;
        case 'detail': detail_page(); break;
        case 'planner': planner_page(); break;
        case 'compare': compare_page(); break;
        case 'shared': shared_page(); break;
        case 'profile': profile_page(); break;
        case 'admin': admin_page(); break;
        case 'admin_courses': admin_courses_page(); break;
        case 'admin_users': admin_users_page(); break;
        case 'admin_import': admin_import_page(); break;
        case 'admin_audit': audit_page(); break;
        default: http_response_code(404);render_top('頁面不存在');echo '<section class="panel empty-state"><h2>找不到這個頁面</h2><a class="btn btn-primary" href="'.app_url('home').'">返回首頁</a></section>';render_bottom();
    }
} catch(Throwable $e) {
    error_log('NTUNHS render: '.$e->getMessage());
    http_response_code(500);
    $dbProblem=$e instanceof PDOException;
    echo '<!doctype html><html lang="zh-Hant"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>系統暫時無法載入</title><link rel="stylesheet" href="assets/style.css"><main class="system-error"><div class="empty-symbol">!</div><h1>系統暫時無法載入</h1><p>'.($dbProblem?'無法連線至資料庫，請確認 MySQL 已啟動、資料庫已匯入，並檢查 .env 設定。':'發生非預期錯誤，請聯絡系統管理者。').'</p><a class="btn btn-primary" href="?page=home">重新載入</a></main></html>';
}
