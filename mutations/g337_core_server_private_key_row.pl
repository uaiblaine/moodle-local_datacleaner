# The OAuth 2 server private key row stays.
my $from = q~    const SERVER_KEYS = ['oauth2_private_key', 'oauth2_encryption_key'];~;
my $to = q~    const SERVER_KEYS = ['oauth2_encryption_key'];~;
s/\Q$from\E/$to/s;
