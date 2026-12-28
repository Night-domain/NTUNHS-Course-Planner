<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';
require dirname(__DIR__).'/app/domain.php';
function verify(bool $condition,string $message): void {if(!$condition){fwrite(STDERR,"FAIL: $message\n");exit(1);}echo "PASS: $message\n";}
$a=['id'=>1,'title'=>'A','class_code'=>'01','credits'=>'2','is_published'=>1,'slots'=>parse_schedule_spec('2,1,3,1,18,all')];
$b=['id'=>2,'title'=>'B','class_code'=>'01','credits'=>'3','is_published'=>1,'slots'=>parse_schedule_spec('2,2,4,1,18,all')];
$r=conflict_check([$a,$b]);verify(count($r['conflicts'])===1,'Overlap is detected');verify($r['credits']===5.0,'Credits are calculated');
$a['slots']=parse_schedule_spec('2,1,3,1,18,odd');$b['slots']=parse_schedule_spec('2,2,4,1,18,even');
verify(count(conflict_check([$a,$b])['conflicts'])===0,'Odd/even weeks do not conflict');
$b['slots']=[];verify(count(conflict_check([$a,$b])['unknown'])===1,'Missing times are not treated as conflict-free');
$b['slots']=parse_schedule_spec('2,2,4,1,18,special');verify(count(conflict_check([$a,$b])['unknown'])>0,'Special weeks are pending confirmation');
try{parse_schedule_spec('9,15,16,1,18,all');verify(false,'Invalid schedule should fail');}catch(InvalidArgumentException $e){verify(true,'Invalid schedule rejected');}
verify(clean_semester('115-1')&&!clean_semester('foo'),'Semester validation');
