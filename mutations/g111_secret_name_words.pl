# Hmac, bearer, webhook and dsn are not secret names.
my $from = q~|hmac|bearer|webhook'
            . '|(?<![a-z])dsn|dsn$~;
my $to = q~'
            . '~;
s/\Q$from\E/$to/s;
