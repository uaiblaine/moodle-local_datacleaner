# The site's OAuth 2 access tokens stay.
my $from = q~        ['oauth2_access_token', null],
~;
my $to = q~~;
s/\Q$from\E/$to/s;
