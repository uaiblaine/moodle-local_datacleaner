# A kept user's address and city reach the scrambled accounts.
my $from = q~            'address'     => [['address', 'city'], true],~;
my $to = q~            'address'     => [['address', 'city'], false],~;
s/\Q$from\E/$to/s;
