# The OAuth 2 server clients are deleted too.
my $from = q~        'oauth2_server_client_secrets',
~;
my $to = q~        'oauth2_server_client_secrets',
        'oauth2_server_clients',
~;
s/\Q$from\E/$to/s;
