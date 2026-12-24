# The backpack logins of the users stay (LD3).
my $from = q~        ['badge_backpack', 'userid', null],
~;
my $to = q~~;
s/\Q$from\E/$to/s;
