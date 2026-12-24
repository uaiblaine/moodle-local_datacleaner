# The old value of a change is not read (LD6).
my $from = q~        'config_log' => ['value', 'oldvalue'],~;
my $to = q~        'config_log' => ['value'],~;
s/\Q$from\E/$to/s;
