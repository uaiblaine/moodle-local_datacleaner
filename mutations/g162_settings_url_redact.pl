# The environment's URL is printed with its credentials.
my $from = q~$url = s(\local_datacleaner\lib::redact_url((string) $env->matchpattern));~;
my $to = q~$url = s((string) $env->matchpattern);~;
s/\Q$from\E/$to/s;
