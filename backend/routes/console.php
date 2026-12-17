<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('apizes:runtime-heartbeat')->everyMinute()->withoutOverlapping();
Schedule::command('apizes:reconcile-pending')->everyMinute()->withoutOverlapping();
Schedule::command('apizes:reconcile-payments')->everyMinute()->withoutOverlapping();
Schedule::command('apizes:reconcile-payment-refunds')->everyMinute()->withoutOverlapping();
Schedule::command('apizes:expire-packages')->hourly()->withoutOverlapping();
Schedule::command('apizes:release-commissions')->hourly()->withoutOverlapping();
Schedule::command('apizes:aggregate-daily')->hourly()->withoutOverlapping();
Schedule::command('apizes:archive-payloads')->dailyAt('03:15')->withoutOverlapping();
