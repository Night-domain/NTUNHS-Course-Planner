<?php
declare(strict_types=1);

function handle_post(): never {
    verify_csrf();
    $action=poststr('action',80);
    try {
        switch($action){
            case 'login': do_login(); break;
            case 'logout': $_SESSION=[]; session_regenerate_id(true); flash('success','已安全登出。'); redirect_to('login');
            case 'profile': do_profile(); break;
            case 'password': do_change_password(); break;
            case 'forgot': do_forgot_password(); break;
            case 'reset_password': do_reset_password(); break;
            case 'plan_create': do_plan_create(); break;
            case 'plan_rename': do_plan_rename(); break;
            case 'plan_duplicate': do_plan_duplicate(); break;
            case 'plan_delete': do_plan_delete(); break;
            case 'plan_add': do_plan_add(); break;
            case 'plan_add_bulk': do_plan_add_bulk(); break;
            case 'plan_remove': do_plan_remove(); break;
            case 'share_create': do_share_create(); break;
            case 'share_revoke': do_share_revoke(); break;
            case 'admin_course_save': do_admin_course_save(); break;
            case 'admin_course_toggle': do_admin_course_toggle(); break;
            case 'admin_user_save': do_admin_user_save(); break;
            case 'admin_import_preview': do_import_preview(); break;
            case 'admin_import_publish': do_import_publish(); break;
            case 'admin_import_cancel': require_admin(); unset($_SESSION['import_preview']);flash('info','已取消匯入批次。');redirect_to('admin_import');
            default: throw new InvalidArgumentException('未知操作，請重新整理後再試。');
        }
    } catch (Throwable $e) {
        error_log('NTUNHS action '.$action.': '.$e->getMessage());
        if(db()->inTransaction()) db()->rollBack();
        $safe=$e instanceof InvalidArgumentException || $e instanceof DomainException;
        flash('error',$safe?$e->getMessage():'操作失敗。請檢查資料或聯絡系統管理者。');
        $page=poststr('return_page',50);
        $allowed=['login','profile','forgot','reset','courses','planner','compare','admin_courses','admin_users','admin_import','admin','admin_audit'];
        if(!in_array($page,$allowed,true))$page='home';
        $args=[];
        foreach(['plan','offering','edit','user'] as $k){if(isset($_POST[$k]) && num($_POST[$k])>0)$args[$k]=num($_POST[$k]);}
        if($page==='courses') $args=course_return_filters();
        redirect_to($page,$args);
    }
}
function do_login(): never {
    $username=poststr('username',60);$pwd=(string)($_POST['password']??'');
    if($username==='')throw new InvalidArgumentException('請輸入帳號。');
    $key=hash('sha256',strtolower($username).'|'.($_SERVER['REMOTE_ADDR']??'unknown'));
    $recent=one('SELECT COUNT(*) AS n FROM login_attempts WHERE account_key=? AND attempted_at>DATE_SUB(NOW(),INTERVAL 15 MINUTE)',[$key]);
    if((int)($recent['n']??0)>=8)throw new InvalidArgumentException('登入失敗次數過多，請 15 分鐘後再試。');
    $u=one('SELECT * FROM users WHERE username=? LIMIT 1',[$username]);
    if(!$u||$u['status']!=='active'||!password_verify($pwd,$u['password_hash'])){
        query('INSERT INTO login_attempts(account_key) VALUES (?)',[$key]);
        throw new InvalidArgumentException('帳號或密碼錯誤，或帳號已停用。');
    }
    if(password_needs_rehash($u['password_hash'],PASSWORD_DEFAULT))query('UPDATE users SET password_hash=? WHERE id=?',[password_hash($pwd,PASSWORD_DEFAULT),$u['id']]);
    query('DELETE FROM login_attempts WHERE account_key=?',[$key]);
    session_regenerate_id(true);$_SESSION['user_id']=(int)$u['id'];
    audit('login','user',$u['id'],'登入成功');flash('success','歡迎回來，'.$u['display_name'].'！');redirect_to('home');
}
function do_profile(): never {
    $u=require_login();$name=poststr('display_name',80);$email=poststr('email',190);$pwd=(string)($_POST['current_password']??'');
    if($name==='')throw new InvalidArgumentException('顯示名稱不可空白。');
    if(!validate_email($email))throw new InvalidArgumentException('電子郵件格式不正確。');
    $row=one('SELECT password_hash FROM users WHERE id=?',[$u['id']]);
    if(!password_verify($pwd,$row['password_hash']))throw new InvalidArgumentException('修改資料前請輸入正確的目前密碼。');
    query('UPDATE users SET display_name=?,email=? WHERE id=?',[$name,$email?:null,$u['id']]);audit('profile_update','user',$u['id'],'修改個人資料');flash('success','個人資料已更新。');redirect_to('profile');
}
function do_change_password(): never {
    $u=require_login();$old=(string)($_POST['current_password']??'');$new=(string)($_POST['new_password']??'');$confirmation=(string)($_POST['confirm_password']??'');
    $row=one('SELECT password_hash FROM users WHERE id=?',[$u['id']]);
    if(!password_verify($old,$row['password_hash']))throw new InvalidArgumentException('原密碼不正確。');
    if(!safe_password($new)||$new!==$confirmation)throw new InvalidArgumentException('新密碼需至少 10 個字元，且兩次輸入相同。');
    query('UPDATE users SET password_hash=? WHERE id=?',[password_hash($new,PASSWORD_DEFAULT),$u['id']]);
    audit('password_change','user',$u['id'],'變更本人密碼');session_regenerate_id(true);flash('success','密碼已變更。');redirect_to('profile');
}
function do_forgot_password(): never {
    $email=poststr('email',190);
    if(!validate_email($email)||$email==='')throw new InvalidArgumentException('請輸入有效的電子郵件。');
    $u=one('SELECT id,email FROM users WHERE email=? AND status="active"',[$email]);
    $from=env_val('MAIL_FROM');
    if($u && $from && filter_var($from,FILTER_VALIDATE_EMAIL)){
        $token=bin2hex(random_bytes(32));
        query('INSERT INTO password_resets(user_id,token_hash,expires_at) VALUES(?,?,DATE_ADD(NOW(),INTERVAL 30 MINUTE))',[$u['id'],hash('sha256',$token)]);
        $link=full_url('reset',['token'=>$token]);
        $body="您好：\n\n請於 30 分鐘內使用以下連結重設密碼：\n$link\n\n若不是您本人提出，請忽略此信。\n";
        $host=parse_url($link,PHP_URL_HOST)?:'localhost';
        if(!mail($email,'NTUNHS Planner - Password Reset',$body,'From: '.$from."\r\nContent-Type: text/plain; charset=UTF-8\r\n")) error_log('Password reset mail failed for user ID '.$u['id']);
    }
    flash('info','若帳號已登記電子郵件且網站郵件服務已設定，將寄送重設連結；否則請聯絡課程管理者。');redirect_to('login');
}
function do_reset_password(): never {
    $token=poststr('token',128);$new=(string)($_POST['new_password']??'');$confirm=(string)($_POST['confirm_password']??'');
    if(!preg_match('/^[0-9a-f]{64}$/',$token)||!safe_password($new)||$new!==$confirm)throw new InvalidArgumentException('連結或新密碼格式不正確。');
    $r=one('SELECT * FROM password_resets WHERE token_hash=? AND expires_at>NOW() AND used_at IS NULL', [hash('sha256',$token)]);
    if(!$r)throw new InvalidArgumentException('重設連結已失效或已使用。');
    db()->beginTransaction();
    query('UPDATE users SET password_hash=? WHERE id=?',[password_hash($new,PASSWORD_DEFAULT),$r['user_id']]);
    query('UPDATE password_resets SET used_at=NOW() WHERE id=?',[$r['id']]);
    db()->commit();
    flash('success','密碼已重設，請重新登入。');redirect_to('login');
}
function do_plan_create(): never {
    $u=require_login();$title=poststr('title',100);$sem=poststr('semester',20);
    if($title===''||!clean_semester($sem))throw new InvalidArgumentException('請填入方案名稱及有效學期（例如 115-1）。');
    query('INSERT INTO course_plans(user_id,semester,title) VALUES(?,?,?)',[$u['id'],$sem,$title]);$id=(int)db()->lastInsertId();
    flash('success','規劃方案已建立。');redirect_to('planner',['plan'=>$id]);
}
function owned_plan(): array {
    $u=require_login();$plan=active_plan_for(num($_POST['plan']??0));
    if(!$plan)throw new InvalidArgumentException('找不到你的規劃方案。');return $plan;
}
function do_plan_rename(): never { $plan=owned_plan();$title=poststr('title',100);if($title==='')throw new InvalidArgumentException('請填入方案名稱。');query('UPDATE course_plans SET title=? WHERE id=?',[$title,$plan['id']]);flash('success','方案已重新命名。');redirect_to('planner',['plan'=>$plan['id']]); }
function do_plan_duplicate(): never {
    $plan=owned_plan();$u=require_login();db()->beginTransaction();
    query('INSERT INTO course_plans(user_id,semester,title) VALUES(?,?,?)',[$u['id'],$plan['semester'],mb_substr_compat($plan['title'].'（複製）',100)]);
    $id=(int)db()->lastInsertId();query('INSERT INTO plan_items(plan_id,offering_id) SELECT ?,offering_id FROM plan_items WHERE plan_id=?',[$id,$plan['id']]);db()->commit();flash('success','方案已複製。');redirect_to('planner',['plan'=>$id]);
}
function do_plan_delete(): never { $p=owned_plan();query('DELETE FROM course_plans WHERE id=?',[$p['id']]);flash('success','方案已刪除。');redirect_to('planner'); }
/** Safely retain ONLY whitelisted search filters after a POST, never an arbitrary URL. */
function course_return_filters(): array {
    $raw=$_POST['return_filters']??'';
    if(!is_string($raw) || strlen($raw)>2500)return [];
    parse_str($raw,$filters);
    $limits=['semester'=>20,'department'=>100,'category'=>80,'grade'=>30,'day'=>2,'period'=>2,'q'=>70];
    $result=[];
    foreach($limits as $key=>$max){
        $value=$filters[$key]??null;
        if(!is_string($value))continue;
        $value=mb_substr_compat(trim($value),$max);
        if($value!=='' && ($key!=='semester' || clean_semester($value))) $result[$key]=$value;
    }
    return $result;
}
function redirect_after_plan_add(array $plan): never {
    if(poststr('return_page',50)==='courses')redirect_to('courses',course_return_filters());
    redirect_to('planner',['plan'=>$plan['id']]);
}
function do_plan_add(): never {
    $p=owned_plan();$o=get_offering(num($_POST['offering']??0),true);
    if(!$o)throw new InvalidArgumentException('班別不存在或已停止發布。');
    if($o['semester']!==$p['semester'])throw new InvalidArgumentException('方案與課程所屬學期不同，請選擇正確方案。');
    $found=one('SELECT 1 FROM plan_items WHERE plan_id=? AND offering_id=?',[$p['id'],$o['id']]);
    if($found){flash('info','「'.$o['title'].'」已在方案中，不需要重複加入。');redirect_after_plan_add($p);}
    query('INSERT INTO plan_items(plan_id,offering_id) VALUES (?,?)',[$p['id'],$o['id']]);
    query('UPDATE course_plans SET updated_at=NOW() WHERE id=?',[$p['id']]);
    flash('success','已將「'.$o['title'].'」加入「'.$p['title'].'」。可繼續搜尋、選取其他課程，或前往我的規劃查看衝堂結果。');
    redirect_after_plan_add($p);
}
function do_plan_add_bulk(): never {
    $p=owned_plan();
    $raw=$_POST['offerings']??null;
    if(!is_array($raw)||!$raw)throw new InvalidArgumentException('請先勾選至少一門課程。');
    if(count($raw)>250)throw new InvalidArgumentException('單次最多加入 250 個班別，請分批操作。');
    $ids=[];
    foreach($raw as $value){
        if(!is_string($value)||!ctype_digit($value)||(int)$value<=0)throw new InvalidArgumentException('選取的課程資料格式不正確。');
        $ids[]=(int)$value;
    }
    $ids=array_values(array_unique($ids));
    $marks=implode(',',array_fill(0,count($ids),'?'));
    $rows=all("SELECT id,semester FROM course_offerings WHERE is_published=1 AND id IN ($marks)",$ids);
    if(count($rows)!==count($ids))throw new InvalidArgumentException('部分課程已下架或不存在，請重新整理後選取。');
    foreach($rows as $row)if($row['semester']!==$p['semester'])throw new InvalidArgumentException('所選課程與規劃方案的學期不同。');
    // Duplicate entries are skipped; everything else is written in one transaction.
    db()->beginTransaction();
    $existing=all("SELECT offering_id FROM plan_items WHERE plan_id=? AND offering_id IN ($marks)",array_merge([(int)$p['id']],$ids));
    $known=array_fill_keys(array_map(fn($r)=>(int)$r['offering_id'],$existing),true);
    $added=0;
    foreach($ids as $id){
        if(isset($known[$id]))continue;
        query('INSERT INTO plan_items(plan_id,offering_id) VALUES (?,?)',[$p['id'],$id]);
        $added++;
    }
    if($added)query('UPDATE course_plans SET updated_at=NOW() WHERE id=?',[$p['id']]);
    db()->commit();
    $skipped=count($ids)-$added;
    $msg='已將 '.$added.' 門課程加入「'.$p['title'].'」。';
    if($skipped)$msg.=' 另有 '.$skipped.' 門原本已在方案內，已自動略過。';
    $msg.=' 可繼續選課，或到「我的規劃」檢查課表與衝堂。';
    flash($added?'success':'info',$msg);
    redirect_after_plan_add($p);
}
function do_plan_remove(): never { $p=owned_plan();$id=num($_POST['offering']??0);query('DELETE FROM plan_items WHERE plan_id=? AND offering_id=?',[$p['id'],$id]);query('UPDATE course_plans SET updated_at=NOW() WHERE id=?',[$p['id']]);flash('success','已從方案移除課程。');redirect_to('planner',['plan'=>$p['id']]); }
function do_share_create(): never {
    $p=owned_plan();$days=num($_POST['days']??7);if(!in_array($days,[1,7,14,30],true))throw new InvalidArgumentException('分享期限不正確。');
    $token=bin2hex(random_bytes(32));query('INSERT INTO share_links(plan_id,token_hash,expires_at) VALUES(?,?,DATE_ADD(NOW(),INTERVAL '.$days.' DAY))',[$p['id'],hash('sha256',$token)]);
    audit('share_create','plan',$p['id'],'建立期限 '.$days.' 天的分享連結');
    $_SESSION['share_once']=full_url('shared',['t'=>$token]);flash('success','已建立唯讀分享連結，請複製頁面顯示的網址。');redirect_to('planner',['plan'=>$p['id']]);
}
function do_share_revoke(): never {
    $p=owned_plan();$id=num($_POST['link']??0);
    query('UPDATE share_links SET revoked_at=NOW() WHERE id=? AND plan_id=? AND revoked_at IS NULL',[$id,$p['id']]);
    audit('share_revoke','plan',$p['id'],'撤銷分享連結 #'.$id);flash('success','已撤銷分享連結。');redirect_to('planner',['plan'=>$p['id']]);
}
function do_admin_course_save(): never {
    require_admin();$id=num($_POST['offering']??0);
    $code=poststr('code',40);$title=poststr('title',180);$department=poststr('department',100);$sem=poststr('semester',20);$class=poststr('class_code',40)?:'01';
    $credits=(float)($_POST['credits']??0);$category=poststr('category',80)?:'選修';$teacher=poststr('teacher',100);$grade=poststr('grade_level',30);$classroom=poststr('classroom',100);$remarks=poststr('remarks',2500);
    $capacity=poststr('capacity',7);$cap=$capacity===''?null:num($capacity);$delivery=poststr('delivery_mode',40)?:'實體';
    if(!$code||!$title||!$department||!clean_semester($sem)||!preg_match('/^[A-Za-z0-9._-]{1,40}$/',$code)||$credits<0||$credits>12||($capacity!=='' && ($cap<0||$cap>10000)))throw new InvalidArgumentException('請檢查課程代碼、名稱、系所、學期、學分與人數欄位。');
    $slots=parse_schedule_spec(poststr('times_spec',2000));
    db()->beginTransaction();
    if($id){
        $original=get_offering($id);if(!$original)throw new InvalidArgumentException('找不到要修改的課程班別。');
        $owner=one('SELECT id FROM courses WHERE code=?',[$code]);
        if($owner && (int)$owner['id']!==(int)$original['course_id'])throw new InvalidArgumentException('課程代碼已由其他科目使用。');
        query('UPDATE courses SET code=?,title=?,credits=?,department=?,category=? WHERE id=?',[$code,$title,$credits,$department,$category,$original['course_id']]);
        query('UPDATE course_offerings SET semester=?,class_code=?,teacher=?,grade_level=?,classroom=?,capacity=?,delivery_mode=?,remarks=?,is_published=1 WHERE id=?',[$sem,$class,$teacher,$grade,$classroom,$cap,$delivery,$remarks,$id]);
    } else {
        $course=one('SELECT id FROM courses WHERE code=?',[$code]);
        if($course){$courseId=(int)$course['id'];query('UPDATE courses SET title=?,credits=?,department=?,category=? WHERE id=?',[$title,$credits,$department,$category,$courseId]);}
        else{query('INSERT INTO courses(code,title,credits,department,category) VALUES(?,?,?,?,?)',[$code,$title,$credits,$department,$category]);$courseId=(int)db()->lastInsertId();}
        query('INSERT INTO course_offerings(course_id,semester,class_code,teacher,grade_level,classroom,capacity,delivery_mode,remarks) VALUES(?,?,?,?,?,?,?,?,?)',[$courseId,$sem,$class,$teacher,$grade,$classroom,$cap,$delivery,$remarks]);$id=(int)db()->lastInsertId();
    }
    store_slots($id,$slots);audit($original??false?'course_edit':'course_create','offering',$id,$code.' '.$title);db()->commit();
    flash('success','課程班別已儲存。');redirect_to('admin_courses',['semester'=>$sem]);
}
function do_admin_course_toggle(): never {
    require_admin();$id=num($_POST['offering']??0);$o=get_offering($id);if(!$o)throw new InvalidArgumentException('找不到班別。');
    $state=($o['is_published']?0:1);query('UPDATE course_offerings SET is_published=? WHERE id=?',[$state,$id]);
    audit('course_status','offering',$id,$state?'重新發布':'停用');flash('success',$state?'已重新發布課程。':'已停用課程（已存在的學生方案保留紀錄）。');redirect_to('admin_courses');
}
function do_admin_user_save(): never {
    $self=require_admin();$id=num($_POST['user']??0);$name=poststr('display_name',80);$username=poststr('username',60);$email=poststr('email',190);$role=poststr('role',12);$status=poststr('status',12)?:'active';$pwd=(string)($_POST['password']??'');
    if(!preg_match('/^[A-Za-z0-9._-]{3,60}$/',$username)||$name===''||!validate_email($email)||!in_array($role,['student','admin'],true)||!in_array($status,['active','disabled'],true))throw new InvalidArgumentException('請檢查帳號名稱、姓名、電子郵件、角色及狀態。');
    db()->beginTransaction();
    if($id){
        $before=one('SELECT * FROM users WHERE id=? FOR UPDATE',[$id]);if(!$before)throw new InvalidArgumentException('找不到該帳號。');
        if((int)$self['id']===$id && ($status==='disabled'||$role!=='admin'))throw new InvalidArgumentException('不能停用自己的管理者權限。');
        if($before['role']==='admin'&&$before['status']==='active'&&($status==='disabled'||$role==='student')){
            $admins=all('SELECT id FROM users WHERE role="admin" AND status="active" FOR UPDATE');
            if(count($admins)<=1)throw new InvalidArgumentException('不能停用或降級最後一位有效管理者。');
        }
        query('UPDATE users SET username=?,display_name=?,email=?,role=?,status=? WHERE id=?',[$username,$name,$email?:null,$role,$status,$id]);
        if($pwd!==''){if(!safe_password($pwd))throw new InvalidArgumentException('密碼至少需要 10 個字元。');query('UPDATE users SET password_hash=? WHERE id=?',[password_hash($pwd,PASSWORD_DEFAULT),$id]);}
    }else{
        if(!safe_password($pwd))throw new InvalidArgumentException('新帳號密碼至少需要 10 個字元。');
        query('INSERT INTO users(username,display_name,email,role,status,password_hash) VALUES (?,?,?,?,?,?)',[$username,$name,$email?:null,$role,$status,password_hash($pwd,PASSWORD_DEFAULT)]);$id=(int)db()->lastInsertId();
    }
    audit('user_save','user',$id,'維護帳號 '.$username.' / '.$role.' / '.$status);db()->commit();flash('success','使用者帳號已儲存。');redirect_to('admin_users');
}

