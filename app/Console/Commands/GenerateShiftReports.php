<?php

namespace App\Console\Commands;

use App\Models\ShiftReport;
use App\Services\ShiftReportGenerator;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

class GenerateShiftReports extends Command
{
    protected $signature = 'reports:turnover';
    protected $description = 'Prepare completed duty periods for supervisor review without emailing them';

    public function handle(ShiftReportGenerator $generator): int
    {
        $timezone = config('duty_roster.timezone');
        $now = now($timezone);
        $end = $now->copy()->setTime((int) config('duty_roster.rotation_start_hour'), 0);
        $last = ShiftReport::max('duty_date');

        // On first installation start with today's turnover. After downtime fill any gaps.
        $start = $last
            ? Carbon::parse($last, $timezone)->addDay()->setTime($end->hour, 0)
            : $end->copy()->subDay();

        while ($start->copy()->addDay()->addMinutes(5)->lte($now)) {
            $generator->generate($start);
            $this->info('Prepared shift report for '.$start->toDateString());
            $start->addDay();
        }

        return self::SUCCESS;
    }
}
