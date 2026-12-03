# The OAuth 2 server authorisation codes stay.
my $from = q~        'oauth2_server_client_auth_codes',
~;
my $to = q~~;
s/\Q$from\E/$to/s;
