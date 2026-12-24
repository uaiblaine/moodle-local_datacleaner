# A lesson's feedback switch is taken for a feedback id (LD1).
my $from = q~        'feedback' => ['lesson' => ['feedback' => 1]],
~;
my $to = q~~;
s/\Q$from\E/$to/s;
