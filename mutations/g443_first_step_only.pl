# Only the first step tells whose a quiz attempt is.
my $from = q~ OR quba.component = 'mod_quiz'~;
my $to = q~~;
s/\Q$from\E/$to/s;
