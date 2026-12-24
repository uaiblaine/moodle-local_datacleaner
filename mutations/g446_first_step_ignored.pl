# Outside the quiz nobody owns an attempt.
my $from = q~step.sequencenumber = 0 OR ~;
my $to = q~~;
s/\Q$from\E/$to/s;
