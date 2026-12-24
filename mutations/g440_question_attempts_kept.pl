# The question attempts of removed users stay.
my $from = q~        self::delete_question_attempts();
~;
my $to = q~~;
s/\Q$from\E/$to/s;
