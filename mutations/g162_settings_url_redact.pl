# The environment's URL is printed with its credentials.
my $from = q~$redacted = \local_datacleaner\lib::redact_url((string) $env->matchpattern);~;
my $to = q~$redacted = (string) $env->matchpattern;~;
s/\Q$from\E/$to/s;
