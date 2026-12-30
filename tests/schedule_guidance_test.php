<?php
declare(strict_types=1);
require_once __DIR__.'/../admin/setup-helpers.php';
$bad=['academic_year'=>'2027-2028','status'=>'ACTIVE','start_date'=>'2026-12-25','end_date'=>'2026-12-26'];
if (nextAcademicYear([$bad])!==['academicYear'=>'2028-2029']) throw new Exception('Invalid dates carried forward');
$prior=['academic_year'=>'2026-2027','status'=>'CLOSED','start_date'=>'2026-08-01','end_date'=>'2027-06-30'];
if (nextAcademicYear([$bad,$prior])['endDate']!=='2029-06-30') throw new Exception('Invalid fallback');
echo "Schedule guidance tests passed".PHP_EOL;
