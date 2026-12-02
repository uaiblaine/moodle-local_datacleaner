# The UPDATE replaces files at every context level.
my $from = q~                $updatecontextsql = " AND contextid IN (SELECT id FROM {context} WHERE contextlevel IN ($levelsin))";
                $updatecontextparams = $contextlevels;~;
my $to = q~~;
s/\Q$from\E/$to/s;
