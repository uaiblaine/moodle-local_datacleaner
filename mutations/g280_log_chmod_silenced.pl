# chmod() on a log another user owns warns on every append.
my $from = q~@chmod($file, $wanted);~;
my $to = q~chmod($file, $wanted);~;
s/\Q$from\E/$to/s;
