# Any environment URL is linked, javascript: included.
my $from = q~$islink = \local_datacleaner\lib::is_linkable_url((string) $env->matchpattern);~;
my $to = q~$islink = true;~;
s/\Q$from\E/$to/s;
