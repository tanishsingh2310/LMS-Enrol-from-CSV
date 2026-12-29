<?php
// Run from the plugin directory with php tests/check_import.php. No LMS bootstrap required.
if (PHP_SAPI !== 'cli' || defined('MOODLE_INTERNAL')) { exit; }
define('MOODLE_INTERNAL', true);
class core_text {
    public static function strtolower($s) { return strtolower($s); }
    public static function strlen($s) { return strlen($s); }
    public static function substr($s, $i, $n) { return substr($s, $i, $n); }
}
require_once(__DIR__.'/../classes/local/csv.php');
require_once(__DIR__.'/../classes/local/plan.php');
require_once(__DIR__.'/../classes/local/importer.php');
use enrol_csvstudents\local\csv;
use enrol_csvstudents\local\plan;
use enrol_csvstudents\local\importer;
$checks = 0;
function verify_case($ok, string $message): void {
    global $checks;
    if (!$ok) { throw new RuntimeException($message); }
    echo "PASS $message\n";
    $checks++;
}
function inspect_file(string $rows, array $state): array {
    $header = file_get_contents(__DIR__.'/../enrolment-template.csv');
    return plan::build(csv::parse($header.$rows), $state);
}
$student = ['id'=>1,'name'=>'Sample Student','active'=>false,'batches'=>[],'division'=>null];
$existing = ['id'=>2,'name'=>'Second Student','active'=>true,'batches'=>[1=>'Batch 1'],
    'division'=>['id'=>10,'name'=>'Division A']];
$state = ['people'=>['k24bt04169'=>$student, 'k0012'=>$existing],
    'batch'=>[1=>'Batch 1',2=>'Batch 2',3=>'Lab, East',4=>'Lab "Alpha"'],
    'div'=>[10=>'Division A',20=>'Division B'], 'grouperror'=>'','enrolerror'=>'',
    'roleid'=>5,'instanceid'=>8,'period'=>0];
$p = inspect_file(" 24BT04169 ,,\n", $state);
verify_case(!$p['issues'] && $p['counts']['enrol'] === 1 && $p['items'][0]['number']==='24bt04169', 'uppercase, trim and blanks');
verify_case(!$p['counts']['batches'] && !$p['counts']['divisions'], 'blank fields cause no membership writes');
$p = inspect_file("0012,,\n", $state);
verify_case($p['counts']['unchanged'] === 1 && $p['items'][0]['number']==='0012', 'leading zeros and existing enrolment');
$p = inspect_file("0012,batch 1,division a\n", $state);
verify_case(!$p['issues'] && $p['counts']['unchanged'] === 1, 'idempotent existing assignments');
$p = inspect_file("24BT04169,Batch 1,Division A\n24bt04169,BATCH 1,division a\n24bt04169,Batch 2,", $state);
verify_case(!$p['issues'] && $p['counts']===['enrol'=>1,'batches'=>2,'divisions'=>1,'unchanged'=>0,'overlap'=>1,'newbatches'=>0,'newdivisions'=>0],
    'deduplicate repeated users and flag multiple new batches');
$p = inspect_file("0012,Batch 2,", $state);
verify_case(!$p['issues'] && $p['counts']['overlap']===1 && !$p['counts']['enrol'], 'existing student additional batch');
$p = inspect_file("24BT04169,,Division A\n\n24bt04169,,Division B\n0012,,Division B\nmissing,,\n,Batch 2,", $state);
verify_case(count($p['issues'])===4 && $p['issues'][0][0]==='2, 4' && $p['issues'][0][1]==='24bt04169', 'all errors with physical rows');
verify_case(strpos($p['issues'][0][2], 'Division A') !== false && strpos($p['issues'][0][2], 'Division B') !== false,
    'both conflicting divisions shown');
verify_case($p['issues'][1][0]==='5' && strpos($p['issues'][1][2], 'Already in') !== false, 'existing division conflict');
verify_case($p['issues'][2][0]==='6' && (int)$p['issues'][3][0]===7, 'missing and empty usernames');
$p = inspect_file("24bt04169,Unknown,Other\n", $state);
verify_case(!$p['issues'] && $p['create']['batch'] === [-1=>'Unknown'] && $p['create']['div'] === [-1=>'Other'], 'unknown names planned for creation');
verify_case($p['items'][0]['add'] === [-1=>'Unknown'] && $p['items'][0]['div'] === [-1=>'Other'], 'new membership uses temporary IDs');
$shared = $state;
$shared['people']['k0012']['division'] = null;
$p = inspect_file("24BT04169,New Lab,New Div\n0012,new lab,new div\n24bt04169,NEW LAB,NEW DIV", $shared);
verify_case(!$p['issues'] && $p['counts']['newbatches'] === 1 && $p['counts']['newdivisions'] === 1 &&
    $p['counts']['batches'] === 2 && $p['counts']['divisions'] === 2, 'one case-insensitive creation per type and both students assigned');
