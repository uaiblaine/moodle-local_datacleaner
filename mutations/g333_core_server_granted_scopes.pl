# The OAuth 2 server consents stay.
my $from = q~        'oauth2_server_client_granted_scopes',
~;
my $to = q~~;
s/\Q$from\E/$to/s;
