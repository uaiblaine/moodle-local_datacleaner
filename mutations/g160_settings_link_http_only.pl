# Any environment URL is linked, javascript: included.
my $from = q~$islink = \local_datacleaner\lib::normalise_url((string) $env->matchpattern) !== null;~;
my $to = q~$islink = true;~;
s/\Q$from\E/$to/s;
