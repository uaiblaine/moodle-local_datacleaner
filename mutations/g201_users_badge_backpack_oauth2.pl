# The cleaned users keep their badge_backpack_oauth2 rows.
my $from = q~        ['badge_backpack_oauth2', 'userid', null],
~;
my $to = q~~;
s/\Q$from\E/$to/s;
