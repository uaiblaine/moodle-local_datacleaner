# The standard log keeps the address of a cleaned user (LD4).
my $from = q~        ['logstore_standard_log', 'userid', 'ip'],
~;
my $to = q~~;
s/\Q$from\E/$to/s;
