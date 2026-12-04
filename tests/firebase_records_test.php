<?php
declare(strict_types=1);
require dirname(__DIR__).'/includes/firebase_records.php';
function expectRecord(bool $condition):void{if(!$condition)throw new RuntimeException('Report policy test failed');}
$report=['owner_uid'=>'customer1','created_at'=>'2026-08-31T12:00:00+00:00'];
expectRecord(vrReportVisible($report,'customer1',new DateTimeImmutable('2027-02-28T11:59:59+00:00')));
expectRecord(!vrReportVisible($report,'customer1',new DateTimeImmutable('2027-02-28T12:00:00+00:00')));
expectRecord(!vrReportVisible($report,'customer2',new DateTimeImmutable('2026-09-01T00:00:00+00:00')));
expectRecord(!vrReportVisible($report,'customer1',new DateTimeImmutable('2026-08-30T00:00:00+00:00')));
expectRecord(!vrReportVisible(['owner_uid'=>'customer1','created_at'=>'tomorrow'],'customer1',new DateTimeImmutable()));
echo "Report ownership and calendar expiry checks passed\n";
