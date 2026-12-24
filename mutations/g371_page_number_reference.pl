# A quiz slot's page number is taken for a page id (LD1).
my $from = q~            'quiz_slots' => ['page' => 1],
~;
my $to = q~~;
s/\Q$from\E/$to/s;