verify_case($p['items'][0]['add'] === $p['items'][1]['add'] && $p['items'][0]['div'] === $p['items'][1]['div'], 'both students use the same temporary IDs');
$p = inspect_file("24bt04169,Same,Same", $state);
verify_case(!$p['issues'] && $p['counts']['newbatches'] === 1 && $p['counts']['newdivisions'] === 1, 'batch and division namespaces independent');
$p = inspect_file("24bt04169,New Lab,New A\n24bt04169,,New B", $state);
verify_case(count($p['issues']) === 1 && $p['issues'][0][0] === '2, 3' && !$p['create']['batch'] && !$p['create']['div'], 'conflicting new divisions block creation');
$p = inspect_file("0012,New Lab,New Div", $state);
verify_case(count($p['issues']) === 1 && !$p['create']['batch'] && !$p['create']['div'], 'existing division conflict blocks all creation');
$p = inspect_file("missing,New Lab,New Div", $state);
verify_case((bool)$p['issues'] && !$p['create']['batch'] && !$p['create']['div'], 'unknown account creates nothing');
$p = inspect_file("24bt04169,".str_repeat('a',255).",", $state);
verify_case((bool)$p['issues'] && !$p['create']['batch'], 'overlong name rejected');
$after = $shared;
$after['batch'][99] = 'New Lab';
$after['div'][98] = 'New Div';
$p = inspect_file("24bt04169,new lab,new div", $after);
verify_case(!$p['issues'] && !$p['create']['batch'] && !$p['create']['div'] &&
    isset($p['items'][0]['add'][99], $p['items'][0]['div'][98]), 'reuse names created before the next preview');
$p = inspect_file("24bt04169,Design &amp; Build,Division C\n0012,Design & Build,", $shared);
verify_case(!$p['issues'] && $p['create']['batch'] === [-1=>'Design & Build'], 'legacy encoded ampersand matches displayed name');
$p = inspect_file('24bt04169,"Lab, East",Division A', $state);
verify_case(!$p['issues'] && isset($p['items'][0]['add'][3]), 'quoted comma');
$p = inspect_file('24bt04169,"Lab ""Alpha""",', $state);
verify_case(!$p['issues'] && isset($p['items'][0]['add'][4]), 'escaped quote');
$p = inspect_file("24bt04169,\"Bad,\n0012,Batch 2,Division B\n24bt04169,,,extra", $state);
verify_case(count($p['issues'])===3, 'malformed lines do not hide later errors');
$p = csv::parse("\xEF\xBB\xBFEnrollment No.,Batch,Div\r\n24BT04169,,\r\n");
verify_case(!$p['issues'] && count($p['rows'])===1, 'UTF-8 BOM, Excel CRLF and header case');
verify_case((bool)csv::parse("wrong,batch,div\n0012,,")['issues'], 'bad header blocked');
verify_case((bool)csv::parse("enrollmentno.,batch,div\n")['issues'], 'empty template blocked');
verify_case((bool)csv::parse("\xff\xfe\x01")['issues'], 'non-UTF8 blocked');
verify_case((bool)csv::parse(str_repeat('a', csv::MAXBYTES+1))['issues'], 'file limit enforced');
verify_case((bool)inspect_file(str_repeat("0012,,\n",1001),$state)['issues'], 'row limit enforced');
$restricted = $state;
$restricted['grouperror']='No group permission';
verify_case(!inspect_file('24bt04169,,',$restricted)['issues'], 'blank optional fields work without membership permissions');
verify_case((bool)inspect_file('24bt04169,Batch 1,',$restricted)['issues'], 'no membership permission blocks named batch');
$restricted['enrolerror']='No manual enrolment';
verify_case((bool)inspect_file('24bt04169,,',$restricted)['issues'], 'new enrolment permission enforced');
verify_case(!inspect_file('0012,,',$restricted)['issues'], 'already enrolled remains unchanged');
$ambiguous = $state;
$ambiguous['div'][21]='division a';
verify_case((bool)inspect_file('24bt04169,,Division A',$ambiguous)['issues'], 'ambiguous name rejected');
$SESSION = new stdClass();
$USER = (object)['id'=>44];
$p = inspect_file('24bt04169,,', $state);
$key = importer::remember(2, 'file', $p);
verify_case(importer::consume(3, $key, 'file')===null, 'course-specific preview');
$USER->id = 55;
verify_case(importer::consume(2, $key, 'file')===null, 'actor-specific preview');
$USER->id = 44;
verify_case(importer::consume(2, $key, 'file')===hash('sha256', serialize($p)), 'exact preview recognised');
verify_case(importer::consume(2, $key, 'file')===null, 'cannot reuse preview');
$key = importer::remember(2, 'file', $p);
verify_case(importer::consume(2, $key, 'altered')===null, 'altered upload rejected');
$key = importer::remember(2, 'file', $p);
$SESSION->ecsvpreviews[$key]['until'] = time()-1;
verify_case(importer::consume(2, $key, 'file')===null, 'expired preview rejected');
echo "$checks checks passed.\n";
