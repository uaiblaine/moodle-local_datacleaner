# The issuers keep their client secrets.
my $from = q~        ['oauth2_issuer', 'clientsecret'],
~;
my $to = q~~;
s/\Q$from\E/$to/s;
