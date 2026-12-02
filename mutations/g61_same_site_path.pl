# The path takes part in the comparison of sites.
my $from = q~return $host . ($port === null ? '' : ':' . $port);~;
my $to = q~return $host . ($port === null ? '' : ':' . $port) . rtrim($parts['path'] ?? '', '/');~;
s/\Q$from\E/$to/s;
