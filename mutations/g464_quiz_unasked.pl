# The table of the quiz attempts is named on a site without the quiz.
my $from = q~if (self::has_tables('quiz_attempts')) {~;
my $to = q~if (true) {~;
s/\Q$from\E/$to/s;
