<?php
declare(strict_types=1);
// Database-free regression tests: capture the SQL and bound values from course_search().
$observed=[];
function all(string $sql,array $params=[]): array {
    $GLOBALS['observed']=['sql'=>$sql,'params'=>$params];
    return [];
}
function num(mixed $v): int { return filter_var($v,FILTER_VALIDATE_INT)!==false ? (int)$v : 0; }
require dirname(__DIR__).'/app/domain.php';
function check(bool $condition,string $message): void {
    if (!$condition) { fwrite(STDERR,"FAIL: $message\n");exit(1); }
    echo "PASS: $message\n";
}
// The exact filter combination from the classroom screenshot must be sent to SQL.
course_search(['semester'=>'115-1','department'=>'健康事業管理系','category'=>'選修','grade'=>'1','day'=>'2','period'=>'6','q'=>'']);
$sql=$GLOBALS['observed']['sql'];$params=$GLOBALS['observed']['params'];
check(str_contains($sql,'c.department=?')&&str_contains($sql,'o.grade_level=?'),'Department and grade are included');
check(str_contains($sql,'c.category LIKE ?')&&in_array('%選修',$params,true),'Generic 選修 includes 專業選修 and 通識選修');
check(str_contains($sql,'EXISTS (SELECT 1 FROM course_time_slots ts WHERE ts.offering_id=o.id AND ts.weekday=? AND ts.start_period<=? AND ts.end_period>=?)'),'Day and period must match the same slot');
check($params===['115-1','健康事業管理系','1','%選修',2,6,6],'All selected values are sent as bound parameters');
course_search(['semester'=>'115-1','category'=>'必修']);
check(in_array('%必修',$GLOBALS['observed']['params'],true),'Generic 必修 includes subtypes');
course_search(['semester'=>'115-1','category'=>'專業必修']);
check(str_contains($GLOBALS['observed']['sql'],'c.category=?') && in_array('專業必修',$GLOBALS['observed']['params'],true),'Specific category remains an exact match');
course_search(['semester'=>'115-1','day'=>'2']);
check(in_array(2,$GLOBALS['observed']['params'],true) && !str_contains($GLOBALS['observed']['sql'],'ts.start_period<=?'),'Day-only filter works');
course_search(['semester'=>'115-1','period'=>'6']);
check(!str_contains($GLOBALS['observed']['sql'],'ts.weekday=?') && str_contains($GLOBALS['observed']['sql'],'ts.start_period<=?'),'Period-only filter works');
course_search(['semester'=>'115-1','q'=>'系統']);
check(count(array_filter($GLOBALS['observed']['params'],fn($v)=>$v==='%系統%'))===3,'Keyword matches title, code, and teacher');
