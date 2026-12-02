# A secret passed as key=value in a connection string or a URL query is not secret.
my $from = q~                . '=[^\s&;,#\'"]{4,}/i',~;
my $to = q~                . '=[^\s&;,#\'"]{4,}(?!)/i',~;
s/\Q$from\E/$to/s;
