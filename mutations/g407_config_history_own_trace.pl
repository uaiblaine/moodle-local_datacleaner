# The wash deletes its own trace (LD6).
my $from = q~COALESCE(plugin, '') <> 'local_datacleaner'~;
my $to = q~1 = 1~;
s/\Q$from\E/$to/s;
