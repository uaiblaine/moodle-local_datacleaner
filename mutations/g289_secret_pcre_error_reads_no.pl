# A PCRE error reads as "not a secret".
my $from = q~        return preg_match($pattern, $value) !== 0;~;
my $to = q~        return preg_match($pattern, $value) === 1;~;
s/\Q$from\E/$to/s;
