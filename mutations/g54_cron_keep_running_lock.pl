# The running task loses its lock row.
my $from = q~        $keeplock = $running === '' ? '' : ' AND resourcekey <> ?';
        $lockparams = $running === '' ? [$prefix] : [$prefix, 'cron_' . $running];~;
my $to = q~        $keeplock = '';
        $lockparams = [$prefix];~;
s/\Q$from\E/$to/s;
