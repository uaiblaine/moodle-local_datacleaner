# The environment's URL reaches the link unescaped.
my $from = q~$url = s(\local_datacleaner\lib::redact_url((string) $env->matchpattern));~;
my $to = q~$url = \local_datacleaner\lib::redact_url((string) $env->matchpattern);~;
s/\Q$from\E/$to/s;
