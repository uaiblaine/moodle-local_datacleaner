# Outside the quiz nobody owns an attempt.
my $from = q~(step.sequencenumber = 0{$any})~;
my $to = q~quba.component = 'mod_quiz'~;
s/\Q$from\E/$to/s;
