# The running task loses its run state.
my $from = q~        $keeptask = $running === '' ? '' : ' WHERE classname <> ?';
        $taskparams = $running === '' ? [] : [$running];~;
my $to = q~        $keeptask = '';
        $taskparams = [];~;
s/\Q$from\E/$to/s;
