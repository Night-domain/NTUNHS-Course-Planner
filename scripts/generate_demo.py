import csv
from pathlib import Path
root=Path(__file__).resolve().parents[1]
cols=['semester','course_code','title','credits','department','category','class_code','teacher','grade','classroom','capacity','delivery_mode','times','remark']
rows=[
['115-1','NUR101','護理學導論','2','護理系','專業必修','01','示範教師甲','1','教學大樓 302','55','實體','2,1,2,1,18,all','示範資料，非學校正式課表'],
['115-1','HSC202','成人健康評估','3','護理系','專業必修','01','示範教師乙','2','明德樓 205','45','實體','2,2,4,1,18,all','與護理學導論有示範衝堂'],
['115-1','HSC202','成人健康評估','3','護理系','專業必修','02','示範教師丙','2','明德樓 206','45','實體','4,3,5,1,18,all','替代班別示範'],
['115-1','IM201','資料庫系統','3','資訊管理系','專業必修','01','示範教師丁','2','電腦教室 A','50','實體','1,3,5,1,18,all','SQL 與資料庫概念'],
['115-1','IM205','網頁程式設計','3','資訊管理系','專業選修','01','示範教師戊','2','電腦教室 B','45','實體','3,5,7,1,18,all','HTML、CSS、JavaScript'],
['115-1','IM303','系統分析與設計','3','資訊管理系','專業必修','01','示範教師己','3','綜合教室 401','40','實體','5,1,3,1,18,all','UML 與需求分析'],
['115-1','IM310','醫療資訊系統','2','資訊管理系','專業選修','01','示範教師庚','3','教學樓 308','40','混合','2,5,6,1,18,odd','單週課程示範'],
['115-1','IM311','健康資訊專題','2','資訊管理系','專業選修','01','示範教師辛','3','線上教室','40','遠距同步','2,5,6,1,18,even','雙週課程示範'],
['115-1','IM312','專題討論','2','資訊管理系','專業選修','01','示範教師壬','3','待公告','30','實體','4,2,4,1,18,special','特殊週次需人工確認'],
['115-1','STA201','應用統計學','3','健康事業管理系','專業必修','01','示範教師癸','2','教學樓 204','60','實體','1,6,8,1,18,all','統計分析入門'],
['115-1','GEN101','社會心理學','2','通識教育中心','通識選修','01','示範教師子','1','人文教室','80','實體','3,1,2,1,18,all','通識示範課'],
['115-1','INF302','資訊安全概論','3','資訊管理系','專業選修','01','示範教師丑','3','電腦教室 C','45','實體','4,6,8,1,18,all','網站安全與權限'],
['115-1','NUR309','臨床實習','2','護理系','專業必修','01','示範教師寅','3','實習單位待公告','25','實體','','時間資料不足時應標示待確認'],
['115-1','HSC210','健康照護概論','2','護理系','專業選修','01','示範教師卯','2','教學樓 210','50','實體','5,5,6,1,18,all','跨領域照護課程'],
]
(root/'public/examples/courses.csv').parent.mkdir(parents=True,exist_ok=True)
with open(root/'public/examples/courses.csv','w',newline='',encoding='utf-8-sig') as f:
 w=csv.writer(f);w.writerow(cols);w.writerows(rows)
# Seed table with explicit IDs for empty database, no passwords or personally identifying records.
items=[]
seen=[]
for r in rows:
 code=r[1]
 if code not in seen:seen.append(code)
for i,code in enumerate(seen,1):
 r=next(r for r in rows if r[1]==code)
 def q(x):return "'"+str(x).replace('\\','\\\\').replace("'","''")+"'"
 items.append(f"({i},{q(code)},{q(r[2])},{r[3]},{q(r[4])},{q(r[5])})")
sql=['-- Sample fictional course records, for classroom demonstration only.','-- Import after schema.sql into an otherwise empty ntunhs_planner database.','USE ntunhs_planner;','INSERT INTO courses(id,code,title,credits,department,category) VALUES\n'+',\n'.join(items)+';']
offerings=[]
slots=[]
for i,r in enumerate(rows,1):
 def q(x):return "'"+str(x).replace('\\','\\\\').replace("'","''")+"'"
 cid=seen.index(r[1])+1
 cap='NULL' if not r[10] else r[10]
 offerings.append(f"({i},{cid},{q(r[0])},{q(r[6])},{q(r[7])},{q(r[8])},{q(r[9])},{cap},{q(r[11])},{q(r[13])},1)")
 if r[12]:
  for slot in r[12].split(';'):
   d,s,e,ws,we,p=slot.split(',')
   slots.append(f"({i},{d},{s},{e},{ws},{we},{q(p)})")
sql.append('INSERT INTO course_offerings(id,course_id,semester,class_code,teacher,grade_level,classroom,capacity,delivery_mode,remarks,is_published) VALUES\n'+',\n'.join(offerings)+';')
sql.append('INSERT INTO course_time_slots(offering_id,weekday,start_period,end_period,week_start,week_end,week_pattern) VALUES\n'+',\n'.join(slots)+';')
(root/'database/seed_demo.sql').write_text('\n\n'.join(sql)+'\n',encoding='utf-8')
print(len(seen),'courses and',len(rows),'offerings and',len(slots),'slots')
