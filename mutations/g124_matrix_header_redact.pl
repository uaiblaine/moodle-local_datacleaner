# The environment header shows the address with its password.
my $from = q~            $root = \local_datacleaner\lib::redact_url((string) $env->wwwroot);~;
my $to = q~            $root = $env->wwwroot;~;
s/\Q$from\E/$to/s;
