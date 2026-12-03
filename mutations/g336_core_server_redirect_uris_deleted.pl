# The OAuth 2 server redirect URIs are deleted too.
my $from = q~        'oauth2_server_client_secrets',
~;
my $to = q~        'oauth2_server_client_secrets',
        'oauth2_server_client_redirect_uris',
~;
s/\Q$from\E/$to/s;
