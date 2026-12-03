# The OAuth 2 server access tokens stay.
my $from = q~        'oauth2_server_client_access_tokens',
~;
my $to = q~~;
s/\Q$from\E/$to/s;
