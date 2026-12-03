# The OAuth 2 server client secrets stay.
my $from = q~        'oauth2_server_client_secrets',
~;
my $to = q~~;
s/\Q$from\E/$to/s;
