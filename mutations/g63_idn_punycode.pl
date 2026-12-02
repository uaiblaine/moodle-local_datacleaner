# An international host is not converted to punycode.
my $from = q~function_exists('idn_to_ascii') &&~;
my $to = q~false &&~;
s/\Q$from\E/$to/s;
