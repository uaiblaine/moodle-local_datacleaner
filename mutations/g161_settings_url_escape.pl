# The environment's URL reaches the link unescaped.
my $from = q~'url' => s($redacted)~;
my $to = q~'url' => $redacted~;
s/\Q$from\E/$to/s;
