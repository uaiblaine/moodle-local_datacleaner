# This site's environment is found by the exact URL string.
my $from = q~\local_datacleaner\lib::same_site($environment->wwwroot, $CFG->wwwroot)~;
my $to = q~$environment->wwwroot == $CFG->wwwroot~;
s/\Q$from\E/$to/s;
