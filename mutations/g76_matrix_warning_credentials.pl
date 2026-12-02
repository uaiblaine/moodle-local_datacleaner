# The config warning prints the URL with its password.
my $from = q~$original = lib::redact_url((string) $original);~;
my $to = q~$original = (string) $original;~;
s/\Q$from\E/$to/s;