const IMPORT_COLUMNS = ['semester','course_code','title','credits','department','category','class_code','teacher','grade','classroom','capacity','delivery_mode','times','remark'];
function do_import_preview(): never {
    require_admin();
    if(empty($_FILES['csv'])||$_FILES['csv']['error']!==UPLOAD_ERR_OK)throw new InvalidArgumentException('請上傳有效 CSV 檔案（UTF-8 編碼）。');
    $f=$_FILES['csv'];
    if($f['size']<=0||$f['size']>2*1024*1024||strtolower(pathinfo($f['name'],PATHINFO_EXTENSION))!=='csv')throw new InvalidArgumentException('僅接受不超過 2MB 的 .csv 檔案。');
    if(!is_uploaded_file($f['tmp_name']))throw new InvalidArgumentException('無效的上傳來源。');
    $raw=file_get_contents($f['tmp_name']);
    if($raw===false||!preg_match('//u',$raw))throw new InvalidArgumentException('請將 CSV 儲存為 UTF-8 編碼。');
    $handle=fopen('php://temp','w+');fwrite($handle,ltrim($raw,"\xEF\xBB\xBF"));rewind($handle);
    $header=fgetcsv($handle);
    if($header!==IMPORT_COLUMNS)throw new InvalidArgumentException('CSV 欄位不符。請使用網站提供的範例 CSV 格式。');
    $rows=[];$errors=[];$keySeen=[];$sem=null;$index=1;
    while(($line=fgetcsv($handle))!==false){
        $index++;if($line===[null])continue;
        if($index>1501){$errors[]='最多一次匯入 1500 筆資料。';break;}
        if(count($line)!==count(IMPORT_COLUMNS)){ $errors[]="第 {$index} 列：欄位數不符。";continue; }
        $r=array_combine(IMPORT_COLUMNS,array_map('trim',$line));
        try{
            if(!clean_semester($r['semester'])||!preg_match('/^[A-Za-z0-9._-]{1,40}$/',$r['course_code'])||$r['title']===''||$r['department']===''||$r['class_code']===''||!is_numeric($r['credits'])||(float)$r['credits']<0||(float)$r['credits']>12)throw new InvalidArgumentException('學期、代碼、名稱、系所、班別或學分不正確');
            if(strlen($r['title'])>180||strlen($r['department'])>100||strlen($r['teacher'])>100||strlen($r['remark'])>2500)throw new InvalidArgumentException('文字欄位超過限制');
            if($r['capacity']!==''&&(!ctype_digit($r['capacity'])||(int)$r['capacity']>10000))throw new InvalidArgumentException('人數欄位格式不正確');
            $r['slots']=parse_schedule_spec($r['times']);
            if($sem!==null&&$sem!==$r['semester'])throw new InvalidArgumentException('每次僅允許單一學期');$sem=$r['semester'];
            $key=$r['course_code'].'|'.$r['semester'].'|'.$r['class_code'];
            if(isset($keySeen[$key]))throw new InvalidArgumentException('與第 '.$keySeen[$key].' 列的班別重複');$keySeen[$key]=$index;
            $rows[]=$r;
        }catch(InvalidArgumentException $e){$errors[]='第 '.$index.' 列：'.$e->getMessage();}
    }
    fclose($handle);
    if(!$rows)throw new InvalidArgumentException('檔案內沒有可使用的課程資料。');
    if(count($errors)>30)$errors=array_merge(array_slice($errors,0,30),['還有其他錯誤，請先修正檔案']);
    $existing=all('SELECT c.code,o.class_code,o.id FROM course_offerings o JOIN courses c ON c.id=o.course_id WHERE o.semester=? AND o.is_published=1',[$sem]);
    $map=[];foreach($existing as $e)$map[$e['code'].'|'.$sem.'|'.$e['class_code']]=$e['id'];
    $new=0;$updated=0;foreach($rows as $r){if(isset($map[$r['course_code'].'|'.$sem.'|'.$r['class_code']]))$updated++;else$new++;}
    $missing=0;foreach($map as $key=>$id)if(!isset($keySeen[$key]))$missing++;
    $_SESSION['import_preview']=['rows'=>$rows,'errors'=>$errors,'file'=>basename($f['name']),'semester'=>$sem,'new'=>$new,'updated'=>$updated,'missing'=>$missing,'nonce'=>bin2hex(random_bytes(16))];
    flash($errors?'error':'success',$errors?'發現資料錯誤：請修正後再發布。':'檢核完成，請確認新增與更新數量。');redirect_to('admin_import');
}
function do_import_publish(): never {
    $admin=require_admin();$preview=$_SESSION['import_preview']??null;
    if(!$preview||!hash_equals((string)$preview['nonce'],poststr('nonce',80)))throw new InvalidArgumentException('預覽已失效，請重新上傳。');
    if($preview['errors'])throw new InvalidArgumentException('CSV 仍有錯誤，無法發布。');
    $stopMissing=isset($_POST['stop_missing']) && $_POST['stop_missing']==='1';
    $rows=$preview['rows'];$sem=$preview['semester'];
    db()->beginTransaction();$new=0;$updated=0;$keep=[];
    foreach($rows as $r){
        $c=one('SELECT id FROM courses WHERE code=?',[$r['course_code']]);
        if($c){$cid=(int)$c['id'];query('UPDATE courses SET title=?,credits=?,department=?,category=? WHERE id=?',[$r['title'],(float)$r['credits'],$r['department'],$r['category'],$cid]);}
        else{query('INSERT INTO courses(code,title,credits,department,category) VALUES(?,?,?,?,?)',[$r['course_code'],$r['title'],(float)$r['credits'],$r['department'],$r['category']]);$cid=(int)db()->lastInsertId();}
        $off=one('SELECT id FROM course_offerings WHERE course_id=? AND semester=? AND class_code=?',[$cid,$r['semester'],$r['class_code']]);
        $params=[$r['teacher'],$r['grade'],$r['classroom'],$r['capacity']===''?null:(int)$r['capacity'],$r['delivery_mode']?:'實體',$r['remark']];
        if($off){$oid=(int)$off['id'];query('UPDATE course_offerings SET teacher=?,grade_level=?,classroom=?,capacity=?,delivery_mode=?,remarks=?,is_published=1 WHERE id=?',[...$params,$oid]);$updated++;}
        else{query('INSERT INTO course_offerings(course_id,semester,class_code,teacher,grade_level,classroom,capacity,delivery_mode,remarks) VALUES(?,?,?,?,?,?,?,?,?)',[$cid,$r['semester'],$r['class_code'],...$params]);$oid=(int)db()->lastInsertId();$new++;}
        store_slots($oid,$r['slots']);$keep[]=$oid;
    }
    $unpublished=0;
    if($stopMissing){
        $sql='UPDATE course_offerings SET is_published=0 WHERE semester=? AND is_published=1 AND id NOT IN ('.implode(',',array_fill(0,count($keep),'?')).')';
        $unpublished=query($sql,[$sem,...$keep])->rowCount();
    }
    query('INSERT INTO import_batches(admin_id,semester,file_name,total_rows,added_count,updated_count,unpublished_count,status) VALUES (?,?,?,?,?,?,?,"published")',[$admin['id'],$sem,$preview['file'],count($rows),$new,$updated,$unpublished]);
    audit('import_publish','semester',$sem,"新增 {$new}，更新 {$updated}，停用 {$unpublished}");
    db()->commit();unset($_SESSION['import_preview']);flash('success',"已發布：新增 {$new}、更新 {$updated}、停用 {$unpublished} 筆班別。");redirect_to('admin_import');
}
function export_plan(int $planId): never {
    $u=require_login();$p=active_plan_for($planId);if(!$p){http_response_code(403);exit('無法匯出他人方案');}
    $items=plan_items($planId);
    header('Content-Type: text/csv; charset=UTF-8');header('Content-Disposition: attachment; filename="course-plan-'.(int)$planId.'.csv"');header('Cache-Control: no-store');
    $out=fopen('php://output','w');fwrite($out,"\xEF\xBB\xBF");fputcsv($out,['學期','方案','課程代碼','課程名稱','班別','學分','教師','教室','時間','狀態']);
    foreach($items as $r){$v=[$p['semester'],$p['title'],$r['code'],$r['title'],$r['class_code'],$r['credits'],$r['teacher'],$r['classroom'],format_schedule($r['slots']),(int)$r['is_published']?'已發布':'已停用'];
        $v=array_map(fn($s)=>preg_match('/^[=+\-@\t\r]/u',(string)$s)?"'".$s:$s,$v);fputcsv($out,$v);}
    fclose($out);exit;
}
