# A control character of the environment's name reaches the verbose line.
my $from = q~$name = preg_replace('/[\x00-\x1F\x7F]/', ' ', (string) $environment->showtext);~;
my $to = q~$name = (string) $environment->showtext;~;
s/\Q$from\E/$to/s;
