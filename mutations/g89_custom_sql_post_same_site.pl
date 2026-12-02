# The environment SQL needs the exact URL string.
my $from = q~!\local_datacleaner\lib::same_site($env->matchpattern, $CFG->wwwroot)~;
my $to = q~$env->matchpattern !== $CFG->wwwroot~;
s/\Q$from\E/$to/s;
