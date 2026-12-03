# The Markdown metacharacters of an Environment bar text stay as they are.
my $from = q~fn($m) => strlen($m[0]) > 1 ? $m[0] : '&#' . ord($m[0]) . ';',~;
my $to = q~fn($m) => $m[0],~;
s/\Q$from\E/$to/s;
