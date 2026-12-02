# The cleaned users keep their oauth2_refresh_token rows.
my $from = q~        ['oauth2_refresh_token', 'userid', null],
~;
my $to = q~~;
s/\Q$from\E/$to/s;
