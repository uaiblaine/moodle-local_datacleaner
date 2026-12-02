# A kept user's department reaches the scrambled accounts.
my $from = q~            'department'  => [['institution', 'department'], true],~;
my $to = q~            'department'  => [['institution', 'department'], false],~;
s/\Q$from\E/$to/s;
