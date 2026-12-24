# Without the quiz one step of a removed user takes a kept user's attempt.
my $from = q~$any = '';~;
my $to = q~$any = " OR quba.component = 'mod_quiz'";~;
s/\Q$from\E/$to/s;
