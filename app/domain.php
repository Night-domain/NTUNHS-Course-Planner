<?php
declare(strict_types=1);

function available_semesters(): array {
    $r=all('SELECT DISTINCT semester FROM course_offerings WHERE is_published=1 ORDER BY semester DESC');
    $v=array_column($r,'semester');
    return $v ?: ['115-1'];
}
function course_search(array $f=[]): array {
    // All selected conditions must apply to the same course offering.
    $where=['o.is_published=1'];
    $p=[];
    foreach (['semester'=>'o.semester','department'=>'c.department','grade'=>'o.grade_level'] as $key=>$col) {
        if (isset($f[$key]) && trim((string)$f[$key])!=='') {
            $where[]="$col=?";
            $p[]=trim((string)$f[$key]);
        }
    }
    // Generic 必修/選修 options should include 專業必修、通識選修 and other subtypes.
    $category=trim((string)($f['category']??''));
    if ($category!=='') {
        if (in_array($category,['必修','選修'],true)) {
            $where[]='c.category LIKE ?';
            $p[]='%'.$category;
        } else {
            $where[]='c.category=?';
            $p[]=$category;
        }
    }
    $keyword=trim((string)($f['q']??''));
    if ($keyword!=='') {
        $where[]='(c.title LIKE ? OR c.code LIKE ? OR o.teacher LIKE ?)';
        $s='%'.str_replace(['%','_'],['\\%','\\_'],$keyword).'%';
        array_push($p,$s,$s,$s);
    }
    // Day and period must match the SAME time slot, not two unrelated slots.
    $day=trim((string)($f['day']??''));
    $period=trim((string)($f['period']??''));
    if ($day!=='' || $period!=='') {
        $slotWhere=['ts.offering_id=o.id'];
        if ($day!=='') { $slotWhere[]='ts.weekday=?'; $p[]=num($day); }
        if ($period!=='') {
            $slotWhere[]='ts.start_period<=? AND ts.end_period>=?';
            $p[]=num($period);
            $p[]=num($period);
        }
        $where[]='EXISTS (SELECT 1 FROM course_time_slots ts WHERE '.implode(' AND ',$slotWhere).')';
    }
    $sql='SELECT o.*,c.code,c.title,c.credits,c.department,c.category FROM course_offerings o JOIN courses c ON c.id=o.course_id WHERE '.implode(' AND ',$where).' ORDER BY c.department,c.title,o.class_code LIMIT 250';
    return attach_slots(all($sql,$p));
}
function attach_slots(array $rows): array {
    if (!$rows) return [];
    $ids=array_map(fn($r)=>(int)$r['id'],$rows);
    $placeholders=implode(',',array_fill(0,count($ids),'?'));
    $slots=all("SELECT * FROM course_time_slots WHERE offering_id IN ($placeholders) ORDER BY weekday,start_period",$ids);
    $group=[]; foreach($slots as $s) $group[(int)$s['offering_id']][]=$s;
    foreach($rows as &$r) $r['slots']=$group[(int)$r['id']]??[];
    unset($r);
    return $rows;
}
function get_offering(int $id,bool $publishedOnly=false): ?array {
    $o=one('SELECT o.*,c.code,c.title,c.credits,c.department,c.category FROM course_offerings o JOIN courses c ON c.id=o.course_id WHERE o.id=?'.($publishedOnly?' AND o.is_published=1':''),[$id]);
    if(!$o)return null;
    $o['slots']=all('SELECT * FROM course_time_slots WHERE offering_id=? ORDER BY weekday,start_period',[$id]);
    return $o;
}
function format_schedule(array $slots): string { return $slots?implode('、',array_map('format_slot',$slots)):'時間待確認'; }
function get_plans(int $userId): array { return all('SELECT p.*, (SELECT COUNT(*) FROM plan_items i WHERE i.plan_id=p.id) AS item_count FROM course_plans p WHERE user_id=? ORDER BY updated_at DESC,id DESC',[$userId]); }
function plan_items(int $id): array {
    return attach_slots(all('SELECT o.*,c.code,c.title,c.credits,c.department,c.category FROM plan_items pi JOIN course_offerings o ON o.id=pi.offering_id JOIN courses c ON c.id=o.course_id WHERE pi.plan_id=? ORDER BY c.title,o.class_code',[$id]));
}
function week_overlap(array $a,array $b): ?bool {
    $start=max((int)$a['week_start'],(int)$b['week_start']);
    $end=min((int)$a['week_end'],(int)$b['week_end']);
    if ($start>$end) return false;
    if ($a['week_pattern']==='special'||$b['week_pattern']==='special') return null;
    for($w=$start;$w<=$end;$w++){
        $aOK=$a['week_pattern']==='all'||($a['week_pattern']==='odd' && $w%2===1)||($a['week_pattern']==='even' && $w%2===0);
        $bOK=$b['week_pattern']==='all'||($b['week_pattern']==='odd' && $w%2===1)||($b['week_pattern']==='even' && $w%2===0);
        if($aOK && $bOK)return true;
    }
    return false;
}
function conflict_check(array $items): array {
    $conflicts=[];$unknown=[];$flags=[];
    $count=count($items);
    for($i=0;$i<$count;$i++){
        if (!$items[$i]['slots'] || !(int)$items[$i]['is_published']) { $unknown[]=$items[$i]['title'].'：'.(!(int)$items[$i]['is_published']?'班別已停用':'上課時間未提供'); $flags[(int)$items[$i]['id']]='pending'; }
        foreach($items[$i]['slots'] as $s){
            if($s['week_pattern']==='special') { $unknown[]=$items[$i]['title'].'：特殊週次待確認'; $flags[(int)$items[$i]['id']]='pending'; break; }
        }
    }
    for($i=0;$i<$count;$i++)for($j=$i+1;$j<$count;$j++){
        foreach($items[$i]['slots'] as $a)foreach($items[$j]['slots'] as $b){
            if($a['weekday']!=$b['weekday'] || (int)$a['end_period']<(int)$b['start_period'] || (int)$b['end_period']<(int)$a['start_period'])continue;
            $overlap=week_overlap($a,$b);
            if($overlap===null) {
                $unknown[]=$items[$i]['title'].'／'.$items[$j]['title'].'：特殊週次可能重疊';
                $flags[(int)$items[$i]['id']]='pending';$flags[(int)$items[$j]['id']]='pending';
            } elseif($overlap===true){
                $name=$items[$i]['title'].'（'.$items[$i]['class_code'].'）與 '.$items[$j]['title'].'（'.$items[$j]['class_code'].'）';
                $conflicts[]=['title'=>$name,'when'=>'週'.day_name((int)$a['weekday']).' 第'.max((int)$a['start_period'],(int)$b['start_period']).'–'.min((int)$a['end_period'],(int)$b['end_period']).'節','a'=>$items[$i]['id'],'b'=>$items[$j]['id']];
                $flags[(int)$items[$i]['id']]='conflict';$flags[(int)$items[$j]['id']]='conflict';
            }
        }
    }
    $credits=0.0;foreach($items as $r)$credits+=(float)$r['credits'];
    return ['conflicts'=>$conflicts,'unknown'=>array_values(array_unique($unknown)),'flags'=>$flags,'credits'=>$credits,'count'=>$count];
}
function summarize_times(array $items): array {
    $grid=[];
    foreach($items as $r){
        foreach($r['slots'] as $s){
            for($p=(int)$s['start_period'];$p<=(int)$s['end_period'];$p++) $grid[$p][(int)$s['weekday']][]=['title'=>$r['title'],'class'=>$r['class_code'],'id'=>$r['id'],'pattern'=>$s['week_pattern']];
        }
    }
    return $grid;
}
function parse_schedule_spec(string $spec): array {
    $spec=trim($spec);if($spec==='')return [];
    $res=[];
    foreach(explode(';',$spec) as $piece){
        $v=array_map('trim',explode(',',$piece));
        if(count($v)!==6)throw new InvalidArgumentException('時間格式須為：星期,開始節,結束節,起始週,結束週,模式；多個時段以分號隔開。');
        [$day,$start,$end,$ws,$we,$pattern]=$v;
        foreach([$day,$start,$end,$ws,$we] as $vnum)if(!ctype_digit($vnum))throw new InvalidArgumentException('上課時間須使用數字。');
        $day=(int)$day;$start=(int)$start;$end=(int)$end;$ws=(int)$ws;$we=(int)$we;
        if($day<1||$day>7||$start<1||$start>14||$end<$start||$end>14||$ws<1||$we<$ws||$we>30||!in_array($pattern,['all','odd','even','special'],true))throw new InvalidArgumentException('上課時段、週次或模式不正確。');
        $res[]=['weekday'=>$day,'start_period'=>$start,'end_period'=>$end,'week_start'=>$ws,'week_end'=>$we,'week_pattern'=>$pattern];
    }
    return $res;
}
function slots_to_spec(array $slots): string { return implode(';',array_map(fn($s)=>implode(',',[$s['weekday'],$s['start_period'],$s['end_period'],$s['week_start'],$s['week_end'],$s['week_pattern']]),$slots)); }
function store_slots(int $offeringId,array $slots): void {
    query('DELETE FROM course_time_slots WHERE offering_id=?',[$offeringId]);
    foreach($slots as $s)query('INSERT INTO course_time_slots(offering_id,weekday,start_period,end_period,week_start,week_end,week_pattern) VALUES(?,?,?,?,?,?,?)',[$offeringId,$s['weekday'],$s['start_period'],$s['end_period'],$s['week_start'],$s['week_end'],$s['week_pattern']]);
}
function admin_listing(string $semester=''): array {
    $params=[];$where='1=1';if($semester!==''){$where='o.semester=?';$params[]=$semester;}
    return attach_slots(all('SELECT o.*,c.code,c.title,c.credits,c.department,c.category FROM course_offerings o JOIN courses c ON c.id=o.course_id WHERE '.$where.' ORDER BY o.updated_at DESC,o.id DESC LIMIT 350',$params));
}
