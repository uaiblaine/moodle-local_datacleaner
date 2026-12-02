# run_wash() does not mark an unsafe run as refused.
my $from = q~        self::set_refused(!empty($reasons));
~;
my $to = q~~;
s/\Q$from\E/$to/s;
