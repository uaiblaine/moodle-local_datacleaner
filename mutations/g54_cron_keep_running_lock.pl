# The running task loses its lock row.
my $from = q~        $keeplock = $running === '' ? '' : ' AND resourcekey <> ?';
        $lockparams = $running === '' ? ['cron_%'] : ['cron_%', 'cron_' . $running];~;
my $to = q~        $keeplock = '';
        $lockparams = ['cron_%'];~;
s/\Q$from\E/$to/s;
