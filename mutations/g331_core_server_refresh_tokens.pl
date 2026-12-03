# The OAuth 2 server refresh tokens stay.
my $from = q~        'oauth2_server_client_refresh_tokens',
~;
my $to = q~~;
s/\Q$from\E/$to/s;
