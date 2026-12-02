# A trailing dot makes another host.
my $from = q~rtrim($parts['host'], '.')~;
my $to = q~$parts['host']~;
s/\Q$from\E/$to/s;
