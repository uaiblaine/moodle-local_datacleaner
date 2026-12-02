# Any decoded string counts as the production URL.
my $from = q~        return self::normalise_url($decoded) === null ? null : $decoded;~;
my $to = q~        return $decoded;~;
s/\Q$from\E/$to/s;
